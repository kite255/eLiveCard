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
        return ContributionAccess::canCreate(auth()->user())
            || ContributionAccess::scope(ContributionCampaign::query(), auth()->user(), ContributionAccess::COMMUNICATION)->exists();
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
            Tables\Columns\TextColumn::make('kind')->label('Message')->formatStateUsing(fn (string $state): string => (['contribution_card' => 'Contribution card'] + ContributionSmsService::smsKinds())[$state] ?? $state),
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
            Tables\Filters\SelectFilter::make('contribution_campaign_id')->label('Campaign')
                ->options(fn (): array => ContributionAccess::scope(ContributionCampaign::query(), auth()->user(), ContributionAccess::COMMUNICATION)->orderBy('name')->pluck('name', 'id')->all()),
            Tables\Filters\SelectFilter::make('channel')->options(['sms' => 'SMS', 'whatsapp' => 'WhatsApp']),
            Tables\Filters\SelectFilter::make('kind')->options(['contribution_card' => 'Contribution card'] + ContributionSmsService::smsKinds()),
            Tables\Filters\SelectFilter::make('contributor')->label('Contributor')
                ->relationship('recipient', 'name', fn (Builder $query) => $query->whereIn('contribution_campaign_id',
                    ContributionAccess::scope(ContributionCampaign::query(), auth()->user(), ContributionAccess::COMMUNICATION)->select('contribution_campaigns.id')))
                ->searchable(),
            Tables\Filters\SelectFilter::make('status')->options(array_combine(
                ['queued', 'processing', 'submitted', 'sent', 'pending', 'delivered', 'read', 'logged', 'skipped', 'failed', 'review_required'],
                ['Queued', 'Processing', 'Submitted', 'Sent', 'Pending', 'Delivered', 'Read', 'Log only', 'Skipped', 'Failed', 'Review required']
            )),
        ])->actions([
            Tables\Actions\Action::make('view_sms_template')->label('View SMS Text')->icon('heroicon-o-document-text')
                ->visible(fn (ContributionMessageSend $record): bool => static::canView($record) && $record->channel === 'sms')
                ->modalHeading('SMS message template')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                ->form([\Filament\Forms\Components\Placeholder::make('message')->label('Text and placeholders')
                    ->content(function (ContributionMessageSend $record): string {
                        abort_unless(static::canView($record), 403);
                        return $record->sms_body_template ?? ContributionSmsService::defaultTemplate($record->kind, $record->language);
                    })]),
            Tables\Actions\Action::make('cancel_queued')->label('Cancel Queued')->requiresConfirmation()
                ->visible(fn (ContributionMessageSend $record): bool => static::canView($record) && $record->status === 'queued')
                ->action(function (ContributionMessageSend $record): void {
                    abort_unless(static::canView($record), 403);
                    $changed = ContributionMessageSend::query()->whereKey($record->id)->where('status', 'queued')
                        ->update(['status' => 'skipped', 'error' => 'Cancelled by operator before processing.', 'updated_at' => now()]);
                    Notification::make()->title($changed ? 'Queued request cancelled' : 'Request already processing or completed')->send();
                }),
            Tables\Actions\Action::make('resolve_uncertain')->label('Confirm Not Accepted')->color('danger')
                ->visible(fn (ContributionMessageSend $record): bool => static::canView($record)
                    && ($record->status === 'review_required' || ($record->status === 'processing' && $record->updated_at->lt(now()->subMinutes(10)))))
                ->form([\Filament\Forms\Components\Textarea::make('reason')->required()->maxLength(500)
                    ->helperText('Verify in the provider dashboard that the message was not accepted. Record the evidence here.')])
                ->requiresConfirmation()
                ->action(function (ContributionMessageSend $record, array $data): void {
                    abort_unless(static::canView($record), 403);
                    $changed = ContributionMessageSend::query()->whereKey($record->id)
                        ->where(function (Builder $query): void {
                            $query->where('status', 'review_required')->orWhere(fn (Builder $q) => $q->where('status', 'processing')->where('updated_at', '<', now()->subMinutes(10)));
                        })->update(['status' => 'failed', 'error' => 'Operator confirmed not accepted: '.$data['reason'], 'checked_at' => now(), 'updated_at' => now()]);
                    if ($changed) {
                        \App\Services\AuditLogService::record(action: 'contribution.message_review_resolved', subject: $record,
                            eventId: $record->campaign->event_id, description: 'Operator confirmed provider did not accept message.',
                            newValues: ['reason' => $data['reason']], userId: auth()->id());
                    }
                    Notification::make()->title($changed ? 'Review resolved; reopen the send action to retry' : 'Status changed; refresh history')->send();
                }),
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
