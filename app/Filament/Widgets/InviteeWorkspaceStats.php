<?php

namespace App\Filament\Widgets;

use App\Models\Invitee;
use App\Models\Event;
use App\Services\InviteeWorkspaceStatistics;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class InviteeWorkspaceStats extends StatsOverviewWidget
{
    protected static bool $isDiscovered = false;
    protected static ?string $pollingInterval = null;
    public ?Event $record = null;

    public static function canView(): bool
    {
        return auth()->user()?->canManageInvitees() ?? false;
    }

    protected function getColumns(): int
    {
        return 3;
    }

    protected function getStats(): array
    {
        $user = auth()->user();
        abort_unless($user?->canManageInvitees(), 403);
        $query = Invitee::query()->whereHas('event', fn ($events) => $events->visibleTo($user));
        if ($this->record) {
            abort_unless($user->canManageEvent($this->record), 403);
            $query->where('event_id', $this->record->id);
        }
        $s = app(InviteeWorkspaceStatistics::class)->summarize($query);
        return [
            Stat::make('Total Invitees', number_format($s['invitees']))->description('Invitation cardholders'),
            Stat::make('Attending', number_format($s['attending']))->description(number_format($s['confirmed_guests']).' confirmed guests')->color('success'),
            Stat::make('Pending RSVP', number_format($s['pending']))->color('warning'),
            Stat::make('Not Attending', number_format($s['declined']))->color('danger'),
            Stat::make('Maybe', number_format($s['maybe']))->color('gray'),
            Stat::make('Checked In', number_format($s['checked_in_guests']))->description(number_format($s['checked_in_invitees']).' cardholders admitted')->color('primary'),
        ];
    }
}
