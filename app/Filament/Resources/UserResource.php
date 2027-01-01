<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Models\User;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Hash;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationGroup = 'System Management';

    protected static ?string $navigationLabel = 'Users';

    protected static ?string $modelLabel = 'User';

    protected static ?string $pluralModelLabel = 'Users';

    protected static ?int $navigationSort = 90;

    public static function canViewAny(): bool
    {
        return auth()->user()?->isSuperAdmin() ?? false;
    }

    public static function canCreate(): bool
    {
        return auth()->user()?->isSuperAdmin() ?? false;
    }

    public static function canEdit($record): bool
    {
        return (auth()->user()?->isSuperAdmin() ?? false)
            && ! in_array($record->role, [\App\Services\ScopedFeaturePermissionService::ROLE, \App\Services\DelegatedUserAdministration::ROLE, \App\Services\DelegatedUserAdministration::ADMIN_ROLE], true);
    }

    public static function canDelete($record): bool
    {
        return (auth()->user()?->isSuperAdmin() ?? false) && ! in_array($record->role, [\App\Services\DelegatedUserAdministration::ROLE, \App\Services\DelegatedUserAdministration::ADMIN_ROLE], true);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->latest();
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('User Information')
                    ->description('Create and manage system users for eLive Card.')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('Full Name')
                            ->required()
                            ->maxLength(255),

                        Forms\Components\TextInput::make('email')
                            ->label('Email Address')
                            ->email()
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->maxLength(255),

                        Forms\Components\Select::make('role')
                            ->label('User Role')
                            ->options(User::roles())
                            ->rule(\Illuminate\Validation\Rule::in(array_keys(User::roles())))
                            ->required()
                            ->native(false)
                            ->default(User::ROLE_EVENT_ADMIN)
                            ->helperText('Choose what this user is allowed to access.'),

                        Forms\Components\Toggle::make('is_active')->label('Active account')->default(true),

                        Forms\Components\TextInput::make('password')
                            ->label('Password')
                            ->password()
                            ->revealable()
                            ->dehydrateStateUsing(fn ($state) => filled($state) ? Hash::make($state) : null)
                            ->dehydrated(fn ($state) => filled($state))
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->maxLength(255)
                            ->helperText('Leave blank when editing if you do not want to change the password.'),
                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Name')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),

                Tables\Columns\TextColumn::make('email')
                    ->label('Email')
                    ->searchable()
                    ->sortable()
                    ->copyable(),

                Tables\Columns\TextColumn::make('role')
                    ->label('Role')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        \App\Services\ScopedFeaturePermissionService::ROLE => 'Restricted Staff',
                        \App\Services\DelegatedUserAdministration::ROLE => 'User Administrator',
                        \App\Services\DelegatedUserAdministration::ADMIN_ROLE => 'Admin',
                        default => User::roles()[$state] ?? 'Unknown Role',
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        User::ROLE_SUPER_ADMIN => 'danger',
                        User::ROLE_EVENT_ADMIN => 'primary',
                        User::ROLE_CHECK_IN_OFFICER => 'warning',
                        default => 'gray',
                    })
                    ->sortable(),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Created')
                    ->dateTime('d M Y, h:i A')
                    ->sortable()
                    ->toggleable(),
            ])
            ->headerActions([
                Tables\Actions\Action::make('userAdministrators')
                    ->label('User Administrators')
                    ->url(fn (): string => route('staff.delegation.index'))
                    ->visible(fn (): bool => config('restricted_staff.enabled') && (auth()->user()?->isSuperAdmin() ?? false)),
                Tables\Actions\Action::make('restrictedStaff')
                    ->label('Restricted Staff')
                    ->url(fn (): string => route('staff.admin.index'))
                    ->visible(fn (): bool => config('restricted_staff.enabled') && (auth()->user()?->isSuperAdmin() ?? false)),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('role')
                    ->label('Role')
                    ->options(User::roles()),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->color('primary'),

                Tables\Actions\DeleteAction::make()
                    ->visible(fn (User $record): bool => auth()->id() !== $record->id),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make()
                        ->visible(fn (): bool => auth()->user()?->isSuperAdmin() ?? false),
                ]),
            ])
            ->emptyStateHeading('No users yet')
            ->emptyStateDescription('Create users for event or contribution management.')
            ->emptyStateIcon('heroicon-o-users');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}