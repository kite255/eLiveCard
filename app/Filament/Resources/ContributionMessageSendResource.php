<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ContributionMessageSendResource\Pages;
use App\Models\ContributionCampaign;
use App\Models\ContributionMessageSend;
use App\Services\ContributionSmsService;
use App\Support\ContributionAccess;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ContributionMessageSendResource extends Resource
{
    protected static ?string $model = ContributionMessageSend::class;
    protected static ?string $navigationIcon = 'heroicon-o-chat-bubble-left-right';
    protected static ?string $navigationGroup = 'Contribution Management';
    protected static ?string $navigationLabel = 'Message History';
    protected static ?int $navigationSort = 7;

    public static function canViewAny(): bool
    {
        return ContributionAccess::scope(ContributionCampaign::query(), auth()->user(), ContributionAccess::COMMUNICATION)->exists();
    }

    public static function canCreate(): bool { return false; }
    public static function canEdit($record): bool { return false; }
    public static function canDelete($record): bool { return false; }

    public static function canView($record): bool
    {
        return $record instanceof ContributionMessageSend
            && ContributionAccess::allows($record->campaign, auth()->user(), ContributionAccess::COMMUNICATION);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['campaign', 'recipient', 'requester', 'schedule'])
            ->whereIn('contribution_campaign_id', ContributionAccess::scope(
                ContributionCampaign::query(), auth()->user(), ContributionAccess::COMMUNICATION
            )->select('contribution_campaigns.id'));
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->columns([
            Tables\Columns\TextColumn::make('campaign.name')->label('Campaign')->searchable(),
            Tables\Columns\TextColumn::make('recipient.name')->label('Contributor')->searchable(),
            Tables\Columns\TextColumn::make('channel')->badge()->formatStateUsing(fn (string $state): string => $state === 'sms' ? 'SMS' : 'WhatsApp'),
            Tables\Columns\TextColumn::make('kind')->label('Message')->formatStateUsing(fn (string $state): string => ContributionMessageSend::kinds()[$state] ?? $state),
            Tables\Columns\TextColumn::make('language')->label('Language')->formatStateUsing(fn (string $state): string => $state === 'sw' ? 'Kiswahili' : 'English'),
            Tables\Columns\TextColumn::make('status')->badge()->color(fn (string $state): string => match ($state) {
                'delivered', 'read' => 'success',
                'submitted', 'sent', 'logged' => 'info',
                'failed', 'review_required' => 'danger',
                default => 'warning',
            }),
            Tables\Columns\TextColumn::make('schedule.scheduled_at')->label('Scheduled for')->dateTime('d M Y H:i')->placeholder('Manual'),
            Tables\Columns\TextColumn::make('requester.name')->label('Requested by'),
            Tables\Columns\TextColumn::make('created_at')->label('Requested at')->dateTime('d M Y H:i'),
            Tables\Columns\TextColumn::make('submitted_at')->dateTime('d M Y H:i')->placeholder('—'),
            Tables\Columns\TextColumn::make('checked_at')->label('Status checked at')->dateTime('d M Y H:i')->placeholder('—'),
            Tables\Columns\TextColumn::make('error')->wrap()->placeholder('—'),
        ])->filters([
            Tables\Filters\SelectFilter::make('channel')->options(['sms' => 'SMS', 'whatsapp' => 'WhatsApp']),
            Tables\Filters\SelectFilter::make('kind')->options(ContributionMessageSend::kinds()),
            Tables\Filters\SelectFilter::make('status')->options(array_combine(
                ['queued', 'processing', 'submitted', 'sent', 'pending', 'delivered', 'read', 'logged', 'skipped', 'failed', 'review_required'],
                ['Queued', 'Processing', 'Submitted', 'Sent', 'Pending', 'Delivered', 'Read', 'Log only', 'Skipped', 'Failed', 'Review required']
            )),
        ])->actions([
            Tables\Actions\Action::make('refresh_delivery')->label('Check Delivery')->icon('heroicon-o-arrow-path')
                ->visible(fn (ContributionMessageSend $record): bool => static::canView($record)
                    && $record->channel === 'sms' && filled($record->provider_message_id) && in_array($record->status, ['submitted', 'pending'], true))
                ->action(function (ContributionMessageSend $record): void {
                    $result = app(ContributionSmsService::class)->refreshDelivery($record, auth()->user());
                    Notification::make()->title($result)->send();
                }),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListContributionMessageSends::route('/')];
    }
}
