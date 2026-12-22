<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Filament\Support\IconActions;
use App\Models\User;
use App\Support\AccountDeletion;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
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
            Toggle::make('is_admin')
                ->label('Administrator')
                ->helperText('Administrators can change everything in this panel, including settings and other users. Leave off for a customer account.')
                // Nobody can lock themselves out by removing their own access.
                ->disabled(fn (?User $record): bool => $record !== null && $record->is(auth()->user())),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('email')->searchable()->sortable(),
                IconColumn::make('is_admin')->label('Administrator')->boolean()->sortable(),
                TextColumn::make('created_at')->label('Added')->date()->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                TernaryFilter::make('is_admin')->label('Administrator'),
            ])
            ->actions(IconActions::make([
                EditAction::make()
                    ->using(fn (User $record, array $data): User => static::save($record, $data)),
                // Administrators must have their access removed first, so none is deleted by accident.
                DeleteAction::make()
                    ->hidden(fn (User $record): bool => $record->is_admin)
                    ->modalHeading(fn (User $record): string => "Delete {$record->name}?")
                    ->modalDescription('This permanently deletes the account with its support tickets, bookings and enquiries. It cannot be undone.')
                    ->using(function (User $record): bool {
                        AccountDeletion::delete($record);

                        return true;
                    }),
            ]));
    }

    /**
     * Administrator access is not mass-assignable, so it is set explicitly here.
     *
     * @param  array<string, mixed>  $data
     */
    public static function save(User $user, array $data): User
    {
        $isNew = ! $user->exists;
        $user->fill($data);
        $user->is_admin = (bool) ($data['is_admin'] ?? $user->is_admin);

        if ($isNew) {
            // An administrator vouches for the address, as with app:create-admin-user.
            $user->email_verified_at = now();
        }

        $promoted = $user->is_admin && $user->isDirty('is_admin');
        if ($promoted) {
            // Lets them get a sign-in code by email if the authenticator app is unavailable.
            $user->has_email_authentication = true;
        }

        $user->save();

        if ($promoted) {
            // Mobile app tokens need only a password; administrators must use two-factor sign-in.
            $user->tokens()->delete();
        }

        return $user;
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ManageUsers::route('/'),
        ];
    }
}
