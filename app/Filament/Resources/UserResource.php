<?php

namespace App\Filament\Resources;

use App\Enums\UserRole;
use App\Filament\Resources\UserResource\Pages;
use App\Filament\Support\IconActions;
use App\Models\User;
use App\Support\AccountDeletion;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Configuration';

    protected static ?int $navigationSort = 92;

    protected static ?string $recordTitleAttribute = 'name';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdministrator();
    }

    public static function form(Schema $schema): Schema
    {
        // Sign-in lowercases the email, so it must be checked and stored that way.
        $lowercase = fn (?string $state): ?string => $state === null ? null : Str::lower(trim($state));

        return $schema->components([
            TextInput::make('name')
                ->required()
                ->maxLength(255),
            TextInput::make('email')
                ->email()
                ->required()
                ->maxLength(255)
                ->mutateStateForValidationUsing($lowercase)
                ->dehydrateStateUsing($lowercase)
                ->unique(User::class, 'email', ignoreRecord: true),
            TextInput::make('password')
                ->password()
                ->revealable()
                ->required()
                ->rule(Password::min(12))
                ->autocomplete('new-password')
                ->helperText('At least 12 characters. Share it privately. They can change it after signing in.')
                ->visibleOn('create'),
            Select::make('role')
                ->options(UserRole::class)
                ->default(UserRole::Customer)
                ->required()
                ->selectablePlaceholder(false)
                ->helperText('Administrator: everything, including settings and users. Editor: articles, projects and services. Support: enquiries, appointments and tickets. Customer: no access to this panel.')
                // Nobody can lock themselves out by changing their own role.
                ->disabled(fn (?User $record): bool => $record !== null && $record->is(auth()->user())),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable()->sortable(),
                TextColumn::make('role')->badge()->sortable(),
                TextColumn::make('created_at')->label('Added')->date()->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('role')->options(UserRole::class),
            ])
            ->actions(IconActions::make([
                EditAction::make()
                    // The model hides the role from arrays, so the form would otherwise open without it.
                    ->mutateRecordDataUsing(fn (User $record, array $data): array => [...$data, 'role' => $record->role->value])
                    ->using(fn (User $record, array $data): User => static::save($record, $data)),
                // Staff must be changed to a customer first, so none is deleted by accident.
                DeleteAction::make()
                    ->hidden(fn (User $record): bool => $record->isStaff())
                    ->modalHeading(fn (User $record): string => "Delete {$record->name}?")
                    ->modalDescription('This permanently deletes the account with its support tickets, bookings and enquiries. It cannot be undone.')
                    ->using(function (User $record): bool {
                        AccountDeletion::delete($record);

                        return true;
                    }),
            ]));
    }

    /**
     * The role is not mass-assignable, so it is set explicitly here.
     *
     * @param  array<string, mixed>  $data
     */
    public static function save(User $user, array $data): User
    {
        $isNew = ! $user->exists;
        $wasStaff = $user->isStaff();
        $user->fill($data);
        $user->role = $data['role'] ?? $user->role;

        if ($isNew) {
            // An administrator vouches for the address, as with app:create-admin-user.
            $user->email_verified_at = now();
        }

        $promoted = $user->isStaff() && ! $wasStaff;
        if ($promoted) {
            // Lets them get a sign-in code by email if the authenticator app is unavailable.
            $user->has_email_authentication = true;
        }

        $user->save();

        return $user;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageUsers::route('/'),
        ];
    }
}
