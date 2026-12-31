<?php

namespace Tests\Feature;

use App\Filament\Resources\ContributionPaymentResource;
use App\Models\ContributionCampaign;
use App\Models\ContributionPayment;
use App\Models\User;
use App\Services\ContributionPaymentService;
use App\Services\ContributionPledgeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ContributionPaymentWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_partial_and_full_payments_update_balance_without_a_gateway(): void
    {
        [$owner, $campaign, $recipient] = $this->fixture();
        app(ContributionPledgeService::class)->recordAdmin($recipient, $owner, 500000, 0);
        $service = app(ContributionPaymentService::class);
        $input = $this->payment(['amount' => 200000]);
        $first = $service->record($recipient, $owner, $input);
        $this->assertSame(ContributionPayment::STATUS_VERIFIED, $first->status);
        $this->assertSame($owner->id, $first->verified_by);
        $this->assertSame(300000, $recipient->fresh()->outstanding_amount);
        $this->assertSame('Partially paid', $recipient->fresh()->contribution_status);
        $this->assertSame($first->id, $service->record($recipient, $owner, $input)->id);
        $this->assertSame(1, $recipient->payments()->count());

        $service->record($recipient, $owner, $this->payment(['amount' => 300000]));
        $this->assertSame(0, $recipient->fresh()->outstanding_amount);
        $this->assertSame('Fully paid', $recipient->fresh()->contribution_status);
        $service->record($recipient, $owner, $this->payment(['amount' => 1]));
        $this->assertSame('Exceeded pledge', $recipient->fresh()->contribution_status);
    }

    public function test_pending_payments_do_not_count_and_recorder_cannot_approve_own_payment(): void
    {
        [$owner, $campaign, $recipient] = $this->fixture(['payment_verification_mode' => ContributionCampaign::PAYMENT_APPROVAL]);
        app(ContributionPledgeService::class)->recordAdmin($recipient, $owner, 500000, 0);
        $service = app(ContributionPaymentService::class);
        $payment = $service->record($recipient, $owner, $this->payment(['amount' => 200000]));
        $this->assertSame(ContributionPayment::STATUS_PENDING, $payment->status);
        $this->assertSame(500000, $recipient->fresh()->outstanding_amount);
        // Changing the campaign setting must not bypass an existing payment's approval requirement.
        $campaign->update(['payment_verification_mode' => ContributionCampaign::PAYMENT_DIRECT]);
        try {
            $service->verify($payment, $owner);
            $this->fail('Self-approval was accepted.');
        } catch (ValidationException) {
            $this->assertSame(ContributionPayment::STATUS_PENDING, $payment->fresh()->status);
        }
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $service->verify($payment, $admin);
        $this->assertSame($admin->id, $payment->fresh()->verified_by);
        $this->assertSame(300000, $recipient->fresh()->outstanding_amount);
    }

    public function test_direct_contribution_and_reversal_preserve_history_and_release_reference(): void
    {
        [$owner, $campaign, $recipient] = $this->fixture();
        $service = app(ContributionPaymentService::class);
        $payment = $service->record($recipient, $owner, $this->payment(['method' => 'mpesa', 'reference' => 'ABC123']));
        $this->assertSame('Direct contribution', $recipient->fresh()->contribution_status);
        $service->reverse($payment, $owner, 'Incorrect amount');
        $this->assertSame(0, $recipient->fresh()->verified_payment_total);
        $this->assertSame('No pledge', $recipient->fresh()->contribution_status);
        $this->assertSame('ABC123', $payment->fresh()->reference);
        $this->assertSame('Incorrect amount', $payment->fresh()->reversal_reason);
        $this->assertSame($owner->id, $payment->fresh()->reversed_by);
        $service->record($recipient, $owner, $this->payment(['method' => 'mpesa', 'reference' => 'ABC123']));
        $this->assertSame(2, $recipient->payments()->count());
    }

    public function test_duplicate_reference_is_rejected_across_contributors_in_same_campaign(): void
    {
        [$owner, $campaign, $recipient] = $this->fixture();
        $another = $campaign->recipients()->create(['name' => 'Another', 'phone' => '255754123457']);
        $service = app(ContributionPaymentService::class);
        $service->record($recipient, $owner, $this->payment(['method' => 'mpesa', 'reference' => 'abc123']));
        $this->expectException(ValidationException::class);
        $service->record($another, $owner, $this->payment(['method' => 'mpesa', 'reference' => ' ABC123 ']));
    }

    public function test_payment_amount_is_independent_of_minimum_pledge(): void
    {
        [$owner, $campaign, $recipient] = $this->fixture(['minimum_pledge_enabled' => true, 'minimum_pledge_amount' => 50000]);
        $payment = app(ContributionPaymentService::class)->record($recipient, $owner, $this->payment(['amount' => 1000]));
        $this->assertSame(1000, $payment->amount);
    }

    public function test_unrelated_manager_cannot_view_or_record_campaign_payments(): void
    {
        [$owner, $campaign, $recipient] = $this->fixture();
        $service = app(ContributionPaymentService::class);
        $service->record($recipient, $owner, $this->payment());
        $other = User::factory()->create(['role' => User::ROLE_EVENT_ADMIN, 'is_active' => true]);
        $this->actingAs($other);
        $this->assertFalse(ContributionPaymentResource::getEloquentQuery()->exists());
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $service->record($recipient, $other, $this->payment());
    }

    public function test_invalid_amount_and_future_date_are_rejected(): void
    {
        [$owner, $campaign, $recipient] = $this->fixture();
        $service = app(ContributionPaymentService::class);
        foreach ([['amount' => 0], ['amount' => 1.5], ['payment_date' => today()->addDay()->toDateString()], ['method' => 'invalid']] as $invalid) {
            try {
                $service->record($recipient, $owner, $this->payment($invalid));
                $this->fail('Invalid payment accepted.');
            } catch (ValidationException) {
                $this->assertFalse($recipient->payments()->exists());
            }
        }
    }

    public function test_receipt_requires_finance_permission_and_verified_payment(): void
    {
        [$owner, $campaign, $recipient] = $this->fixture();
        $service = app(ContributionPaymentService::class);
        $payment = $service->record($recipient, $owner, $this->payment(['amount' => 55000]));
        $url = route('contribution.payments.receipt', ['payment' => $payment->id]);
        $this->actingAs($owner)->get($url)->assertOk()->assertSee('TZS 55,000')->assertSee('Contribution Receipt')->assertDontSee($recipient->phone);
        $other = User::factory()->create(['role' => User::ROLE_EVENT_ADMIN, 'is_active' => true]);
        $this->actingAs($other)->get($url)->assertForbidden();
        $this->actingAs($owner);
        $service->reverse($payment, $owner, 'Correction');
        $this->get($url)->assertNotFound();
        $campaign->update(['payment_verification_mode' => ContributionCampaign::PAYMENT_APPROVAL]);
        $pending = $service->record($recipient, $owner, $this->payment());
        $this->get(route('contribution.payments.receipt', ['payment' => $pending->id]))->assertNotFound();
    }

    private function payment(array $input = []): array
    {
        return $input + [
            'amount' => 50000,
            'method' => 'cash',
            'payment_date' => today()->toDateString(),
            'request_key' => (string) Str::uuid(),
        ];
    }

    private function fixture(array $settings = []): array
    {
        $owner = User::factory()->create(['role' => User::ROLE_EVENT_ADMIN, 'is_active' => true]);
        $campaign = ContributionCampaign::create($settings + [
            'created_by' => $owner->id, 'name' => 'Church Fund', 'campaign_type' => 'church',
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => ContributionCampaign::STATUS_ACTIVE,
        ]);
        $recipient = $campaign->recipients()->create(['name' => 'Joseph', 'phone' => '255754123456']);

        return [$owner, $campaign, $recipient];
    }
}
