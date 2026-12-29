<?php

namespace App\Services;

use App\Models\ContributionCampaign;
use App\Models\ContributionReminderSchedule;
use App\Models\User;
use App\Support\ContributionAccess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ContributionReminderScheduleService
{
    public function __construct(private ContributionSmsService $sms) {}

    public function create(ContributionCampaign $campaign, User $actor, array $data): ContributionReminderSchedule
    {
        $data = Validator::make($data, [
            'scheduled_at' => ['required', 'date'],
            'language' => ['required', Rule::in(['sw', 'en'])],
        ])->validate();
        $at = Carbon::parse($data['scheduled_at'], config('app.timezone'))->setTimezone(config('app.timezone'))->startOfMinute();
        if ($at->lte(now()) || $at->gt(now()->addYear())) {
            throw ValidationException::withMessages(['scheduled_at' => 'Choose a future time within one year.']);
        }

        return DB::transaction(function () use ($campaign, $actor, $data, $at): ContributionReminderSchedule {
            $campaign = ContributionCampaign::query()->lockForUpdate()->findOrFail($campaign->id);
            abort_unless(ContributionAccess::allows($campaign, $actor->fresh(), ContributionAccess::COMMUNICATION), 403);
            if (! config('contribution_messaging.enabled') || ! config('contribution_messaging.scheduled_enabled')) {
                throw ValidationException::withMessages(['scheduled_at' => 'Scheduled contribution SMS is disabled.']);
            }
            if (! $campaign->acceptsPledges()) {
                throw ValidationException::withMessages(['campaign_id' => 'Choose an active pledge-enabled campaign.']);
            }

            // Avoid unintended double-clicks and multiple reminder campaigns on the same day.
            if (ContributionReminderSchedule::query()->where('contribution_campaign_id', $campaign->id)
                ->whereBetween('scheduled_at', [$at->copy()->startOfDay(), $at->copy()->endOfDay()])
                ->where(fn ($query) => $query->whereNotIn('status', ['cancelled', 'expired', 'blocked'])
                    ->orWhere('queued_count', '>', 0))->exists()) {
                throw ValidationException::withMessages(['scheduled_at' => 'A reminder is already scheduled for this campaign on that date.']);
            }

            return ContributionReminderSchedule::create([
                'contribution_campaign_id' => $campaign->id,
                'created_by' => $actor->id,
                'request_key' => (string) Str::uuid(),
                'language' => $data['language'],
                'scheduled_at' => $at,
                'expires_at' => $at->copy()->addHours(24),
                'status' => 'scheduled',
            ]);
        });
    }

    public function cancel(ContributionReminderSchedule $schedule, User $actor): void
    {
        DB::transaction(function () use ($schedule, $actor): void {
            $schedule = ContributionReminderSchedule::query()->lockForUpdate()->findOrFail($schedule->id);
            abort_unless(ContributionAccess::allows($schedule->campaign, $actor->fresh(), ContributionAccess::COMMUNICATION), 403);
            if (in_array($schedule->status, ['scheduled', 'dispatching', 'dispatched'], true)) {
                $schedule->update(['status' => 'cancelled', 'reason' => 'Cancelled by an authorized campaign user.']);
            }
        });
    }

    // Bounded, cursor-based expansion. The scheduler never calls the external gateway.
    public function dispatchDue(): int
    {
        if (! config('contribution_messaging.enabled') || ! config('contribution_messaging.scheduled_enabled')) {
            return 0;
        }

        ContributionReminderSchedule::query()->whereIn('status', ['scheduled', 'dispatching'])
            ->where('expires_at', '<=', now())->update(['status' => 'expired', 'reason' => 'Dispatch window expired.', 'updated_at' => now()]);

        $ids = ContributionReminderSchedule::query()
            ->whereIn('status', ['scheduled', 'dispatching'])
            ->where('scheduled_at', '<=', now())->where('expires_at', '>', now())
            ->orderBy('scheduled_at')->orderBy('id')->limit(5)->pluck('id');

        $queued = 0;
        foreach ($ids as $id) {
            $queued += $this->dispatchBatch((int) $id);
        }
        return $queued;
    }

    private function dispatchBatch(int $id): int
    {
        return DB::transaction(function () use ($id): int {
            $schedule = ContributionReminderSchedule::query()->lockForUpdate()->find($id);
            if (! $schedule || ! in_array($schedule->status, ['scheduled', 'dispatching'], true)
                || $schedule->scheduled_at->gt(now()) || $schedule->expires_at->lte(now())
                || ! config('contribution_messaging.enabled') || ! config('contribution_messaging.scheduled_enabled')) {
                return 0;
            }

            $campaign = ContributionCampaign::query()->lockForUpdate()->findOrFail($schedule->contribution_campaign_id);
            $actor = User::find($schedule->created_by);
            if (! $campaign->acceptsPledges() || ! ContributionAccess::allows($campaign, $actor, ContributionAccess::COMMUNICATION)) {
                $schedule->update(['status' => 'blocked', 'reason' => 'Campaign inactive or scheduler authorization revoked.']);
                return 0;
            }

            if ($schedule->max_recipient_id === null) {
                $schedule->max_recipient_id = (int) $campaign->recipients()->max('id');
                $schedule->status = 'dispatching';
                $schedule->save();
            }
            $records = $campaign->recipients()
                ->where('id', '>', $schedule->last_recipient_id)->where('id', '<=', $schedule->max_recipient_id)
                ->orderBy('id')->limit(100)->get();
            $queued = 0;
            $skipped = 0;
            foreach ($records as $record) {
                try {
                    $this->sms->enqueue($record, $actor, [
                        'kind' => 'outstanding_reminder', 'language' => $schedule->language,
                        'request_key' => $schedule->request_key,
                    ], $schedule);
                    $queued++;
                } catch (ValidationException) {
                    // Paid, unpledged, invalid phone, staging restriction, outstanding review.
                    $skipped++;
                }
                $schedule->last_recipient_id = $record->id;
            }
            $schedule->queued_count += $queued;
            $schedule->skipped_count += $skipped;
            if ($records->count() < 100 || $schedule->last_recipient_id >= $schedule->max_recipient_id) {
                $schedule->status = 'dispatched';
            }
            $schedule->save();

            return $queued;
        });
    }
}
