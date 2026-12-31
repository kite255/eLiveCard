<?php

namespace App\Filament\Resources\ContributionCampaignResource\RelationManagers;

use App\Jobs\GenerateContributionCardJob;
use App\Services\ContributionCardSendService;
use App\Exports\ContributionRecipientsSampleExport;
use App\Imports\ContributionRecipientsImport;
use App\Models\ContributionRecipient;
use App\Models\ContributionCampaign;
use App\Filament\Resources\ContributionCampaignResource;
use App\Services\ContributionCardDownloadService;
use App\Services\ContributionPledgeService;
use App\Services\ContributionPaymentService;
use App\Support\ContributionAccess;
use App\Models\ContributionPayment;
use App\Filament\Resources\ContributionPaymentResource;
use Illuminate\Support\Str;
use App\Support\WhatsAppPhone;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class RecipientsRelationManager extends RelationManager
{
    protected static string $relationship = 'recipients';
    protected static ?string $title = 'Contributors';
    protected static ?string $modelLabel = 'Contributor';
    protected static ?string $pluralModelLabel = 'Contributors';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof ContributionCampaign
            && ContributionCampaignResource::canView($ownerRecord);
    }

    public function isReadOnly(): bool
    {
        // Explicit action permissions apply even on the campaign view page.
        return false;
    }

    private array $capabilityCache = [];

    private function permitted(string $capability): bool
    {
        return $this->capabilityCache[$capability] ??= ContributionAccess::allows($this->getOwnerRecord(), auth()->user(), $capability);
    }

    private function authorizeCapability(string $capability): void
    {
        $campaign = $this->getOwnerRecord()->fresh();
        abort_unless($campaign && ContributionAccess::allows($campaign, auth()->user(), $capability)
            && ($capability !== ContributionAccess::CARDS || $campaign->supportsCards()), 403);
    }

    private function sortFinance(\Illuminate\Database\Eloquent\Builder $query, string $field, string $direction): \Illuminate\Database\Eloquent\Builder
    {
        if (! $this->getOwnerRecord()->supportsPledges() || ! $this->permitted($field === 'pledged' ? ContributionAccess::PLEDGES : ContributionAccess::FINANCE_VIEW)
            && ! $this->permitted(ContributionAccess::FINANCE_VIEW)) {
            return $query;
        }
        $direction = $direction === 'desc' ? 'DESC' : 'ASC';
        $pledged = 'COALESCE((SELECT amount FROM contribution_pledges WHERE contribution_recipient_id = contribution_recipients.id ORDER BY id DESC LIMIT 1), 0)';
        $paid = 'COALESCE((SELECT SUM(amount) FROM contribution_payments WHERE contribution_recipient_id = contribution_recipients.id AND status = ?), 0)';

        return match ($field) {
            'pledged' => $query->orderByRaw("$pledged $direction"),
            'paid' => $query->orderByRaw("$paid $direction", [ContributionPayment::STATUS_VERIFIED]),
            'outstanding' => $query->orderByRaw("CASE WHEN $pledged > $paid THEN $pledged - $paid ELSE 0 END $direction", [ContributionPayment::STATUS_VERIFIED, ContributionPayment::STATUS_VERIFIED]),
            default => $query,
        };
    }

    private function hasSharedPhone(?string $state, ?Model $record = null): bool
    {
        $phone = WhatsAppPhone::normalize((string) $state);

        return $phone && $this->getOwnerRecord()->recipients()
            ->where('phone', $phone)
            ->when($record instanceof ContributionRecipient && $record->exists,
                fn ($query) => $query->where('id', '!=', $record->getKey()))
            ->exists();
    }

    private function confirmSharedPhone(array $data, ?ContributionRecipient $record = null): array
    {
        $phone = WhatsAppPhone::normalize((string) ($data['phone'] ?? ''));
        if ($phone !== $record?->phone && $this->hasSharedPhone($phone, $record)
            && ! ($data['confirm_shared_phone'] ?? false)) {
            throw ValidationException::withMessages(['confirm_shared_phone' => 'Confirm that these contributors intentionally share a phone.']);
        }

        unset($data['confirm_shared_phone']);
        return $data;
    }

    private function sharedPhoneQuery(): \Illuminate\Database\Query\Builder
    {
        return \Illuminate\Support\Facades\DB::table('contribution_recipients as shared')
            ->whereColumn('shared.contribution_campaign_id', 'contribution_recipients.contribution_campaign_id')
            ->whereColumn('shared.phone', 'contribution_recipients.phone')
            ->whereColumn('shared.id', '!=', 'contribution_recipients.id');
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')
                ->label('Full Name')->required()->maxLength(255),
            Forms\Components\TextInput::make('phone')
                ->label('Phone Number')->tel()->required()->maxLength(32)->live(onBlur: true)
                ->helperText(function (?string $state, ?Model $record): string {
                    if ($this->hasSharedPhone($state, $record)) {
                        return 'Another contributor in this campaign uses this number. You may continue if they intentionally share a phone.';
                    }

                    return 'Use 0712345678 or include the country code for international WhatsApp numbers, for example +254712345678.';
                })
                ->rule(function (): \Closure {
                    return function (string $attribute, mixed $value, \Closure $fail): void {
                        if (! WhatsAppPhone::normalize((string) $value)) {
                            $fail('Enter a Tanzanian mobile number or a WhatsApp number with its country code.');
                        }
                    };
                })
                ->dehydrateStateUsing(function (?string $state): string {
                    return WhatsAppPhone::normalize($state)
                        ?? (string) $state;
                }),
            Forms\Components\Checkbox::make('confirm_shared_phone')
                ->label('I confirm these contributors intentionally share a phone number')
                ->default(false)->rule('accepted')
                ->visible(fn (Forms\Get $get, ?Model $record): bool => $this->hasSharedPhone($get('phone'), $record)
                    && WhatsAppPhone::normalize((string) $get('phone')) !== ($record instanceof ContributionRecipient ? $record->phone : null))
                ->columnSpanFull(),
        ])->columns(2);
    }

    public function applyContributorStatusFilter(string $status): void
    {
        $this->authorizeCapability(ContributionAccess::FINANCE_VIEW);
        abort_unless($this->getOwnerRecord()->fresh()?->supportsPledges(), 403);
        abort_unless($status === 'all' || array_key_exists($status, $this->contributorStatusOptions()), 422);

        // Use the same Filament filter state as the standard filter menu.
        // Keep other filters and search intact, and let Filament reset the page and selection.
        $this->tableFilters['financial_status']['value'] = $status === 'all' ? null : $status;
        $this->updatedTableFilters();
    }

    private function contributorStatusOptions(): array
    {
        return ['settled_all' => 'Settled (fully paid or exceeded)'] + \App\Services\ContributionReportService::statuses();
    }

    private static function displayPhone(?string $phone): string
    {
        $phone = (string) $phone;
        if (preg_match('/^255([0-9]{3})([0-9]{3})([0-9]{3})$/', $phone, $parts)) {
            return '+255 '.$parts[1].' '.$parts[2].' '.$parts[3];
        }

        return preg_match('/^[0-9]{8,15}$/', $phone) ? '+'.$phone : $phone;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (\Illuminate\Database\Eloquent\Builder $query) => $query->with('latestPledge')->withSum('verifiedPayments', 'amount')->withExists(['payments', 'messageSends', 'publicPaymentClaims'])
                ->addSelect(['shared_phone_count' => $this->sharedPhoneQuery()->selectRaw('COUNT(*)')])
                ->with($this->permitted(ContributionAccess::COMMUNICATION) ? ['latestSmsSend', 'latestWhatsAppSend'] : []))
            ->defaultSort('created_at', 'desc')
            ->description(function (): ?\Illuminate\Contracts\Support\Htmlable {
                if (! $this->getOwnerRecord()->supportsPledges() || ! $this->permitted(ContributionAccess::FINANCE_VIEW)) {
                    return null;
                }
                $totals = app(\App\Services\ContributionReportService::class)->totals(auth()->user(), $this->getOwnerRecord()->id);

                return new \Illuminate\Support\HtmlString(view('filament.contributions.contributor-status-filters', [
                    'counts' => [
                        'all' => [number_format($totals->contributors).' contributors', 'All contribution statuses'],
                        'no_pledge' => ['No pledge · '.number_format($totals->no_pledge), 'No pledge'],
                        'unpaid' => ['Unpaid · '.number_format($totals->unpaid), 'Unpaid'],
                        'partial' => ['Partially paid · '.number_format($totals->partial), 'Partially paid'],
                        'settled_all' => ['Settled · '.number_format($totals->settled), 'Fully paid or exceeded'],
                        'direct' => ['Direct · '.number_format($totals->direct), 'Direct contributions'],
                        'cancelled' => ['Cancelled · '.number_format($totals->cancelled), 'Cancelled pledges'],
                    ],
                    'selected' => $this->tableFilters['financial_status']['value'] ?? 'all',
                ])->render());
            })
            ->emptyStateHeading('No contributors yet')
            ->emptyStateDescription('Import an Excel file containing name and phone columns, or add a member manually.')
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Contributor')->sortable()->weight('bold')
                    ->description(fn (ContributionRecipient $record): string => self::displayPhone($record->phone)
                        . ((int) $record->shared_phone_count > 0 ? ' · Shared phone ('.((int) $record->shared_phone_count + 1).')' : ''))
                    ->wrap()
                    ->searchable(query: function (\Illuminate\Database\Eloquent\Builder $query, string $search): void {
                        $query->where(function ($query) use ($search): void {
                            $query->whereRaw('LOWER(contribution_recipients.name) LIKE ?', ['%'.mb_strtolower($search).'%']);
                            if (preg_match('/^[+0-9\\s().-]+$/', $search)) {
                                $digits = preg_replace('/\\D/', '', $search);
                                if ($digits !== '') {
                                    $query->orWhere('contribution_recipients.phone', 'like', '%'.$digits.'%');
                                    if (str_starts_with($digits, '0')) {
                                        $query->orWhere('contribution_recipients.phone', 'like', '255'.substr($digits, 1).'%');
                                    }
                                }
                            }
                        });
                    })
                    ->extraHeaderAttributes(['class' => 'elive-contributor-name-header'])
                    ->extraCellAttributes(['class' => 'elive-contributor-name-cell']),
                Tables\Columns\TextColumn::make('phone')->copyable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('registration_source')->label('Registration')
                    ->getStateUsing(fn (ContributionRecipient $record): string => $record->public_registered_at ? 'Self-registered' : 'Manual / imported')
                    ->badge()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('phone_verification')->label('Phone verification')
                    ->getStateUsing(fn (ContributionRecipient $record): string => $record->phone_verified_at ? 'Verified' : ($record->public_registered_at ? 'Unverified' : 'Not checked'))
                    ->badge()->color(fn (string $state): string => match ($state) { 'Verified' => 'success', 'Unverified' => 'warning', default => 'gray' })
                    ->visible(fn (): bool => $this->getOwnerRecord()->supportsPledges())->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('latestPledge.amount')
                    ->label('Pledged (TZS)')->numeric()->alignEnd()->placeholder('No pledge')
                    ->sortable(query: fn (\Illuminate\Database\Eloquent\Builder $query, string $direction) => $this->sortFinance($query, 'pledged', $direction))
                    ->visible(fn (): bool => $this->getOwnerRecord()->supportsPledges() && ($this->permitted(ContributionAccess::PLEDGES) || $this->permitted(ContributionAccess::FINANCE_VIEW))),
                Tables\Columns\TextColumn::make('verified_payment_total')
                    ->label('Paid (TZS)')->numeric()->alignEnd()
                    ->color(fn (ContributionRecipient $record): string => $record->verified_payment_total > 0 ? 'success' : 'gray')
                    ->sortable(query: fn (\Illuminate\Database\Eloquent\Builder $query, string $direction) => $this->sortFinance($query, 'paid', $direction))
                    ->visible(fn (): bool => $this->getOwnerRecord()->supportsPledges() && $this->permitted(ContributionAccess::FINANCE_VIEW)),
                Tables\Columns\TextColumn::make('outstanding_amount')
                    ->label('Balance (TZS)')->numeric()->alignEnd()->placeholder('—')
                    ->getStateUsing(fn (ContributionRecipient $record): ?int => ($record->latestPledge?->amount ?? 0) > 0 ? $record->outstanding_amount : null)
                    ->color(fn (ContributionRecipient $record): string => $record->outstanding_amount > 0 ? 'warning' : 'gray')
                    ->sortable(query: fn (\Illuminate\Database\Eloquent\Builder $query, string $direction) => $this->sortFinance($query, 'outstanding', $direction))
                    ->visible(fn (): bool => $this->getOwnerRecord()->supportsPledges() && $this->permitted(ContributionAccess::FINANCE_VIEW)),
                Tables\Columns\TextColumn::make('contribution_status')
                    ->label('Status')->badge()->color(fn (string $state): string => match ($state) {
                        'Fully paid', 'Direct contribution', 'Exceeded pledge' => 'success',
                        'Partially paid' => 'warning', 'Unpaid' => 'danger', default => 'gray',
                    })
                    ->visible(fn (): bool => $this->getOwnerRecord()->supportsPledges() && $this->permitted(ContributionAccess::FINANCE_VIEW)),
                Tables\Columns\TextColumn::make('generation_status')
                    ->visible(fn (): bool => $this->getOwnerRecord()->supportsCards())
                    ->label('Card')->badge()
                    ->formatStateUsing(fn (?string $state): string => ucfirst(str_replace('_', ' ', $state ?: 'pending')))
                    ->color(fn (?string $state): string => $this->statusColor((string) $state)),
                Tables\Columns\TextColumn::make('whatsapp_status')
                    ->visible(fn (): bool => $this->getOwnerRecord()->supportsCards())
                    ->label('Card delivery')
                    ->formatStateUsing(fn (?string $state): string => ucfirst(str_replace('_', ' ', $state ?: 'not sent')))
                    ->badge()
                    ->color(fn (?string $state): string => $this->statusColor((string) $state)),
                Tables\Columns\TextColumn::make('latestSmsSend.status')->label('Latest SMS')
                    ->getStateUsing(fn (ContributionRecipient $record): string => $record->latestSmsSend?->status ?? 'not_sent')
                    ->description(fn (ContributionRecipient $record): ?string => $record->latestSmsSend?->updated_at?->format('d M Y, H:i'))
                    ->formatStateUsing(fn (string $state): string => ucfirst(str_replace('_', ' ', $state)))
                    ->badge()->color(fn (string $state): string => $this->statusColor($state))
                    ->visible(fn (): bool => $this->permitted(ContributionAccess::COMMUNICATION))
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('latestWhatsAppSend.status')->label('Latest WhatsApp')
                    ->getStateUsing(fn (ContributionRecipient $record): string => $record->latestWhatsAppSend?->status ?? 'not_sent')
                    ->description(fn (ContributionRecipient $record): ?string => $record->latestWhatsAppSend?->updated_at?->format('d M Y, H:i'))
                    ->formatStateUsing(fn (string $state): string => ucfirst(str_replace('_', ' ', $state)))
                    ->badge()->color(fn (string $state): string => $this->statusColor($state))
                    ->visible(fn (): bool => $this->permitted(ContributionAccess::COMMUNICATION))
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('sent_at')
                    ->visible(fn (): bool => $this->getOwnerRecord()->supportsCards())
                    ->label('Sent At')->dateTime('d M Y, H:i')->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('delivered_at')
                    ->visible(fn (): bool => $this->getOwnerRecord()->supportsCards())
                    ->label('Delivered At')->dateTime('d M Y, H:i')->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('read_at')
                    ->visible(fn (): bool => $this->getOwnerRecord()->supportsCards())
                    ->label('Read At')->dateTime('d M Y, H:i')->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('last_reply_message')
                    ->visible(fn (): bool => $this->getOwnerRecord()->supportsCards())
                    ->label('Receiver Comment')
                    ->limit(55)
                    ->wrap()
                    ->placeholder('—')
                    ->tooltip(fn (ContributionRecipient $record): ?string => $record->last_reply_message)
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('last_reply_at')
                    ->visible(fn (): bool => $this->getOwnerRecord()->supportsCards())
                    ->label('Reply At')->dateTime('d M Y, H:i')->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('last_error')
                    ->visible(fn (): bool => $this->getOwnerRecord()->supportsCards())
                    ->label('Last Error')->limit(45)
                    ->tooltip(fn (ContributionRecipient $record): ?string => $record->last_error)
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('financial_status')
                    ->label('Contribution status')
                    ->options($this->contributorStatusOptions())
                    ->visible(fn (): bool => $this->getOwnerRecord()->supportsPledges() && $this->permitted(ContributionAccess::FINANCE_VIEW))
                    ->query(function (\Illuminate\Database\Eloquent\Builder $query, array $data): \Illuminate\Database\Eloquent\Builder {
                        if (blank($data['value'] ?? null) || ! $this->getOwnerRecord()->supportsPledges()
                            || ! $this->permitted(ContributionAccess::FINANCE_VIEW)) {
                            return $query;
                        }
                        $reports = app(\App\Services\ContributionReportService::class);
                        $matching = $reports->filterStatus(
                            $reports->recipients(auth()->user(), $this->getOwnerRecord()->id), $data['value']
                        )->select('contribution_recipients.id');
                        return $query->whereIn('contribution_recipients.id', $matching);
                    }),
                Tables\Filters\Filter::make('outstanding_only')->label('Outstanding balance only')
                    ->visible(fn (): bool => $this->getOwnerRecord()->supportsPledges() && $this->permitted(ContributionAccess::FINANCE_VIEW))
                    ->query(fn (\Illuminate\Database\Eloquent\Builder $query) => $query->whereIn('contribution_recipients.id',
                        app(\App\Services\ContributionReportService::class)->recipients(auth()->user(), $this->getOwnerRecord()->id)
                            ->whereRaw('COALESCE(latest.amount, 0) > COALESCE(payment_totals.paid, 0)')->select('contribution_recipients.id'))),
                Tables\Filters\Filter::make('pending_payments')->label('Pending payment verification')
                    ->visible(fn (): bool => $this->getOwnerRecord()->supportsPledges() && $this->permitted(ContributionAccess::FINANCE_VIEW))
                    ->query(fn (\Illuminate\Database\Eloquent\Builder $query) => $this->permitted(ContributionAccess::FINANCE_VIEW) ? $query->whereHas('payments', fn ($payments) => $payments->where('status', ContributionPayment::STATUS_PENDING)) : $query),
                Tables\Filters\SelectFilter::make('registration_source')
                    ->label('Registration source')->options(['public' => 'Self-registered', 'manual' => 'Manual / imported'])
                    ->visible(fn (): bool => $this->getOwnerRecord()->supportsPledges())
                    ->query(fn (\Illuminate\Database\Eloquent\Builder $query, array $data) => match ($data['value'] ?? null) {
                        'public' => $query->whereNotNull('public_registered_at'),
                        'manual' => $query->whereNull('public_registered_at'),
                        default => $query,
                    }),
                Tables\Filters\Filter::make('shared_phone')->label('Shared phone numbers')
                    ->query(fn (\Illuminate\Database\Eloquent\Builder $query) => $query->whereExists($this->sharedPhoneQuery()->selectRaw('1'))),
                Tables\Filters\SelectFilter::make('generation_status')->label('Card status')
                    ->options(['pending' => 'Pending', 'processing' => 'Processing', 'generated' => 'Generated', 'failed' => 'Failed'])
                    ->visible(fn (): bool => $this->getOwnerRecord()->supportsCards()),
                $this->messageStatusFilter('sms', 'latestSmsSend', 'Latest SMS status'),
                $this->messageStatusFilter('whatsapp', 'latestWhatsAppSend', 'Latest WhatsApp status'),
                Tables\Filters\SelectFilter::make('whatsapp_status')
                    ->label('Card WhatsApp delivery')
                    ->options(['not_sent' => 'Not sent', 'submitted' => 'Submitted', 'sent' => 'Sent', 'delivered' => 'Delivered', 'read' => 'Read', 'failed' => 'Failed'])
                    ->visible(fn (): bool => $this->getOwnerRecord()->supportsCards()),
            ])
            ->headerActions([
                Tables\Actions\CreateAction::make()
                    ->visible(fn (): bool => $this->permitted(ContributionAccess::RECIPIENTS))
                    ->before(fn () => $this->authorizeCapability(ContributionAccess::RECIPIENTS))
                    ->label('Add Contributor')
                    ->mutateFormDataUsing(function (array $data): array {
                        $data['event_id'] = $this->getOwnerRecord()->event_id;

                        return $this->confirmSharedPhone($data);
                    })
                    ->successNotification(null)
                    ->after(function (ContributionRecipient $record): void {
                        if (! $record->campaign()->first()?->supportsCards()) {
                            Notification::make()->title('Contributor registered')->success()->send();
                            return;
                        }

                        $this->generateIndividualCard($record, registered: true);
                    }),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('download_sample')
                        ->visible(fn (): bool => $this->permitted(ContributionAccess::RECIPIENTS))
                        ->before(fn () => $this->authorizeCapability(ContributionAccess::RECIPIENTS))
                        ->label('Download Excel Sample')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->action(fn () => Excel::download(
                            new ContributionRecipientsSampleExport(),
                            'committee-contribution-members.xlsx'
                        )),
                    Tables\Actions\Action::make('import_excel')
                        ->visible(fn (): bool => $this->permitted(ContributionAccess::RECIPIENTS))
                        ->before(fn () => $this->authorizeCapability(ContributionAccess::RECIPIENTS))
                        ->label('Import Excel')
                        ->icon('heroicon-o-arrow-up-tray')
                        ->form([
                            Forms\Components\FileUpload::make('file')
                                ->label('Excel or CSV File')->required()->storeFiles(false)
                                ->acceptedFileTypes([
                                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                                    'application/vnd.ms-excel',
                                    'text/csv', 'application/csv', 'text/plain',
                                ])->maxSize(10240)
                                ->helperText('Required headings: name and phone. Format the phone column as text and include the country code for international WhatsApp numbers.'),
                            Forms\Components\Checkbox::make('allow_shared_phones')
                                ->label('Allow contributors to share a phone number')
                                ->helperText('Leave unchecked to skip numbers already in this campaign or repeated in this file.')
                                ->default(false),
                        ])
                        ->action(function (array $data): void {
                            $file = $data['file'] ?? null;
    
                            if (! $file instanceof TemporaryUploadedFile) {
                                Notification::make()->title('Please upload the file again.')->danger()->send();
                                return;
                            }
    
                            $import = new ContributionRecipientsImport($this->getOwnerRecord()->id, (bool) ($data['allow_shared_phones'] ?? false));
    
                            try {
                                Excel::import($import, $file->getRealPath());
                            } catch (ValidationException) {
                                $errorLines = array_slice($import->errors, 0, 10);
                                array_unshift($errorLines, "Imported: {$import->importedCount} committee member(s).");
    
                                if (count($import->errors) > 10) {
                                    $errorLines[] = 'Additional errors were omitted from this notification.';
                                }
    
                                Notification::make()
                                    ->title('Excel import completed with errors')
                                    ->body(implode("\n", $errorLines))
                                    ->warning()
                                    ->persistent()
                                    ->send();
    
                                return;
                            }
    
                            $notification = Notification::make()->title('Excel import completed')
                                ->body("Imported: {$import->importedCount} contributor(s). Skipped shared phone rows: {$import->skippedDuplicateCount}.");
                            ($import->skippedDuplicateCount > 0 ? $notification->warning() : $notification->success())
                                ->persistent()->send();
                        }),
                ])->label('Import')->icon('heroicon-o-arrow-up-tray')->color('gray')->button(),
                Tables\Actions\Action::make('generate_all')
                    ->before(fn () => $this->authorizeCapability(ContributionAccess::CARDS))
                    ->visible(fn (): bool => $this->permitted(ContributionAccess::CARDS) && $this->getOwnerRecord()->supportsCards())
                    ->label('Generate All Cards')->icon('heroicon-o-photo')->color('warning')
                    ->requiresConfirmation()
                    ->action(function (): void {
                        $count = 0;
                        $this->getOwnerRecord()->recipients()->eachById(function (ContributionRecipient $recipient) use (&$count): void {
                            GenerateContributionCardJob::dispatch($recipient->id);
                            $count++;
                        });
                        Notification::make()->title("{$count} contribution card(s) queued")->success()->send();
                    }),
                Tables\Actions\Action::make('download_all')
                    ->before(fn () => $this->authorizeCapability(ContributionAccess::CARDS))
                    ->label('Download All Cards')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('info')
                    ->visible(fn (): bool => $this->permitted(ContributionAccess::CARDS) && $this->getOwnerRecord()->supportsCards() && $this->getOwnerRecord()->recipients()
                        ->whereNotNull('generated_card_path')
                        ->exists())
                    ->action(function (): ?BinaryFileResponse {
                        return $this->downloadCardArchive(
                            $this->getOwnerRecord()->recipients()
                                ->whereNotNull('generated_card_path')
                                ->get(),
                        );
                    }),
                Tables\Actions\Action::make('send_all')
                    ->before(fn () => $this->authorizeCapability(ContributionAccess::CARDS))
                    ->visible(fn (): bool => $this->permitted(ContributionAccess::CARDS) && $this->getOwnerRecord()->supportsCards())
                    ->label('Send Generated Cards')->icon('heroicon-o-paper-airplane')->color('success')
                    ->requiresConfirmation()
                    ->form(fn (): array => $this->cardLanguageFields())
                    ->action(function (array $data): void {
                        $this->queueCards($this->getOwnerRecord()->recipients()
                            ->where('generation_status', ContributionRecipient::STATUS_GENERATED)->lazyById(), $data['language'] ?? 'sw');

                    }),
            ])
            ->actions([
                Tables\Actions\Action::make('record_payment')
                    ->label('Payment')->modalHeading('Record Payment')->tooltip('Record Payment')->icon('heroicon-o-banknotes')->button()->color('primary')
                    ->visible(fn (): bool => $this->permitted(ContributionAccess::PAYMENTS) && $this->getOwnerRecord()->acceptsPayments())
                    ->fillForm(fn (): array => ['payment_date' => today()->toDateString(), 'request_key' => (string) Str::uuid()])
                    ->form([
                        Forms\Components\Placeholder::make('balance')->label('Outstanding balance')
                            ->content(function (ContributionRecipient $record): string {
                                $current = $record->fresh();
                                return 'Pledged: TZS '.number_format($current->latestPledge?->amount ?? 0)
                                    .' · Verified paid: TZS '.number_format($current->verified_payment_total)
                                    .' · Balance: TZS '.number_format($current->outstanding_amount);
                            })
                            ->visible(fn (): bool => $this->permitted(ContributionAccess::FINANCE_VIEW)),
                        Forms\Components\TextInput::make('amount')->label('Amount received')->prefix('TZS')
                            ->integer()->required()->minValue(1)->maxValue(ContributionCampaign::MAX_PLEDGE_AMOUNT)->live(debounce: 350),
                        Forms\Components\Placeholder::make('balance_preview')->label('Projected balance after verification')
                            ->visible(fn (): bool => $this->permitted(ContributionAccess::FINANCE_VIEW))
                            ->content(function (ContributionRecipient $record, Forms\Get $get): string {
                                $amount = filter_var($get('amount'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => ContributionCampaign::MAX_PLEDGE_AMOUNT]]);
                                if ($amount === false) {
                                    return 'Enter a valid amount to preview the balance.';
                                }
                                $current = $record->fresh();
                                if (($current->latestPledge?->amount ?? 0) <= 0) {
                                    return 'No active pledge · no outstanding balance.';
                                }
                                $balance = $current->outstanding_amount;
                                return 'TZS '.number_format(max(0, $balance - $amount))
                                    .($amount > $balance ? ' · TZS '.number_format($amount - $balance).' above remaining pledge' : '')
                                    .' (only after verification)';
                            }),
                        Forms\Components\Select::make('method')->label('Payment method')
                            ->options(ContributionPayment::methods())->required()->native(false)->live(),
                        Forms\Components\DatePicker::make('payment_date')->label('Payment date')
                            ->default(today())->maxDate(today())->required(),
                        Forms\Components\TextInput::make('reference')->label('Transaction reference (optional)')
                            ->maxLength(100)->visible(fn (Forms\Get $get): bool => $get('method') !== 'cash'),
                        Forms\Components\Hidden::make('request_key'),
                    ])
                    ->modalSubmitActionLabel('Save Payment')
                    ->action(function (ContributionRecipient $record, array $data): void {
                        $payment = app(ContributionPaymentService::class)->record($record, auth()->user(), $data);
                        Notification::make()->title($payment->status === ContributionPayment::STATUS_PENDING
                            ? 'Payment recorded — pending verification' : 'Payment record saved')->success()->send();
                    }),
                Tables\Actions\Action::make('record_pledge')
                    ->label('Pledge')->modalHeading(fn (ContributionRecipient $record): string => $record->latestPledge ? 'Edit Pledge' : 'Record Pledge')->tooltip('Record or edit pledge')->icon('heroicon-o-hand-raised')->button()->color('gray')
                    ->visible(fn (): bool => $this->permitted(ContributionAccess::PLEDGES) && $this->getOwnerRecord()->acceptsPledges())
                    ->fillForm(fn (ContributionRecipient $record): array => [
                        'amount' => ($record->latestPledge?->amount ?? 0) > 0 ? $record->latestPledge->amount : null,
                        'revision' => $record->latestPledge?->id ?? 0,
                    ])
                    ->form([
                        Forms\Components\TextInput::make('amount')->label('Pledged amount')->prefix('TZS')
                            ->integer()->required()->minValue(1)->maxValue(ContributionCampaign::MAX_PLEDGE_AMOUNT),
                        Forms\Components\Textarea::make('reason')->label('Reason for adjustment')->maxLength(500)
                            ->visible(fn (ContributionRecipient $record): bool => $record->latestPledge !== null)
                            ->required(fn (ContributionRecipient $record): bool => $record->latestPledge !== null),
                        Forms\Components\Hidden::make('revision'),
                    ])
                    ->action(function (ContributionRecipient $record, array $data): void {
                        app(ContributionPledgeService::class)->recordAdmin($record, auth()->user(), $data['amount'], $data['revision'], $data['reason'] ?? null);
                        Notification::make()->title('Pledge recorded')->success()->send();
                    }),
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('send')
                        ->label('Send Card')
                        ->modalDescription(fn (): string => $this->getOwnerRecord()->supportsPledges() ? 'Send the personalized card with the pledge button using the assigned pledge-request template.' : 'Send the personalized contribution card via WhatsApp.')
                        ->before(fn () => $this->authorizeCapability(ContributionAccess::CARDS))
                        ->icon('heroicon-o-paper-airplane')->color('success')->requiresConfirmation()
                        ->visible(fn (ContributionRecipient $record): bool => $this->permitted(ContributionAccess::CARDS) && $this->getOwnerRecord()->supportsCards()
                            && $record->generation_status === ContributionRecipient::STATUS_GENERATED
                            && ! ContributionCardSendService::previouslySubmitted($record) && $record->whatsapp_status !== 'failed')
                        ->fillForm(fn (): array => ['request_key' => (string) Str::uuid(), 'language' => 'sw'])
                        ->form(fn (): array => [...$this->cardLanguageFields(), Forms\Components\Hidden::make('request_key')])
                        ->action(fn (ContributionRecipient $record, array $data) => $this->sendCard($record, $data, false)),
                    Tables\Actions\Action::make('resend_card')
                        ->label('Resend Card')->icon('heroicon-o-arrow-path')->requiresConfirmation()
                        ->before(fn () => $this->authorizeCapability(ContributionAccess::CARDS))
                        ->visible(fn (ContributionRecipient $record): bool => $this->permitted(ContributionAccess::CARDS) && $this->getOwnerRecord()->supportsCards()
                            && $record->generation_status === ContributionRecipient::STATUS_GENERATED
                            && (ContributionCardSendService::previouslySubmitted($record) || $record->whatsapp_status === 'failed'))
                        ->modalDescription(fn (): string => $this->getOwnerRecord()->supportsPledges() ? 'This will send another personalized card with a pledge button. Confirm the recipient and check Message History.' : 'This may send another card. Check Message History and confirm the recipient before resending.')
                        ->fillForm(fn (): array => ['request_key' => (string) Str::uuid(), 'language' => 'sw'])
                        ->form(fn (): array => [...$this->cardLanguageFields(), Forms\Components\Hidden::make('request_key')])
                        ->action(fn (ContributionRecipient $record, array $data) => $this->sendCard($record, $data, true)),
                    Tables\Actions\Action::make('send_contribution_sms')
                        ->label('Send SMS')->icon('heroicon-o-chat-bubble-left-right')
                        ->visible(fn (): bool => $this->permitted(ContributionAccess::COMMUNICATION) && $this->getOwnerRecord()->status === ContributionCampaign::STATUS_ACTIVE)
                        ->fillForm(fn (): array => ['language' => 'sw', 'request_key' => (string) Str::uuid()])
                        ->form(fn (): array => $this->smsFormFields(false))
                        ->modalDescription('Send to this contributor using their saved phone number. Only verified payments are included.')
                        ->modalSubmitActionLabel('Send SMS')
                        ->action(function (ContributionRecipient $record, array $data): void {
                            $this->authorizeCapability(ContributionAccess::COMMUNICATION);
                            $this->sendIndividualMessage($record, $data, 'SMS');
                        }),
                    Tables\Actions\Action::make('send_contribution_whatsapp')
                        ->label('Send WhatsApp')->icon('heroicon-o-chat-bubble-left-right')
                        ->visible(fn (): bool => $this->permitted(ContributionAccess::COMMUNICATION) && $this->getOwnerRecord()->acceptsPledges())
                        ->fillForm(fn (): array => ['language' => 'sw', 'request_key' => (string) Str::uuid()])
                        ->form([
                            Forms\Components\Select::make('kind')->label('Message type')
                                ->options(fn (ContributionRecipient $record): array => app(\App\Services\ContributionSmsService::class)->eligibleKinds($this->getOwnerRecord(), $record))
                                ->helperText('Only message types applicable to this contributor are shown.')->required(),
                            Forms\Components\Select::make('language')->options(['sw' => 'Kiswahili', 'en' => 'English'])->required(),
                            Forms\Components\Hidden::make('request_key'),
                        ])
                        ->modalDescription('Send an approved WhatsApp template to this contributor. Only verified payments are included.')
                        ->modalSubmitActionLabel('Send WhatsApp')
                        ->action(function (ContributionRecipient $record, array $data): void {
                            $this->authorizeCapability(ContributionAccess::COMMUNICATION);
                            $this->sendIndividualMessage($record, $data, 'WhatsApp');
                        }),
                    ])->dropdown(false),
                    Tables\Actions\ActionGroup::make([
                        Tables\Actions\Action::make('generate')
                            ->before(fn () => $this->authorizeCapability(ContributionAccess::CARDS))
                            ->visible(fn (): bool => $this->permitted(ContributionAccess::CARDS) && $this->getOwnerRecord()->supportsCards())
                            ->label(fn (ContributionRecipient $record): string => $record->generation_status === ContributionRecipient::STATUS_GENERATED ? 'Regenerate' : ($record->generation_status === ContributionRecipient::STATUS_FAILED ? 'Retry Generation' : 'Generate'))
                            ->icon('heroicon-o-photo')->color('warning')
                            ->action(fn (ContributionRecipient $record) => $this->generateIndividualCard($record)),
                        Tables\Actions\Action::make('preview')
                            ->icon('heroicon-o-eye')->url(fn (ContributionRecipient $record): ?string => $record->generated_card_url)
                            ->openUrlInNewTab()->visible(fn (ContributionRecipient $record): bool => $this->permitted(ContributionAccess::CARDS) && $this->getOwnerRecord()->supportsCards() && $record->generation_status === ContributionRecipient::STATUS_GENERATED && filled($record->generated_card_path)),
                        Tables\Actions\Action::make('download')
                            ->before(fn () => $this->authorizeCapability(ContributionAccess::CARDS))
                            ->label('Download')
                            ->icon('heroicon-o-arrow-down-tray')
                            ->color('info')
                            ->visible(fn (ContributionRecipient $record): bool => $this->permitted(ContributionAccess::CARDS) && $this->getOwnerRecord()->supportsCards() && $record->generation_status === ContributionRecipient::STATUS_GENERATED && filled($record->generated_card_path))
                            ->action(function (ContributionRecipient $record) {
                                if (! Storage::disk('public')->exists($record->generated_card_path)) {
                                    Notification::make()
                                        ->title('Generated card file not found')
                                        ->body('Generate this card again, then retry the download.')
                                        ->danger()
                                        ->send();

                                    return null;
                                }

                                return Storage::disk('public')->download(
                                    $record->generated_card_path,
                                    app(ContributionCardDownloadService::class)->cardFileName($record),
                                );
                            }),
                    ])->dropdown(false),
                    Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('cancel_pledge')
                        ->label('Cancel Pledge')->icon('heroicon-o-x-circle')->color('danger')
                        ->visible(fn (ContributionRecipient $record): bool => $this->permitted(ContributionAccess::PLEDGES)
                            && $this->getOwnerRecord()->acceptsPledges() && ($record->latestPledge?->amount ?? 0) > 0)
                        ->fillForm(fn (ContributionRecipient $record): array => ['revision' => $record->latestPledge?->id])
                        ->form([Forms\Components\Hidden::make('revision')])
                        ->requiresConfirmation()
                        ->modalDescription('Withdraw the current pledge? Historical pledges and verified payments will remain unchanged.')
                        ->action(function (ContributionRecipient $record, array $data): void {
                            app(ContributionPledgeService::class)->cancelAdmin($record, auth()->user(), $data['revision']);
                            Notification::make()->title('Pledge cancelled')->success()->send();
                        }),
                    Tables\Actions\Action::make('copy_pledge_link')
                        ->label('Copy Pledge Link')->icon('heroicon-o-link')
                        ->visible(fn (ContributionRecipient $record): bool => $this->permitted(ContributionAccess::LINKS) && $this->getOwnerRecord()->supportsPledges() && filled($record->pledge_token_hash))
                        ->modalHeading('Private pledge link')->modalSubmitAction(false)->modalCancelActionLabel('Close')
                        ->modalContent(function (ContributionRecipient $record) {
                            $link = app(ContributionPledgeService::class)->copyLink($record, auth()->user());
                            return view('filament.contributions.copy-pledge-link', ['link' => $link]);
                        }),
                    Tables\Actions\Action::make('generate_pledge_link')
                    ->label(fn (ContributionRecipient $record): string => filled($record->pledge_token_hash) ? 'Regenerate Link' : 'Generate Pledge Link')->icon('heroicon-o-link')
                    ->visible(fn (): bool => $this->permitted(ContributionAccess::LINKS) && $this->getOwnerRecord()->supportsPledges())
                    ->requiresConfirmation()
                    ->modalDescription(fn (ContributionRecipient $record): string => filled($record->pledge_token_hash) ? 'Regenerating disables the previous link. Continue?' : 'Create a private pledge link for this contributor.')
                    ->action(function (ContributionRecipient $record): void {
                        app(ContributionPledgeService::class)->issueLink($record, auth()->user());
                        Notification::make()->title('Private pledge link created')->body('Use More → Copy Pledge Link to copy it.')->success()->send();
                    }),
                Tables\Actions\Action::make('revoke_pledge_link')
                    ->label('Revoke Pledge Link')->icon('heroicon-o-lock-closed')
                    ->visible(fn (ContributionRecipient $record): bool => $this->permitted(ContributionAccess::LINKS) && filled($record->pledge_token_hash))
                    ->requiresConfirmation()->modalDescription('The existing link will stop working and queued pledge requests will be cancelled. Messages already submitted cannot be recalled.')
                    ->action(function (ContributionRecipient $record): void {
                        app(ContributionPledgeService::class)->revokeLink($record, auth()->user());
                        Notification::make()->title('Pledge link revoked')->success()->send();
                    }),
                    ])->dropdown(false),
                    Tables\Actions\ActionGroup::make([
                Tables\Actions\Action::make('pledge_history')
                    ->label('Pledge History')->icon('heroicon-o-clock')
                    ->visible(fn (ContributionRecipient $record): bool => ($this->permitted(ContributionAccess::PLEDGES) || $this->permitted(ContributionAccess::FINANCE_VIEW)) && $record->latestPledge !== null)
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->modalContent(function (ContributionRecipient $record) {
                        $campaign = $record->campaign()->firstOrFail();
                        abort_unless(ContributionAccess::allows($campaign, auth()->user(), ContributionAccess::PLEDGES)
                            || ContributionAccess::allows($campaign, auth()->user(), ContributionAccess::FINANCE_VIEW), 403);
                        return view('filament.contributions.pledge-history', ['entries' => $record->pledges()->latest('id')->limit(50)->get()]);
                    }),
                Tables\Actions\Action::make('payment_history')
                    ->label('Payment History')->icon('heroicon-o-clock')
                    ->visible(fn (ContributionRecipient $record): bool => $this->permitted(ContributionAccess::FINANCE_VIEW) && (bool) $record->payments_exists)
                    ->url(fn (ContributionRecipient $record): string => ContributionPaymentResource::getUrl('index', [
                        'tableFilters' => ['contribution_campaign_id' => ['value' => $this->getOwnerRecord()->id], 'contributor' => ['value' => $record->id]],
                    ])),
                    Tables\Actions\Action::make('message_history')
                        ->label('Message History')->icon('heroicon-o-chat-bubble-left-right')
                        ->visible(fn (): bool => $this->permitted(ContributionAccess::COMMUNICATION))
                        ->url(fn (ContributionRecipient $record): string => \App\Filament\Resources\ContributionMessageSendResource::getUrl('index', [
                            'tableFilters' => ['contribution_campaign_id' => ['value' => $this->getOwnerRecord()->id], 'contributor' => ['value' => $record->id]],
                        ])),
                    ])->dropdown(false),
                    Tables\Actions\ActionGroup::make([
                    Tables\Actions\EditAction::make()->visible(fn (): bool => $this->permitted(ContributionAccess::RECIPIENTS))
                        ->before(fn () => $this->authorizeCapability(ContributionAccess::RECIPIENTS))
                        ->mutateFormDataUsing(fn (array $data, ContributionRecipient $record): array => $this->confirmSharedPhone($data, $record)),
                    Tables\Actions\DeleteAction::make()->color('danger')
                        ->visible(fn (ContributionRecipient $record): bool => $this->permitted(ContributionAccess::RECIPIENTS) && $this->canDeleteContributor($record))
                        ->before(function (ContributionRecipient $record, Tables\Actions\DeleteAction $action): void {
                            $this->authorizeCapability(ContributionAccess::RECIPIENTS);
                            if (! $this->canDeleteContributor($record->fresh())) {
                                Notification::make()->title('Contributors with financial or messaging history cannot be deleted.')->danger()->send();
                                $action->halt();
                            }
                        }),
                    ])->dropdown(false),
                ])->label('More actions')->tooltip('More actions')->icon('heroicon-o-ellipsis-vertical')->color('gray'),
            ])
            ->bulkActions([
                Tables\Actions\BulkAction::make('outstanding_reminders')
                    ->label('Send Outstanding Reminders')->icon('heroicon-o-bell')
                    ->visible(fn (): bool => $this->permitted(ContributionAccess::COMMUNICATION) && $this->getOwnerRecord()->acceptsPledges())
                    ->fillForm(fn (): array => ['language' => 'sw', 'channel' => 'sms', 'request_key' => (string) Str::uuid()])
                    ->form(fn (Collection $records): array => $this->outstandingReminderFields($records))
                    ->modalDescription(function (Collection $records): string {
                        $eligible = $this->outstandingReminderRecipients($records);
                        $selected = $records->count();
                        if ($selected > 200) {
                            return "Selected: {$selected}. Select at most 200 contributors.";
                        }

                        return "Selected: {$selected} · With outstanding balance: ".$eligible->count().". Eligibility and delivery settings are checked again before sending.";
                    })
                    ->modalSubmitActionLabel('Queue Reminders')
                    ->action(function (Collection $records, array $data): void {
                        $this->authorizeCapability(ContributionAccess::COMMUNICATION);
                        abort_unless(in_array($data['channel'], ['sms', 'whatsapp'], true), 422);
                        if ($records->count() > 200) {
                            throw ValidationException::withMessages(['channel' => 'Select at most 200 contributors.']);
                        }
                        $this->confirmSharedReminderPhones($records, $data);
                        $service = $data['channel'] === 'sms' ? app(\App\Services\ContributionSmsService::class) : app(\App\Services\ContributionWhatsAppService::class);
                        $accepted = 0;
                        foreach ($records as $record) {
                            abort_unless($record->contribution_campaign_id === $this->getOwnerRecord()->id, 403);
                            try {
                                $service->enqueue($record, auth()->user(), [
                                    'kind' => 'outstanding_reminder', 'language' => $data['language'], 'request_key' => $data['request_key'],
                                ]);
                                $accepted++;
                            } catch (ValidationException) {
                                // Eligibility, test-mode and duplicate protections stay in the send service.
                            }
                        }
                        Notification::make()->title("Reminder requests accepted: {$accepted}; skipped: ".($records->count() - $accepted))
                            ->body('Check Message History for delivery status.')->color($accepted ? 'success' : 'warning')->send();
                    })->deselectRecordsAfterCompletion(),
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('sms_selected')
                        ->label('Send Selected SMS')->icon('heroicon-o-chat-bubble-left-right')
                        ->visible(fn (): bool => $this->permitted(ContributionAccess::COMMUNICATION) && $this->getOwnerRecord()->status === ContributionCampaign::STATUS_ACTIVE)
                        ->fillForm(fn (): array => ['language' => 'sw', 'request_key' => (string) Str::uuid()])
                        ->form(fn (Collection $records): array => [...$this->smsFormFields(true), ...$this->sharedReminderPhoneFields($this->outstandingReminderRecipients($records), true)])
                        ->modalDescription('Queue eligible selected contributors only. Maximum 200 per operation.')
                        ->action(function (Collection $records, array $data): void {
                            $this->authorizeCapability(ContributionAccess::COMMUNICATION);
                            if ($records->count() > 200) {
                                throw ValidationException::withMessages(['kind' => 'Select at most 200 contributors.']);
                            }
                            if (($data['kind'] ?? null) === 'outstanding_reminder') {
                                $this->confirmSharedReminderPhones($records, $data);
                            }
                            $accepted = 0;
                            $skipped = 0;
                            foreach ($records as $record) {
                                abort_unless($record->contribution_campaign_id === $this->getOwnerRecord()->id, 403);
                                try {
                                    app(\App\Services\ContributionSmsService::class)->enqueue($record, auth()->user(), $data);
                                    $accepted++;
                                } catch (ValidationException) {
                                    $skipped++;
                                }
                            }
                            Notification::make()->title("SMS requests accepted: {$accepted}; skipped: {$skipped}")
                                ->body($skipped ? 'Check campaign status, test phone, existing requests and balances before trying skipped contributors.' : 'Check SMS History for delivery status.')
                                ->color($skipped ? 'warning' : 'success')->send();
                        })->deselectRecordsAfterCompletion(),
                    Tables\Actions\BulkAction::make('whatsapp_selected')
                        ->label('Send Selected WhatsApp')->icon('heroicon-o-chat-bubble-left-right')
                        ->visible(fn (): bool => $this->permitted(ContributionAccess::COMMUNICATION) && $this->getOwnerRecord()->acceptsPledges())
                        ->fillForm(fn (): array => ['language' => 'sw', 'request_key' => (string) Str::uuid()])
                        ->form(fn (Collection $records): array => [
                            Forms\Components\Select::make('kind')->options(\App\Models\ContributionMessageSend::kinds())->required()->live(),
                            Forms\Components\Select::make('language')->options(['sw' => 'Kiswahili', 'en' => 'English'])->required(),
                            Forms\Components\Hidden::make('request_key'),
                            ...$this->sharedReminderPhoneFields($this->outstandingReminderRecipients($records), true),
                        ])
                        ->modalDescription('Queue eligible selected contributors only. Maximum 200 per operation.')
                        ->action(function (Collection $records, array $data): void {
                            $this->authorizeCapability(ContributionAccess::COMMUNICATION);
                            if ($records->count() > 200) {
                                throw ValidationException::withMessages(['kind' => 'Select at most 200 contributors.']);
                            }
                            if (($data['kind'] ?? null) === 'outstanding_reminder') {
                                $this->confirmSharedReminderPhones($records, $data);
                            }
                            $accepted = 0;
                            $skipped = 0;
                            foreach ($records as $record) {
                                abort_unless($record->contribution_campaign_id === $this->getOwnerRecord()->id, 403);
                                try {
                                    app(\App\Services\ContributionWhatsAppService::class)->enqueue($record, auth()->user(), $data);
                                    $accepted++;
                                } catch (ValidationException) {
                                    $skipped++;
                                }
                            }
                            Notification::make()->title("WhatsApp requests accepted: {$accepted}; skipped: {$skipped}")
                                ->body($skipped ? 'Check campaign status, test phone, existing requests and balances before trying skipped contributors.' : 'Check Message History for delivery status.')
                                ->color($skipped ? 'warning' : 'success')->send();
                        })->deselectRecordsAfterCompletion(),
                    Tables\Actions\BulkAction::make('generate_selected')
                    ->before(fn () => $this->authorizeCapability(ContributionAccess::CARDS))
                    ->visible(fn (): bool => $this->permitted(ContributionAccess::CARDS) && $this->getOwnerRecord()->supportsCards())
                        ->label('Generate Selected')->icon('heroicon-o-photo')
                        ->action(function (Collection $records): void {
                            $records->each(fn (ContributionRecipient $record) => GenerateContributionCardJob::dispatch($record->id));
                        })->deselectRecordsAfterCompletion(),
                    Tables\Actions\BulkAction::make('send_selected')
                    ->before(fn () => $this->authorizeCapability(ContributionAccess::CARDS))
                    ->visible(fn (): bool => $this->permitted(ContributionAccess::CARDS) && $this->getOwnerRecord()->supportsCards())
                        ->label('Send Selected via WhatsApp')->icon('heroicon-o-paper-airplane')->color('success')->requiresConfirmation()
                        ->form(fn (): array => $this->cardLanguageFields())
                        ->action(function (Collection $records, array $data): void {
                            $this->queueCards($records, $data['language'] ?? 'sw');
                        })->deselectRecordsAfterCompletion(),
                    Tables\Actions\BulkAction::make('download_selected')
                    ->before(fn () => $this->authorizeCapability(ContributionAccess::CARDS))
                    ->visible(fn (): bool => $this->permitted(ContributionAccess::CARDS) && $this->getOwnerRecord()->supportsCards())
                        ->label('Download Selected Cards')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->color('info')
                        ->action(fn (Collection $records): ?BinaryFileResponse => $this->downloadCardArchive($records))
                        ->deselectRecordsAfterCompletion(),
                    Tables\Actions\DeleteBulkAction::make()->visible(fn (): bool => $this->permitted(ContributionAccess::RECIPIENTS))
                        ->before(function (Collection $records, Tables\Actions\DeleteBulkAction $action): void {
                        $this->authorizeCapability(ContributionAccess::RECIPIENTS);
                        if ($records->contains(fn (ContributionRecipient $record): bool => ! $this->canDeleteContributor($record->fresh()))) {
                            Notification::make()->title('Contributors with financial or messaging history cannot be deleted.')->danger()->send();
                            $action->halt();
                        }
                    }),
                ]),
            ]);
    }

    private function canDeleteContributor(?ContributionRecipient $record): bool
    {
        if (! $record) {
            return false;
        }
        return $record->latestPledge === null
            && ! ($record->payments_exists ?? $record->payments()->exists())
            && ! ($record->public_payment_claims_exists ?? $record->publicPaymentClaims()->exists())
            && ! ($record->message_sends_exists ?? $record->messageSends()->exists())
            && ! ContributionCardSendService::previouslySubmitted($record)
            && $record->whatsapp_status !== 'failed';
    }

    private function outstandingReminderRecipients(Collection $records): Collection
    {
        $this->authorizeCapability(ContributionAccess::COMMUNICATION);
        if ($records->count() > 200 || ! $this->getOwnerRecord()->fresh()?->acceptsPledges()) {
            return collect();
        }

        return $this->getOwnerRecord()->recipients()->whereKey($records->pluck('id')->all())
            ->with('latestPledge')->withSum('verifiedPayments', 'amount')->orderBy('id')->get()
            ->filter(fn (ContributionRecipient $record): bool => $record->outstanding_amount > 0)->values();
    }

    private function sharedReminderPhones(Collection $eligible): Collection
    {
        return $eligible->map(fn (ContributionRecipient $record): ?string => WhatsAppPhone::normalize($record->phone))
            ->filter()->countBy()->filter(fn (int $count): bool => $count > 1);
    }

    private function sharedReminderPhoneFields(Collection $eligible, bool $conditional = false): array
    {
        $shared = $this->sharedReminderPhones($eligible);
        $visible = fn (Forms\Get $get): bool => $shared->isNotEmpty()
            && (! $conditional || $get('kind') === 'outstanding_reminder');

        return [
            Forms\Components\Placeholder::make('shared_phone_warning')->label('Shared phone numbers')
                ->content($shared->sum().' eligible contributors share '.$shared->count().' phone number(s). Each contributor has a separate pledge and may receive a separate reminder on the same phone.')
                ->visible($visible),
            Forms\Components\Checkbox::make('confirm_shared_phones')->label('I understand that shared phones may receive multiple reminders')
                ->default(false)->visible($visible)
                ->rules(fn (Forms\Get $get): array => $visible($get) ? ['accepted'] : []),
        ];
    }

    private function confirmSharedReminderPhones(Collection $records, array $data): void
    {
        if ($this->sharedReminderPhones($this->outstandingReminderRecipients($records))->isNotEmpty()
            && ! ($data['confirm_shared_phones'] ?? false)) {
            throw ValidationException::withMessages(['confirm_shared_phones' => 'Confirm shared phone numbers before queueing reminders.']);
        }
    }

    private function outstandingReminderFields(Collection $records): array
    {
        $eligible = $this->outstandingReminderRecipients($records);
        return [
            Forms\Components\Select::make('channel')->options(['sms' => 'SMS', 'whatsapp' => 'WhatsApp'])->required()->live(),
            Forms\Components\Select::make('language')->options(['sw' => 'Kiswahili', 'en' => 'English'])->required()->live(),
            ...$this->sharedReminderPhoneFields($eligible),
            Forms\Components\Select::make('preview_recipient')->label('Preview contributor')
                ->options($eligible->mapWithKeys(fn (ContributionRecipient $record): array => [$record->id => $record->name.' — #'.$record->id])->all())
                ->placeholder('First eligible contributor')->searchable()->live()->dehydrated(false)
                ->visible(fn (): bool => $this->permitted(ContributionAccess::FINANCE_VIEW) && $eligible->isNotEmpty()),
            Forms\Components\Placeholder::make('message_preview')->label('Message preview')
                ->content(function (Forms\Get $get) use ($eligible): string {
                    $template = \App\Services\ContributionSmsService::defaultTemplate('outstanding_reminder', $get('language'));
                    if (! $this->permitted(ContributionAccess::FINANCE_VIEW)) {
                        return $get('channel') === 'whatsapp'
                            ? 'Approved WhatsApp template uses contributor, campaign and balance variables. Personalized amounts are restricted to finance viewers.'
                            : $template;
                    }
                    $recipient = $eligible->firstWhere('id', $get('preview_recipient')) ?? $eligible->first();
                    if (! $recipient) {
                        return 'No eligible contributor selected.';
                    }
                    $campaign = $this->getOwnerRecord()->fresh();
                    if ($get('channel') === 'whatsapp') {
                        return app(\App\Services\ContributionWhatsAppService::class)->outstandingReminderPreview($campaign, $recipient, $get('language') ?: 'sw');
                    }
                    return app(\App\Services\ContributionSmsService::class)->renderTemplate($template, $campaign, $recipient)
                        .' (Current values; rechecked before sending.)';
                }),
            Forms\Components\Hidden::make('request_key'),
        ];
    }

    private function smsFormFields(bool $bulk): array
    {
        $fields = [
            Forms\Components\Select::make('kind')->label('Message type')
                ->options($bulk
                    ? \App\Services\ContributionSmsService::campaignKinds($this->getOwnerRecord())
                    : fn (ContributionRecipient $record): array => app(\App\Services\ContributionSmsService::class)->eligibleKinds($this->getOwnerRecord(), $record, true))
                ->required()->live()
                ->afterStateUpdated(fn (?string $state, Forms\Get $get, Forms\Set $set) => $set('sms_body_template',
                    \App\Services\ContributionSmsService::defaultTemplate($state, $get('language')))),
            Forms\Components\Select::make('language')->options(['sw' => 'Kiswahili', 'en' => 'English'])
                ->required()->default('sw')->live()
                ->afterStateUpdated(function (?string $state, Forms\Get $get, Forms\Set $set): void {
                    if ($get('kind') !== 'custom') {
                        $set('sms_body_template', \App\Services\ContributionSmsService::defaultTemplate($get('kind'), $state));
                    }
                }),
            Forms\Components\Textarea::make('sms_body_template')->label('SMS message')->rows(5)->maxLength(600)
                ->required(fn (Forms\Get $get): bool => $get('kind') === 'custom')
                ->live(onBlur: true)
                ->helperText(function (Forms\Get $get): string {
                    $tags = '#NAME#, #CAMPAIGN_NAME#';
                    if ($this->getOwnerRecord()->supportsPledges()) {
                        $tags .= ', #PLEDGED_AMOUNT#, #PAID_AMOUNT#, #OUTSTANDING_AMOUNT#';
                        if (in_array($get('kind'), ['pledge_request', 'custom'], true)) {
                            $tags .= ', #PLEDGE_LINK#';
                        }
                    }
                    return 'Edit the message using these placeholders: '.$tags.'. Changing the message type or standard-message language resets the text. Leave blank to use the standard message.';
                }),
        ];
        if (! $bulk) {
            $fields[] = Forms\Components\Placeholder::make('sms_preview')->label('Message preview')
                ->content(function (ContributionRecipient $record, Forms\Get $get): string {
                    $template = trim((string) $get('sms_body_template')) ?: \App\Services\ContributionSmsService::defaultTemplate($get('kind'), $get('language'));
                    return $template === '' ? 'Choose a message type or type your own message.'
                        : app(\App\Services\ContributionSmsService::class)->renderTemplate($template, $this->getOwnerRecord(), $record);
                });
        }
        $fields[] = Forms\Components\Hidden::make('request_key');
        return $fields;
    }

    private function cardLanguageFields(): array
    {
        return $this->getOwnerRecord()->supportsPledges() ? [
            Forms\Components\Select::make('language')->label('Pledge request language')
                ->options(['sw' => 'Kiswahili', 'en' => 'English'])->default('sw')->required()
                ->helperText('Uses the campaign’s assigned pledge-request template with the personalized card and button.'),
        ] : [];
    }

    private function queueCards(iterable $records, string $language = 'sw'): void
    {
        $queued = 0;
        $skipped = 0;
        foreach ($records as $record) {
            try {
                app(ContributionCardSendService::class)->request($record, auth()->user(), (string) Str::uuid(), queue: true, language: $language);
                $queued++;
            } catch (ValidationException) {
                $skipped++;
            }
        }
        Notification::make()->title("$queued card request(s) queued; $skipped skipped")
            ->body('Already submitted, unavailable or pending cards are not queued again. Check Message History.')
            ->color($skipped ? 'warning' : 'success')->persistent()->send();
    }

    private function sendCard(ContributionRecipient $record, array $data, bool $resend): void
    {
        try {
            $send = app(ContributionCardSendService::class)->request(
                $record, auth()->user(), $data['request_key'] ?? '', $resend, language: $data['language'] ?? 'sw'
            );
            Notification::make()->title('WhatsApp Card — '.str($send->status)->headline())
                ->body($send->status === 'submitted' ? 'Provider accepted the card. Delivery is not yet confirmed.'
                    : ($send->status === 'logged' ? 'Test mode: no real card or pledge link was sent.' : ($send->error ?: 'Check Message History before retrying.')))
                ->color($send->status === 'submitted' ? 'success' : 'warning')->persistent()->send();
        } catch (ValidationException $exception) {
            Notification::make()->title('Card not sent')->body($exception->validator->errors()->first())->danger()->persistent()->send();
        }
    }

    private function sendIndividualMessage(ContributionRecipient $record, array $data, string $channel): void
    {
        try {
            $service = $channel === 'SMS'
                ? app(\App\Services\ContributionSmsService::class)
                : app(\App\Services\ContributionWhatsAppService::class);
            $send = $service->sendImmediately($record, auth()->user(), $data);
            $body = match ($send->status) {
                'submitted', 'sent', 'delivered', 'read' => 'Provider accepted the message. Delivery status is tracked separately.',
                'logged' => 'Test mode: message logged only. No real message was sent.',
                'processing', 'queued' => 'A message request is already processing. Check Message History.',
                default => $send->error ?: 'Message was not submitted. Check Message History.',
            };
            Notification::make()->title($channel.' — '.str($send->status)->replace('_', ' ')->headline())
                ->body($body)->color(in_array($send->status, ['submitted', 'sent', 'delivered', 'read'], true) ? 'success' : 'warning')
                ->persistent()->send();
        } catch (ValidationException $exception) {
            Notification::make()->title($channel.' not sent')
                ->body($exception->validator->errors()->first())->danger()->persistent()->send();
        }
    }

    private function generateIndividualCard(ContributionRecipient $record, bool $registered = false): void
    {
        $previousPath = $record->generated_card_path;

        try {
            // Individual cards are generated now; bulk generation stays on the worker queue.
            // Reuse the job so overlapping generation and failure handling remain consistent.
            GenerateContributionCardJob::dispatchSync($record->id);
            $record->refresh();

            if ($record->generation_status === ContributionRecipient::STATUS_GENERATED
                && filled($record->generated_card_path)
                && $record->generated_card_path !== $previousPath
                && Storage::disk('public')->exists($record->generated_card_path)) {
                Notification::make()
                    ->title($registered ? 'Contributor registered and card generated' : 'Card generated')
                    ->success()->send();
                return;
            }

            Notification::make()
                ->title($registered ? 'Contributor registered; card not yet generated' : 'Card not yet generated')
                ->body('Generation may already be in progress. Refresh the contributor list or use Generate again.')
                ->warning()->persistent()->send();
        } catch (Throwable $exception) {
            report($exception);
            Notification::make()
                ->title($registered ? 'Contributor registered; card generation failed' : 'Card generation failed')
                ->body('Check the Last Error column and use Generate to retry after resolving the problem.')
                ->danger()->persistent()->send();
        }
    }

    private function messageStatusFilter(string $channel, string $relation, string $label): Tables\Filters\SelectFilter
    {
        return Tables\Filters\SelectFilter::make('latest_'.$channel.'_status')
            ->label($label)
            ->options(['not_sent' => 'Not sent', 'queued' => 'Queued', 'processing' => 'Processing',
                'submitted' => 'Submitted', 'sent' => 'Sent', 'pending' => 'Pending', 'delivered' => 'Delivered',
                'read' => 'Read', 'logged' => 'Logged', 'skipped' => 'Skipped', 'failed' => 'Failed', 'review_required' => 'Review required'])
            ->visible(fn (): bool => $this->permitted(ContributionAccess::COMMUNICATION))
            ->query(function (\Illuminate\Database\Eloquent\Builder $query, array $data) use ($relation) {
                $status = $data['value'] ?? null;
                if (! $this->permitted(ContributionAccess::COMMUNICATION) || blank($status)) {
                    return $query;
                }

                return $status === 'not_sent' ? $query->whereDoesntHave($relation)
                    : $query->whereHas($relation, fn ($send) => $send->where('status', $status));
            });
    }

    private function statusColor(string $status): string
    {
        return match ($status) {
            ContributionRecipient::STATUS_GENERATED,
            ContributionRecipient::STATUS_SENT,
            'submitted',
            'delivered',
            'read',
            'replied' => 'success',
            ContributionRecipient::STATUS_PROCESSING, 'queued', 'pending' => 'warning',
            ContributionRecipient::STATUS_FAILED, 'review_required' => 'danger',
            'logged' => 'info',
            default => 'gray',
        };
    }

    private function downloadCardArchive(Collection $recipients): ?BinaryFileResponse
    {
        try {
            $archive = app(ContributionCardDownloadService::class)->createArchive(
                $recipients,
                $this->getOwnerRecord()->name,
            );
        } catch (Throwable $exception) {
            report($exception);

            Notification::make()
                ->title('Cards could not be downloaded')
                ->body($exception->getMessage())
                ->danger()
                ->send();

            return null;
        }

        if ($archive['skipped'] > 0) {
            Notification::make()
                ->title("{$archive['added']} card(s) included")
                ->body("{$archive['skipped']} card file(s) were missing and skipped.")
                ->warning()
                ->send();
        }

        return response()
            ->download($archive['path'], $archive['name'], ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend(true);
    }
}
