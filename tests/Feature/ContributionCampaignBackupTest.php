<?php

namespace Tests\Feature;

use App\Exports\ContributionCampaignBackupExport;
use App\Models\ContributionCampaign;
use App\Models\ContributionMessageSend;
use App\Models\User;
use App\Services\ContributionCampaignBackupService;
use App\Services\ContributionCommitteeService;
use App\Services\ContributionPaymentService;
use App\Services\ContributionPledgeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use Tests\TestCase;

class ContributionCampaignBackupTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = User::ROLE_CONTRIBUTION_MANAGER): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function campaign(User $owner, string $name = 'Church Fund'): ContributionCampaign
    {
        return ContributionCampaign::create(['created_by' => $owner->id, 'name' => $name,
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => ContributionCampaign::STATUS_ACTIVE]);
    }

    private function fixture(): array
    {
        $owner = $this->user();
        $campaign = $this->campaign($owner);
        $record = $campaign->recipients()->create(['name' => '=2+2', 'phone' => '0754123456']);
        $pledges = app(ContributionPledgeService::class);
        $first = $pledges->recordAdmin($record, $owner, 100000, 0);
        $pledges->recordAdmin($record, $owner, 150000, $first->id);
        $link = $pledges->issueLink($record, $owner);
        $payments = app(ContributionPaymentService::class);
        $payments->record($record, $owner, [
            'amount' => 40000, 'method' => 'mpesa', 'reference' => '=REF123',
            'payment_date' => today()->toDateString(), 'request_key' => (string) Str::uuid(),
        ]);
        $reversed = $payments->record($record, $owner, [
            'amount' => 10000, 'method' => 'cash', 'payment_date' => today()->toDateString(), 'request_key' => (string) Str::uuid(),
        ]);
        $payments->reverse($reversed, $owner, 'Correction');
        $campaign->update(['payment_verification_mode' => ContributionCampaign::PAYMENT_APPROVAL]);
        $payments->record($record, $owner, [
            'amount' => 20000, 'method' => 'cash', 'payment_date' => today()->toDateString(), 'request_key' => (string) Str::uuid(),
        ]);
        ContributionMessageSend::create([
            'contribution_campaign_id' => $campaign->id, 'contribution_recipient_id' => $record->id,
            'requested_by' => $owner->id, 'request_key' => (string) Str::uuid(), 'kind' => 'pledge_request',
            'language' => 'sw', 'phone' => '255754123456', 'status' => 'submitted',
            'provider_message_id' => 'provider-secret-reference', 'error' => 'private raw error '.$link,
        ]);
        return [$owner, $campaign, $record, $link];
    }

    public function test_snapshot_includes_all_revisions_and_payment_statuses_but_no_private_tokens_or_other_campaigns(): void
    {
        [$owner, $campaign, $record, $link] = $this->fixture();
        $other = $this->campaign($this->user(), 'Unrelated church');
        $other->recipients()->create(['name' => 'Unrelated contributor', 'phone' => '255754123457']);
        $data = app(ContributionCampaignBackupService::class)->snapshot($campaign, $owner);
        $this->assertCount(7, $data);
        $this->assertCount(1, $data['Contributors']['rows']);
        $this->assertCount(2, $data['Pledge History']['rows']);
        $this->assertCount(3, $data['Payments']['rows']);
        $this->assertCount(1, $data['Message History']['rows']);
        $summary = array_column($data['Campaign Summary']['rows'], 1, 0);
        $this->assertSame(150000, $summary['Total pledged (TZS)']);
        $this->assertSame(40000, $summary['Verified collected (TZS)']);
        $this->assertSame(110000, $summary['Outstanding (TZS)']);
        $this->assertSame(20000, $summary['Pending verification (TZS)']);
        $encoded = json_encode($data);
        $this->assertStringNotContainsString($link, $encoded);
        $this->assertStringNotContainsString($record->fresh()->pledge_token_hash, $encoded);
        $this->assertStringNotContainsString('provider-secret-reference', $encoded);
        $this->assertStringNotContainsString('Unrelated contributor', $encoded);
        $this->assertStringNotContainsString('request_key', $encoded);
    }

    public function test_workbook_is_readable_and_preserves_text_phone_and_formula_like_names(): void
    {
        [$owner, $campaign] = $this->fixture();
        $data = app(ContributionCampaignBackupService::class)->snapshot($campaign, $owner);
        $file = tempnam(sys_get_temp_dir(), 'contrib-xlsx-');
        try {
            file_put_contents($file, Excel::raw(new ContributionCampaignBackupExport($data), ExcelFormat::XLSX));
            $book = (new Xlsx())->load($file);
            $this->assertCount(7, $book->getSheetNames());
            $contributors = $book->getSheetByName('Contributors');
            $this->assertSame('=2+2', $contributors->getCell('B2')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $contributors->getCell('B2')->getDataType());
            $this->assertSame('0754123456', $contributors->getCell('C2')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $contributors->getCell('C2')->getDataType());
            $this->assertSame('=REF123', $book->getSheetByName('Payments')->getCell('F2')->getValue());
            $this->assertSame(DataType::TYPE_STRING, $book->getSheetByName('Payments')->getCell('F2')->getDataType());
            $book->disconnectWorksheets();
        } finally {
            @unlink($file);
        }
    }

    public function test_assigned_manager_can_backup_but_treasurer_viewer_and_other_users_cannot(): void
    {
        $owner = $this->user();
        $campaign = $this->campaign($owner);
        $manager = $this->user(User::ROLE_CONTRIBUTION_STAFF);
        $committee = app(ContributionCommitteeService::class);
        $assignment = $committee->assign($campaign, $owner, ['email' => $manager->email, 'role' => 'manager']);
        $this->assertTrue(ContributionCampaignBackupService::canExport($campaign, $manager));
        $this->assertCount(7, app(ContributionCampaignBackupService::class)->snapshot($campaign, $manager));

        foreach (['treasurer', 'viewer', 'communication', 'secretary'] as $role) {
            $staff = $this->user(User::ROLE_CONTRIBUTION_STAFF);
            $committee->assign($campaign, $owner, ['email' => $staff->email, 'role' => $role]);
            $this->actingAs($staff)->get(route('contribution.reports.backup', $campaign))->assertForbidden();
        }

        $committee->revoke($campaign, $assignment, $owner);
        $this->actingAs($manager)->get(route('contribution.reports.backup', $campaign))->assertForbidden();
        $this->actingAs($this->user())->get(route('contribution.reports.backup', $campaign))->assertForbidden();
    }

    public function test_owner_can_download_xlsx_and_oversized_exports_fail_without_truncation(): void
    {
        $owner = $this->user();
        $campaign = $this->campaign($owner);
        $response = $this->actingAs($owner)->get(route('contribution.reports.backup', $campaign));
        $response->assertOk()->assertDownload();
        $file = $response->baseResponse->getFile()->getPathname();
        try {
            $book = (new Xlsx())->load($file);
            $this->assertCount(7, $book->getSheetNames());
            $book->disconnectWorksheets();
        } finally {
            @unlink($file);
        }
        config(['contribution_backup.max_cells' => 1]);
        $this->get(route('contribution.reports.backup', $campaign))->assertStatus(413);
    }

    public function test_cards_only_backup_has_contributors_but_no_financial_balance_rows(): void
    {
        $owner = $this->user();
        $campaign = ContributionCampaign::create(['created_by' => $owner->id, 'name' => 'Cards',
            'mode' => ContributionCampaign::MODE_CARDS, 'template_image' => 'example.png', 'status' => ContributionCampaign::STATUS_ACTIVE]);
        $campaign->recipients()->create(['name' => 'Member', 'phone' => '255754123456']);
        $data = app(ContributionCampaignBackupService::class)->snapshot($campaign, $owner);
        $this->assertCount(1, $data['Contributors']['rows']);
        $this->assertSame([], $data['Contributor Balances']['rows']);
    }
}
