<?php

namespace App\Filament\Resources\ContributionCampaignResource\Pages;

use App\Filament\Resources\ContributionCampaignResource;
use App\Filament\Resources\ContributionCampaignResource\RelationManagers\CommitteeRelationManager;
use App\Filament\Resources\ContributionCampaignResource\RelationManagers\RecipientsRelationManager;
use App\Filament\Resources\ContributionMessageSendResource;
use App\Filament\Resources\ContributionPaymentResource;
use App\Filament\Resources\ContributionReminderScheduleResource;
use App\Filament\Resources\ContributionReportResource;
use App\Models\ContributionCampaign;
use App\Services\ContributionCampaignBackupService;
use App\Services\ContributionReportService;
use App\Support\ContributionAccess;
use Filament\Actions;
use Filament\Resources\Pages\Page;
use Livewire\Attributes\Locked;

class ViewContributionCampaign extends Page
{
    protected static string $resource = ContributionCampaignResource::class;

    protected static string $view = 'filament.resources.contribution-campaign-resource.pages.view-contribution-campaign';

    public ContributionCampaign $campaign;

    #[Locked]
    public string $section = 'overview';

    public function mount(int|string $record): void
    {
        $this->campaign = ContributionCampaignResource::getEloquentQuery()->findOrFail($record);
        abort_unless(ContributionCampaignResource::canView($this->campaign), 403);
        $section = request()->query('section', 'overview');
        abort_unless(is_string($section) && in_array($section, ['overview', 'contributors', 'cards', 'committee', 'payment-claims'], true)
            && array_key_exists($section, $this->tabs()), 404);
        $this->section = $section;
    }

    public function getTitle(): string
    {
        return $this->campaign->name;
    }

    private function allows(string $capability): bool
    {
        return ContributionAccess::allows($this->campaign, auth()->user(), $capability);
    }

    private function url(string $section = 'overview'): string
    {
        return ContributionCampaignResource::getUrl('view', ['record' => $this->campaign, 'section' => $section]);
    }

    public function tabs(): array
    {
        $tabs = ['overview' => ['Overview', $this->url()], 'contributors' => ['Contributors', $this->url('contributors')]];

        if ($this->campaign->supportsPledges() && $this->allows(ContributionAccess::FINANCE_VIEW)) {
            $tabs['payments'] = ['Payments', ContributionPaymentResource::getUrl('index', ['campaign' => $this->campaign->id])];
            $tabs['payment-claims'] = ['Reported Payments', $this->url('payment-claims')];
        }
        if ($this->campaign->supportsCards() && $this->allows(ContributionAccess::CARDS)) {
            $tabs['cards'] = ['Cards', $this->url('cards')];
        }
        if ($this->allows(ContributionAccess::COMMUNICATION)) {
            $tabs['messages'] = ['Messages', ContributionMessageSendResource::getUrl('index', ['campaign' => $this->campaign->id])];
            if ($this->campaign->supportsPledges()) {
                $tabs['reminders'] = ['Reminders', ContributionReminderScheduleResource::getUrl('index', ['campaign' => $this->campaign->id])];
            }
        }
        if ($this->allows(ContributionAccess::COMMITTEE)) {
            $tabs['committee'] = ['Committee', $this->url('committee')];
        }
        if ($this->campaign->supportsPledges() && $this->allows(ContributionAccess::FINANCE_VIEW)) {
            $tabs['reports'] = ['Reports', ContributionReportResource::getUrl('index', ['campaign' => $this->campaign->id])];
        }
        if ($this->allows(ContributionAccess::SETTINGS)) {
            $tabs['settings'] = ['Settings', ContributionCampaignResource::getUrl('edit', ['record' => $this->campaign])];
        }

        return $tabs;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('campaigns')->label('All Campaigns')->icon('heroicon-o-arrow-left')->color('gray')
                ->url(ContributionCampaignResource::getUrl('index')),
            Actions\ActionGroup::make([
                Actions\Action::make('financial_excel')->label('Export Excel')->icon('heroicon-o-arrow-down-tray')->color('gray')
                    ->visible(fn (): bool => $this->campaign->supportsPledges() && $this->allows(ContributionAccess::FINANCE_VIEW))
                    ->url(fn (): string => route('contribution.reports.xlsx', ['campaign' => $this->campaign->id])),
                Actions\Action::make('backup')->label('Download Backup')->icon('heroicon-o-arrow-down-tray')->color('gray')
                    ->visible(fn (): bool => ContributionCampaignBackupService::canExport($this->campaign, auth()->user()))
                    ->url(fn (): string => route('contribution.reports.backup', ['campaign' => $this->campaign->id])),
            ])->label('Export')->icon('heroicon-o-arrow-down-tray')->color('gray')->button(),
            Actions\ActionGroup::make([
                Actions\Action::make('rotate_public_link')->label('Regenerate Public Link')->color('gray')->requiresConfirmation()
                    ->modalDescription('The previous campaign registration link and QR code will stop accepting registrations. Individual private pledge links remain unchanged.')
                    ->visible(fn (): bool => $this->campaign->acceptsPublicRegistrations() && $this->allows(ContributionAccess::SETTINGS))
                    ->action(function (): void {
                        \Illuminate\Support\Facades\DB::transaction(function (): void {
                            $campaign = ContributionCampaign::query()->lockForUpdate()->findOrFail($this->campaign->id);
                            abort_unless(ContributionAccess::allows($campaign, auth()->user(), ContributionAccess::SETTINGS)
                                && $campaign->acceptsPublicRegistrations(), 403);
                            $campaign->forceFill(['public_registration_token' => bin2hex(random_bytes(24))])->save();
                            $this->campaign->refresh();
                        });
                        \Filament\Notifications\Notification::make()->title('Public registration link regenerated')->success()->send();
                }),
                Actions\Action::make('pause_campaign')->label('Pause Campaign')->color('warning')->requiresConfirmation()
                    ->modalDescription('Stops new pledges and public registration. Existing payment reconciliation remains available.')
                    ->visible(fn (): bool => $this->campaign->supportsPledges() && $this->campaign->status === ContributionCampaign::STATUS_ACTIVE && $this->allows(ContributionAccess::SETTINGS))
                    ->action(fn () => $this->changeCampaignState('pause')),
                Actions\Action::make('complete_campaign')->label('Complete Campaign')->color('gray')->requiresConfirmation()
                    ->modalDescription(function (): string {
                        $description = 'Closes pledges and public registration. Existing payments and records remain available for reconciliation.';
                        if (! $this->allows(ContributionAccess::FINANCE_VIEW)) {
                            return $description;
                        }
                        $totals = app(ContributionReportService::class)->totals(auth()->user(), $this->campaign->id);
                        return 'Outstanding pledges: TZS '.number_format($totals->outstanding)
                            .' · Pending verification: TZS '.number_format($totals->pending).'. '.$description;
                    })
                    ->modalSubmitActionLabel('Complete Campaign')
                    ->visible(fn (): bool => $this->campaign->supportsPledges() && in_array($this->campaign->status, [ContributionCampaign::STATUS_ACTIVE, ContributionCampaign::STATUS_PAUSED], true) && $this->allows(ContributionAccess::SETTINGS))
                    ->action(fn () => $this->changeCampaignState('complete')),
                Actions\Action::make('deactivate_public_link')->label('Deactivate Public Link')->color('danger')->requiresConfirmation()
                    ->modalDescription('Revokes the current public registration link and QR code. Individual private pledge links and campaign payments are unchanged. Enable Hybrid in settings to generate a new public link.')
                    ->visible(fn (): bool => $this->campaign->supportsPledges() && $this->campaign->registration_mode !== ContributionCampaign::REGISTRATION_PRIVATE && $this->allows(ContributionAccess::SETTINGS))
                    ->action(fn () => $this->changeCampaignState('disable_link')),
            ])->label('Manage Campaign')->icon('heroicon-o-cog-6-tooth')->color('primary')->button()
                    ->visible(fn (): bool => $this->section === 'overview' && $this->campaign->supportsPledges()
                        && $this->allows(ContributionAccess::SETTINGS)),
        ];
    }

    private function changeCampaignState(string $operation): void
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($operation): void {
            $campaign = ContributionCampaign::query()->lockForUpdate()->findOrFail($this->campaign->id);
            abort_unless($campaign->supportsPledges() && ContributionAccess::allows($campaign, auth()->user(), ContributionAccess::SETTINGS), 403);
            $before = ['status' => $campaign->status, 'registration_mode' => $campaign->registration_mode];
            if ($operation === 'disable_link') {
                abort_unless($campaign->registration_mode !== ContributionCampaign::REGISTRATION_PRIVATE, 409);
                $campaign->registration_mode = ContributionCampaign::REGISTRATION_PRIVATE;
            } else {
                abort_unless(in_array($operation, ['pause', 'complete'], true), 400);
                abort_unless(in_array($campaign->status, $operation === 'pause'
                    ? [ContributionCampaign::STATUS_ACTIVE] : [ContributionCampaign::STATUS_ACTIVE, ContributionCampaign::STATUS_PAUSED], true), 409);
                $campaign->status = $operation === 'pause' ? ContributionCampaign::STATUS_PAUSED : ContributionCampaign::STATUS_COMPLETED;
            }
            $campaign->save();
            \App\Services\AuditLogService::record(
                action: 'contribution.campaign_state_changed', subject: $campaign, eventId: $campaign->event_id,
                description: 'Campaign management action: '.$operation,
                oldValues: $before, newValues: ['status' => $campaign->status, 'registration_mode' => $campaign->registration_mode], userId: auth()->id(),
            );
            $this->campaign->refresh();
        });
        \Filament\Notifications\Notification::make()->title('Campaign updated')->success()->send();
    }

    protected function getViewData(): array
    {
        $this->campaign->refresh();
        abort_unless(ContributionCampaignResource::canView($this->campaign), 403);
        $tabs = $this->tabs();
        abort_unless(array_key_exists($this->section, $tabs), 403);

        $totals = $this->section === 'overview' && $this->campaign->supportsPledges()
            && $this->allows(ContributionAccess::FINANCE_VIEW)
            ? app(ContributionReportService::class)->totals(auth()->user(), $this->campaign->id) : null;

        $cardStats = $this->section === 'cards'
            ? $this->campaign->recipients()->selectRaw('COUNT(*) as total')
                ->selectRaw("SUM(CASE WHEN generation_status = ? THEN 1 ELSE 0 END) as generated", ['generated'])
                ->selectRaw("SUM(CASE WHEN generation_status = ? THEN 1 ELSE 0 END) as failed", ['failed'])->first()
            : null;

        return [
            'campaign' => $this->campaign,
            'tabs' => $tabs,
            'section' => $this->section,
            'totals' => $totals,
            'contributorCount' => $this->section === 'overview' ? $this->campaign->recipients()->count() : null,
            'cardStats' => $cardStats,
            'canViewPublicRegistration' => $this->section === 'overview' && $this->campaign->supportsPledges()
                && $this->allows(ContributionAccess::LINKS),
            'publicRegistrationUrl' => $this->section === 'overview' && $this->campaign->acceptsPublicRegistrations()
                && $this->allows(ContributionAccess::LINKS)
                ? route('contribution.public.show', ['token' => $this->campaign->public_registration_token]) : null,
            'pendingClaims' => $this->section === 'overview' && $this->allows(ContributionAccess::FINANCE_VIEW)
                ? $this->campaign->publicPaymentClaims()->where('status', 'pending')->count() : null,
            'claimsManager' => \App\Filament\Resources\ContributionCampaignResource\RelationManagers\PublicPaymentClaimsRelationManager::class,
            'canDesign' => $this->allows(ContributionAccess::SETTINGS) && $this->campaign->supportsCards(),
            'recipientsManager' => RecipientsRelationManager::class,
            'committeeManager' => CommitteeRelationManager::class,
        ];
    }
}
