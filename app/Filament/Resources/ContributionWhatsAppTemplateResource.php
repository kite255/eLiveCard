<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ContributionWhatsAppTemplateResource\Pages\ListContributionWhatsAppTemplates;
use App\Models\ContributionWhatsAppTemplate;
use App\Services\ContributionWhatsAppTemplateRegistry as Registry;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Facades\DB;

class ContributionWhatsAppTemplateResource extends Resource
{
    protected static ?string $model = ContributionWhatsAppTemplate::class;
    protected static ?string $navigationGroup = 'Contribution Management';
    protected static ?string $navigationLabel = 'WhatsApp Templates';
    protected static ?string $navigationIcon = 'heroicon-o-chat-bubble-left-right';
    protected static ?int $navigationSort = 15;

    public static function canViewAny(): bool
    {
        return Registry::administrator(auth()->user());
    }

    public static function canCreate(): bool { return false; }
    public static function canEdit($record): bool { return false; }
    public static function canDelete($record): bool { return false; }
    public static function canDeleteAny(): bool { return false; }

    public static function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('slot')->label('Purpose')->formatStateUsing(fn ($state) => Registry::slots()[$state] ?? $state)->sortable(),
            Tables\Columns\TextColumn::make('name')->searchable(),
            Tables\Columns\TextColumn::make('language_code')->label('Language'),
            Tables\Columns\TextColumn::make('verified_at')->label('Last verified with Meta')->dateTime(),
            Tables\Columns\TextColumn::make('button_base_url')->label('Pledge URL base')->placeholder('—'),
            Tables\Columns\IconColumn::make('is_default')->label('Default')->boolean()
                ->getStateUsing(fn ($record) => DB::table('contribution_whatsapp_defaults')->where('slot', $record->slot)->where('template_id', $record->id)->exists()),
        ])->defaultSort('slot')->headerActions([
            Tables\Actions\Action::make('register')->label('Register approved template')->icon('heroicon-o-plus')
                ->form([
                    Select::make('slot')->label('Message purpose')->options(Registry::slots())->required()->searchable(),
                    TextInput::make('name')->label('Exact Meta template name')->required()->maxLength(255),
                    TextInput::make('language_code')->label('Exact Meta language code')->required()->maxLength(20)
                        ->helperText('For example sw or en_US. The system checks approval and message components against Meta.'),
                ])->action(function (array $data): void {
                    app(Registry::class)->register(auth()->user(), $data['slot'], $data['name'], $data['language_code']);
                    Notification::make()->title('Template verified and registered')->success()->send();
                }),
        ])->actions([
            Tables\Actions\Action::make('set_default')->label('Set as default')->requiresConfirmation()
                ->modalDescription('Campaigns inheriting this message purpose will use this template for future messages.')
                ->action(function ($record): void {
                    app(Registry::class)->setDefault(auth()->user(), $record);
                    Notification::make()->title('Default template updated')->success()->send();
                }),
            Tables\Actions\Action::make('clear_default')->label('Restore configured default')->requiresConfirmation()
                ->visible(fn ($record) => DB::table('contribution_whatsapp_defaults')->where('slot', $record->slot)->where('template_id', $record->id)->exists())
                ->action(function ($record): void {
                    app(Registry::class)->clearDefault(auth()->user(), $record);
                    Notification::make()->title('Configured default restored')->success()->send();
                }),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListContributionWhatsAppTemplates::route('/')];
    }
}
