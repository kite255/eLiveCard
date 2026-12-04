<?php

namespace Tests\Feature;

use App\Http\Controllers\InviteePageController;
use App\Models\Invitee;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class InvitationOpenAuditCacheFailureTest extends TestCase
{
    private function controller(): InviteePageController
    {
        return new class extends InviteePageController {
            public function audit(Invitee $invitee, Request $request): void
            {
                $this->auditInvitationOpen($invitee, $request);
            }

            public function limit(Invitee $invitee, Request $request): void
            {
                $this->ensureSubmissionRateLimit('wish', $invitee, $request);
            }
        };
    }

    public function test_audit_cache_failure_does_not_propagate(): void
    {
        Cache::shouldReceive('add')->once()->andThrow(new RuntimeException('Simulated cache directory failure'));
        $invitee = (new Invitee())->forceFill(['id' => 123, 'event_id' => 1]);

        $this->controller()->audit($invitee, Request::create('/preview'));

        $this->assertTrue(true);
    }

    public function test_duplicate_audit_claim_remains_skipped(): void
    {
        Cache::shouldReceive('add')->once()->andReturn(false);
        $invitee = (new Invitee())->forceFill(['id' => 123, 'event_id' => 1]);

        $this->controller()->audit($invitee, Request::create('/preview'));

        $this->assertTrue(true);
    }

    public function test_submission_duplicate_protection_remains_enforced(): void
    {
        Cache::shouldReceive('add')->once()->andReturn(false);
        $this->expectException(ValidationException::class);

        $this->controller()->limit((new Invitee())->forceFill(['id' => 123]), Request::create('/preview'));
    }

    public function test_submission_cache_failure_is_not_bypassed(): void
    {
        Cache::shouldReceive('add')->once()->andThrow(new RuntimeException('Cache unavailable'));
        $this->expectException(RuntimeException::class);

        $this->controller()->limit((new Invitee())->forceFill(['id' => 123]), Request::create('/preview'));
    }
}
