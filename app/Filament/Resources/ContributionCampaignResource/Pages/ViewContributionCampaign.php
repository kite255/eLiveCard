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
            Actions\Action::make('campaigns')->label('All Campaigns')->color('gray')
                ->url(ContributionCampaignResource::getUrl('index')),
            Actions\Action::make('backup')->label('Download Backup')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->visible(fn (): bool => ContributionCampaignBackupService::canExport($this->campaign, auth()->user()))
                ->url(fn (): string => route('contribution.reports.backup', ['campaign' => $this->campaign->id])),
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
            Actions\Action::make('manage_contributors')->label('Manage Contributors')
                ->visible(fn (): bool => $this->section === 'overview')
                ->url(fn (): string => $this->url('contributors')),
        ];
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
