<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\Invitee;
use App\Models\MessageTemplate;
use App\Models\SmsLog;
use Illuminate\Support\Carbon;
use App\Services\MessageTemplateRenderer;
use App\Services\ReminderSmsService;
use App\Services\SmsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class SendAutomaticThankYouSms extends Command
{
    protected $signature = 'sms:send-automatic-thank-you';

    protected $description = 'Send opt-in thank-you SMS once to eligible guests after an event is completed.';

    public function handle(ReminderSmsService $sms, MessageTemplateRenderer $renderer, SmsService $policy): int
    {
        // A deployed production scheduler must not burn delivery claims using
        // a development-only SMS driver. Fail before selecting any recipients.
        if (app()->environment('production') && config('services.sms.driver') !== 'http') {
            \Illuminate\Support\Facades\Log::error('Automatic thank-you SMS blocked: production HTTP SMS driver is not configured.');
            $this->error('Automatic thank-you SMS blocked: production HTTP SMS driver is not configured.');

            return self::FAILURE;
        }

        Event::query()
            ->where('thank_you_mode', 'automatic')
            ->where('status', Event::STATUS_COMPLETED)
            ->whereDate('event_date', '<=', today('Africa/Dar_es_Salaam')->toDateString())
            ->chunkById(50, function ($events) use ($sms, $renderer, $policy): void {
                foreach ($events as $event) {
                    if (! $event->allowsSms('thank_you')) {
                        continue;
                    }
                    // Default: 09:00 on the day after the event, in Tanzania time.
                    // Never send before the event has been completed.
                    $timezone = 'Africa/Dar_es_Salaam';
                    $eventDay = Carbon::parse($event->event_date->toDateString(), $timezone)->startOfDay();
                    $time = $event->auto_thank_you_time
                        ? $event->auto_thank_you_time->format('H:i')
                        : '09:00';
                    $dueAt = $eventDay->addDay()->setTimeFromTimeString($time);

                    if (Carbon::now($timezone)->lt($dueAt)) {
                        continue;
                    }

                    $template = MessageTemplate::query()
                        ->where('channel', 'sms')
                        ->where('type', 'thank_you')
                        ->where('status', MessageTemplate::STATUS_ACTIVE)
                        ->where(function ($query) use ($event): void {
                            $query->where('event_id', $event->id)->orWhereNull('event_id');
                        })
                        ->orderByRaw('CASE WHEN event_id = ? THEN 0 ELSE 1 END', [$event->id])
                        ->first();

                    $hasOverride = array_key_exists('thank_you', $event->sms_template_overrides ?? []);
                    if ((! $template || blank($template->content)) && $event->thank_you_sms_enabled !== true && ! $hasOverride) {
                        $this->warn("Event {$event->id}: no active SMS thank-you template; nothing sent.");
                        continue;
                    }

                    $content = \App\Support\DefaultSmsTemplates::resolve('thank_you', $event->id);

                    $scope = $event->auto_thank_you_scope ?: 'checked_in';
                    $invitees = Invitee::query()
                        ->where('event_id', $event->id)
                        ->whereIn('card_status', [Invitee::CARD_STATUS_ACTIVE, Invitee::CARD_STATUS_USED])
                        ->whereNotNull('phone')
                        ->where('phone', '!=', '');

                    // All active/used invitation cardholders receive the message,
                    // even if they never RSVP'd or their card was not scanned.
                    // Keep legacy scopes working for events not yet resaved.
                    if ($scope === 'all_active') {
                        // No additional RSVP or attendance filtering.
                    } elseif ($scope === 'checked_in') {
                        $invitees->where('checked_in_count', '>', 0);
                    } elseif ($scope === 'attending') {
                        $invitees->where('rsvp_status', Invitee::RSVP_ATTENDING);
                    } else {
                        $this->warn("Event {$event->id}: unsupported auto thank-you scope.");
                        continue;
                    }

                    $invitees->chunkById(100, function ($batch) use ($event, $content, $sms, $renderer, $policy): void {
                        foreach ($batch as $invitee) {
                            $current = $event->fresh();
                            if (! $current || ! $current->allowsSms('thank_you') || $current->thank_you_mode !== 'automatic' || $current->status !== Event::STATUS_COMPLETED) {
                                break;
                            }
                            $due = Carbon::parse($current->event_date->toDateString(), 'Africa/Dar_es_Salaam')
                                ->addDay()->setTimeFromTimeString($current->auto_thank_you_time?->format('H:i') ?? '09:00');
                            if (Carbon::now('Africa/Dar_es_Salaam')->lt($due)) {
                                break;
                            }
                            if (! $policy->isTanzanianMobileNumber($invitee->phone)) {
                                continue;
                            }

                            if (config('scheduled_sms.enabled', false)) {
                                try {
                                    $body = \App\Support\EliveMessagePlaceholders::render($renderer->render((string) $content, $invitee), $invitee);
                                    $policy->sendCustomMessage($invitee, $body, 'thank_you');
                                } catch (Throwable $exception) {
                                    report($exception);
                                }
                                continue;
                            }

                            $claimed = DB::table('automatic_thank_you_sends')->insertOrIgnore([
                                'event_id' => $event->id,
                                'invitee_id' => $invitee->id,
                                'channel' => 'sms',
                                'status' => 'attempted',
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);

                            if (! $claimed) {
                                continue;
                            }

                            try {
                                $body = \App\Support\EliveMessagePlaceholders::render($renderer->render((string) $content, $invitee), $invitee);
                                $ok = $sms->sendCustomSms($invitee, $body, SmsLog::SOURCE_AUTOMATIC);

                                DB::table('automatic_thank_you_sends')
                                    ->where('event_id', $event->id)
                                    ->where('invitee_id', $invitee->id)
                                    ->where('channel', 'sms')
                                    ->update([
                                        'status' => $ok ? 'sent' : 'failed',
                                        'error' => $ok ? null : 'SMS provider did not confirm successful submission.',
                                        'updated_at' => now(),
                                    ]);
                            } catch (Throwable $exception) {
                                report($exception);
                                DB::table('automatic_thank_you_sends')
                                    ->where('event_id', $event->id)
                                    ->where('invitee_id', $invitee->id)
                                    ->where('channel', 'sms')
                                    ->update([
                                        'status' => 'failed',
                                        'error' => mb_substr($exception->getMessage(), 0, 2000),
                                        'updated_at' => now(),
                                    ]);
                            }
                        }
                    });
                }
            });

        return self::SUCCESS;
    }
}
