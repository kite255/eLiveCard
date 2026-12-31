<?php

namespace App\Filament\Resources;

use App\Filament\Resources\EventCardOrderResource\Pages;
use App\Models\Event;
use App\Models\EventCardOrder;
use App\Services\EventCardBilling;
use App\Support\CardOrderFields;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class EventCardOrderResource extends Resource
{
    protected static ?string $model = EventCardOrder::class;
    protected static ?string $navigationGroup = 'Revenue Management';
    protected static ?string $navigationLabel = 'Card Orders & Billing';
    protected static ?string $navigationIcon = 'heroicon-o-banknotes';
    protected static ?string $modelLabel = 'Card Order';

    public static function canViewAny(): bool { return EventCardBilling::canManage(auth()->user()); }
    public static function canCreate(): bool { return static::canViewAny(); }
    public static function canEdit(Model $record): bool { return static::canViewAny(); }
    public static function canView(Model $record): bool { return static::canViewAny(); }
    public static function canDelete(Model $record): bool { return false; }
    public static function canDeleteAny(): bool { return false; }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with('event')->withSum('payments', 'amount');

        return static::canViewAny() ? $query : $query->whereRaw('1 = 0');
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\Section::make('Card Order & Billing')->schema([
                Forms\Components\Select::make('event_id')->label('Event')->required()->searchable()
                    ->options(fn (): array => static::canViewAny() ? Event::query()->orderBy('title')->pluck('title', 'id')->all() : [])
                    ->disabled(fn (string $operation): bool => $operation === 'edit')
                    ->dehydrated(fn (string $operation): bool => $operation === 'create'),
                ...CardOrderFields::schema(),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('created_at', 'desc')->columns([
            Tables\Columns\TextColumn::make('event.title')->label('Event')->searchable(),
            Tables\Columns\TextColumn::make('quantity')->label('Cards ordered')->numeric()->sortable(),
            Tables\Columns\TextColumn::make('agreed_amount')->label('Order amount (TZS)')->numeric()->sortable(),
            Tables\Columns\TextColumn::make('received')->label('Received (TZS)')->state(fn (EventCardOrder $record): int => $record->received())->numeric(),
            Tables\Columns\TextColumn::make('balance')->label('Balance (TZS)')->state(fn (EventCardOrder $record): int => $record->balance())->numeric(),
            Tables\Columns\TextColumn::make('payment_status')->label('Payment status')->state(fn (EventCardOrder $record): string => $record->paymentStatus())->badge()
                ->color(fn (string $state): string => match ($state) { 'Fully paid', 'No payment required' => 'success', 'Partially paid', 'Overpaid' => 'warning', default => 'danger' }),
        ])->actions([
            Tables\Actions\EditAction::make(),
            Tables\Actions\Action::make('recordPayment')->label('Record payment')->icon('heroicon-o-banknotes')
                ->visible(fn (): bool => static::canViewAny())
                ->form([
                    Forms\Components\TextInput::make('amount')->label('Amount (TZS)')->integer()->required()->minValue(1)->maxValue(1000000000000),
                    Forms\Components\Select::make('method')->options(['cash' => 'Cash', 'mobile_money' => 'Mobile money', 'bank' => 'Bank transfer', 'other' => 'Other'])->required(),
                    Forms\Components\DatePicker::make('payment_date')->default(today())->maxDate(today())->required(),
                    Forms\Components\TextInput::make('reference')->label('Payment reference')->maxLength(150),
                    Forms\Components\Hidden::make('request_key')->default(fn (): string => (string) Str::uuid())->required(),
                ])->action(function (EventCardOrder $record, array $data): void {
                    app(EventCardBilling::class)->recordPayment(auth()->user(), $record, $data);
                    Notification::make()->success()->title('Payment recorded')->send();
                }),
            Tables\Actions\Action::make('history')->label('Payment history')->icon('heroicon-o-clock')
                ->visible(fn (): bool => static::canViewAny())
                ->modalHeading('Client payment history')
                ->modalContent(function (EventCardOrder $record) {
                    abort_unless(static::canViewAny(), 403);

                    return view('filament.billing.payment-history', ['payments' => $record->payments()->latest('payment_date')->latest('id')->limit(100)->get()]);
                })->modalSubmitAction(false),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEventCardOrders::route('/'),
            'create' => Pages\CreateEventCardOrder::route('/create'),
            'edit' => Pages\EditEventCardOrder::route('/{record}/edit'),
        ];
    }
}
