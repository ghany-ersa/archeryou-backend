<?php

namespace App\Filament\Resources\Users;

use App\Filament\Concerns\ScopedToClub;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\User;
use App\Support\PasswordResetLink;
use App\Support\Phone;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;

class UserResource extends Resource
{
    use ScopedToClub;

    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required(),
                TextInput::make('email')
                    ->email()
                    // Only the panel signs in with email: every role but athlete and coach may use it.
                    ->required(fn (Get $get) => in_array($get('role'), ['admin', 'club_admin'], true) || blank($get('phone')))
                    ->dehydrateStateUsing(fn (?string $state) => $state ?: null)
                    ->unique(ignoreRecord: true),
                TextInput::make('phone')
                    ->label('Nomor telepon')
                    ->tel()
                    // The app signs in by phone, so everyone except platform admins needs one.
                    ->required(fn (Get $get) => $get('role') !== 'admin')
                    ->live(onBlur: true)
                    ->rule(fn (?User $record) => function (string $attribute, mixed $value, Closure $fail) use ($record) {
                        $phone = Phone::normalize($value);
                        if ($phone === null) {
                            $fail('Nomor telepon tidak valid.');
                        } elseif (User::where('phone', $phone)->whereKeyNot($record?->id)->exists()) {
                            $fail('Nomor sudah terdaftar.');
                        }
                    }),
                TextInput::make('password')
                    ->password()
                    ->revealable()
                    ->required(fn (string $operation) => $operation === 'create')
                    ->dehydrated(fn (?string $state) => filled($state)),
                Select::make('role')
                    ->options(fn () => auth()->user()->isAdmin() ? User::ROLES : Arr::only(User::ROLES, ['coach', 'athlete']))
                    ->default('athlete')
                    ->required(),
                Select::make('club_id')
                    ->relationship('club', 'name')
                    ->visible(fn () => auth()->user()->isAdmin()),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('email')
                    ->searchable(),
                TextColumn::make('phone')
                    ->label('Nomor telepon')
                    ->searchable(),
                TextColumn::make('role')
                    ->formatStateUsing(fn (string $state) => User::ROLES[$state] ?? $state)
                    ->badge(),
                TextColumn::make('club.name')
                    ->sortable(),
            ])
            ->recordActions([
                Action::make('resetLink')
                    ->label('Link reset')
                    ->icon(Heroicon::OutlinedKey)
                    ->visible(fn () => auth()->user()->isAdmin())
                    ->modalHeading('Link reset kata sandi')
                    ->modalDescription('Pastikan peminta adalah pemilik akun. Berlaku 1 jam dan hanya bisa dipakai sekali.')
                    ->schema(fn (User $record) => [
                        TextInput::make('link')
                            ->label('Salin lalu kirim ke pemilik akun')
                            ->default(PasswordResetLink::for($record))
                            ->readOnly()
                            ->copyable(),
                    ])
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Tutup'),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    protected static function scopeToClub(Builder $query, int $clubId): Builder
    {
        return $query->where('club_id', $clubId)->whereIn('role', ['coach', 'athlete']);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageUsers::route('/'),
        ];
    }
}
