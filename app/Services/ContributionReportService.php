<?php

namespace App\Services;

use App\Models\ContributionCampaign;
use App\Models\ContributionPayment;
use App\Models\ContributionRecipient;
use App\Models\User;
use App\Support\ContributionAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ContributionReportService
{
    private const PLEDGED = 'COALESCE(latest.amount, 0)';
    private const PAID = 'COALESCE(payment_totals.paid, 0)';
    private const PENDING = 'COALESCE(payment_totals.pending, 0)';

    public function campaigns(?User $actor): Builder
    {
        return ContributionAccess::scope(ContributionCampaign::query(), $actor, ContributionAccess::FINANCE_VIEW)
            ->whereIn('contribution_campaigns.mode', [ContributionCampaign::MODE_PLEDGES, ContributionCampaign::MODE_FULL]);
    }

    private function campaignIds(?User $actor, ?int $campaignId = null): Builder
    {
        return $this->campaigns($actor)
            ->when($campaignId !== null, fn (Builder $q) => $q->where('contribution_campaigns.id', $campaignId))
            ->select('contribution_campaigns.id');
    }

    public static function statuses(): array
    {
        return [
            'no_pledge' => 'No pledge',
            'cancelled' => 'Cancelled',
            'direct' => 'Direct contribution',
            'unpaid' => 'Unpaid',
            'partial' => 'Partially paid',
            'settled' => 'Fully paid',
            'exceeded' => 'Exceeded pledge',
        ];
    }

    private static function statusSql(): string
    {
        $pledged = self::PLEDGED;
        $paid = self::PAID;

        return "CASE WHEN latest.source = 'cancelled' THEN 'cancelled'
            WHEN $pledged = 0 AND $paid = 0 THEN 'no_pledge'
            WHEN $pledged = 0 THEN 'direct'
            WHEN $paid = 0 THEN 'unpaid'
            WHEN $paid < $pledged THEN 'partial'
            WHEN $paid = $pledged THEN 'settled'
            ELSE 'exceeded' END";
    }

    public function filterStatus(Builder $query, string $status): Builder
    {
        if ($status === 'settled_all') {
            return $query->whereRaw('('.self::statusSql().') IN (?, ?)', ['settled', 'exceeded']);
        }

        if (! array_key_exists($status, self::statuses())) {
            return $query->whereRaw('1 = 0');
        }

        return $query->whereRaw('('.self::statusSql().') = ?', [$status]);
    }

    // Latest pledge ID matches the ledger's latestOfMany relation. Aggregate
    // payments before joining so that revisions and instalments cannot multiply rows.
    public function recipients(?User $actor, ?int $campaignId = null): Builder
    {
        $ids = $this->campaignIds($actor, $campaignId);
        $latestIds = DB::table('contribution_pledges as cp')
            ->join('contribution_recipients as owner_recipient', 'owner_recipient.id', '=', 'cp.contribution_recipient_id')
            ->whereIn('owner_recipient.contribution_campaign_id', clone $ids)
            ->select('cp.contribution_recipient_id')
            ->selectRaw('MAX(cp.id) as latest_id')
            ->groupBy('cp.contribution_recipient_id');

        $latest = DB::table('contribution_pledges as pledge')
            ->joinSub($latestIds, 'latest_ids', 'latest_ids.latest_id', '=', 'pledge.id')
            ->select('pledge.contribution_recipient_id', 'pledge.amount', 'pledge.source');

        $payments = DB::table('contribution_payments')
            ->whereIn('contribution_campaign_id', clone $ids)
            ->whereIn('status', [ContributionPayment::STATUS_VERIFIED, ContributionPayment::STATUS_PENDING])
            ->select('contribution_recipient_id')
            ->selectRaw('SUM(CASE WHEN status = ? THEN amount ELSE 0 END) as paid', [ContributionPayment::STATUS_VERIFIED])
            ->selectRaw('SUM(CASE WHEN status = ? THEN amount ELSE 0 END) as pending', [ContributionPayment::STATUS_PENDING])
            ->groupBy('contribution_recipient_id');

        $pledged = self::PLEDGED;
        $paid = self::PAID;

        return ContributionRecipient::query()
            ->whereIn('contribution_recipients.contribution_campaign_id', $ids)
            ->leftJoinSub($latest, 'latest', 'latest.contribution_recipient_id', '=', 'contribution_recipients.id')
            ->leftJoinSub($payments, 'payment_totals', 'payment_totals.contribution_recipient_id', '=', 'contribution_recipients.id')
            ->select('contribution_recipients.id', 'contribution_recipients.contribution_campaign_id', 'contribution_recipients.name')
            ->selectRaw("$pledged as report_pledged, $paid as report_paid, ".self::PENDING." as report_pending")
            ->selectRaw("CASE WHEN $pledged > $paid THEN $pledged - $paid ELSE 0 END as report_outstanding")
            ->selectRaw(self::statusSql().' as report_status');
    }

    public function campaignReports(?User $actor, ?int $campaignId = null): Builder
    {
        $totals = DB::query()->fromSub($this->recipients($actor, $campaignId)->toBase(), 'balances')
            ->select('balances.contribution_campaign_id')
            ->selectRaw('COUNT(*) as contributor_count')
            ->selectRaw('SUM(report_pledged) as pledged, SUM(report_paid) as paid, SUM(report_pending) as pending, SUM(report_outstanding) as outstanding')
            ->selectRaw('SUM(CASE WHEN report_pledged > 0 THEN 1 ELSE 0 END) as pledge_count')
            ->selectRaw("SUM(CASE WHEN report_status IN ('settled', 'exceeded') THEN 1 ELSE 0 END) as settled_count")
            ->selectRaw('SUM(CASE WHEN report_outstanding > 0 THEN 1 ELSE 0 END) as outstanding_count')
            ->groupBy('balances.contribution_campaign_id');

        return $this->campaigns($actor)
            ->when($campaignId !== null, fn (Builder $query) => $query->whereKey($campaignId))
            ->leftJoinSub($totals, 'report_totals', 'report_totals.contribution_campaign_id', '=', 'contribution_campaigns.id')
            ->select('contribution_campaigns.*')
            ->selectRaw('COALESCE(report_totals.contributor_count, 0) as report_contributors')
            ->selectRaw('COALESCE(report_totals.pledged, 0) as report_pledged')
            ->selectRaw('COALESCE(report_totals.paid, 0) as report_paid')
            ->selectRaw('COALESCE(report_totals.pending, 0) as report_pending')
            ->selectRaw('COALESCE(report_totals.outstanding, 0) as report_outstanding')
            ->selectRaw('COALESCE(report_totals.pledge_count, 0) as report_pledges')
            ->selectRaw('COALESCE(report_totals.settled_count, 0) as report_settled')
            ->selectRaw('COALESCE(report_totals.outstanding_count, 0) as report_outstanding_count');
    }

    public function totals(?User $actor, ?int $campaignId = null): object
    {
        return DB::query()->fromSub($this->recipients($actor, $campaignId)->toBase(), 'balances')
            ->selectRaw('COUNT(*) as contributors')
            ->selectRaw('COALESCE(SUM(report_pledged), 0) as pledged, COALESCE(SUM(report_paid), 0) as paid')
            ->selectRaw('COALESCE(SUM(report_pending), 0) as pending, COALESCE(SUM(report_outstanding), 0) as outstanding')
            ->selectRaw("COALESCE(SUM(CASE WHEN report_status = 'exceeded' THEN report_paid - report_pledged ELSE 0 END), 0) as excess")
            ->selectRaw("COALESCE(SUM(CASE WHEN report_status IN ('settled', 'exceeded') THEN 1 ELSE 0 END), 0) as settled")
            ->selectRaw("COALESCE(SUM(CASE WHEN report_status = 'partial' THEN 1 ELSE 0 END), 0) as partial")
            ->selectRaw("COALESCE(SUM(CASE WHEN report_status = 'cancelled' THEN 1 ELSE 0 END), 0) as cancelled")
            ->selectRaw("COALESCE(SUM(CASE WHEN report_status = 'unpaid' THEN 1 ELSE 0 END), 0) as unpaid")
            ->selectRaw("COALESCE(SUM(CASE WHEN report_status = 'no_pledge' THEN 1 ELSE 0 END), 0) as no_pledge")
            ->selectRaw("COALESCE(SUM(CASE WHEN report_status = 'direct' THEN 1 ELSE 0 END), 0) as direct")
            ->first();
    }
}
