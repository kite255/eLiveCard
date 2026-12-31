<?php

namespace App\Providers\Filament;

use App\Filament\Pages\Auth\Login;
use App\Filament\Resources\ContributionCampaignResource;
use App\Filament\Resources\ContributionPaymentResource;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\MaxWidth;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class ContributionPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel->id('contributions')->path('contributions')
            ->login(Login::class)
            ->brandName('eLive Card')->brandLogo(asset('images/elive-card-logo.png'))
            ->darkModeBrandLogo(asset('images/elive-card-logo.png'))->brandLogoHeight('2.35rem')
            ->favicon(asset('favicon.ico'))
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->colors(['primary' => Color::hex('#213B73'), 'warning' => Color::hex('#FD9618'), 'gray' => Color::Slate])
            ->maxContentWidth(MaxWidth::Full)
            ->sidebarCollapsibleOnDesktop()
            ->homeUrl(fn (): string => \App\Filament\Resources\ContributionReportResource::canViewAny()
                ? \App\Filament\Resources\ContributionReportResource::getUrl('index', panel: 'contributions')
                : ContributionCampaignResource::getUrl('index', panel: 'contributions'))
            ->resources([\App\Filament\Resources\ContributionWhatsAppTemplateResource::class, ContributionCampaignResource::class, ContributionPaymentResource::class, \App\Filament\Resources\ContributionMessageSendResource::class, \App\Filament\Resources\ContributionReminderScheduleResource::class, \App\Filament\Resources\ContributionReportResource::class, \App\Filament\Resources\ContributionContributorReportResource::class])
            ->middleware([
                EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class,
                AuthenticateSession::class, ShareErrorsFromSession::class, VerifyCsrfToken::class,
                SubstituteBindings::class, DisableBladeIconComponents::class, DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([Authenticate::class], isPersistent: true);
    }
}
