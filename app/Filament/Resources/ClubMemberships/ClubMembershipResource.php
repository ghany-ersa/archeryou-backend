<?php

namespace App\Filament\Resources\ClubMemberships;

use App\Filament\Concerns\ScopedToClub;
use App\Filament\Resources\ClubMemberships\Pages\ManageClubMemberships;
use App\Models\ClubMembership;
use App\Support\Clubs\ClubJoinRequests;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Join requests and membership periods (AR-026). Read-only history; a pending request can be
 * decided here too, for a club whose coach is not active yet.
 */
class ClubMembershipResource extends Resource
{
    use ScopedToClub;

    public const STATUSES = [
        'pending' => 'Menunggu', 'active' => 'Anggota', 'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan',
        'left' => 'Keluar', 'removed' => 'Dikeluarkan', 'claimed' => 'Digabung ke profil',
    ];

    protected static ?string $model = ClubMembership::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?string $modelLabel = 'keanggotaan klub';

    protected static ?string $pluralModelLabel = 'keanggotaan klub';

    public static function getCreateAuthorizationResponse(): Response
    {
        return Response::deny();
    }

    public static function getEditAuthorizationResponse(Model $record): Response
    {
        return Response::deny();
    }

    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return Response::deny();
    }

    public static function getDeleteAnyAuthorizationResponse(): Response
    {
        return Response::deny();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('requested_at', 'desc')
            ->columns([
                TextColumn::make('athlete.name')->label('Atlet')->searchable(),
                TextColumn::make('club.name')->label('Klub')->searchable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->state(fn (ClubMembership $r) => self::isExpired($r) ? 'Kedaluwarsa' : self::STATUSES[$r->status] ?? $r->status)
                    ->badge(),
                TextColumn::make('requested_at')->label('Diminta')->dateTime()->sortable(),
                TextColumn::make('joined_at')->label('Masuk')->dateTime()->placeholder('–'),
                TextColumn::make('ended_at')->label('Berakhir')->dateTime()->placeholder('–'),
                TextColumn::make('decider.name')->label('Diputuskan oleh')->placeholder('–'),
                TextColumn::make('note')->label('Catatan')->placeholder('–')->wrap(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(self::STATUSES),
                SelectFilter::make('club_id')->label('Klub')->relationship('club', 'name')
                    ->visible(fn () => static::user()->isAdmin()),
            ])
            ->recordActions([
                Action::make('approve')
                    ->label('Setujui')
                    ->color('success')
                    ->requiresConfirmation()
                    ->visible(fn (ClubMembership $r) => self::isOpen($r))
                    ->action(fn (ClubMembership $r) => self::decide(fn () => ClubJoinRequests::approve($r, static::user()), 'Disetujui')),
                Action::make('reject')
                    ->label('Tolak')
                    ->color('danger')
                    ->schema([Textarea::make('note')->label('Alasan (terlihat oleh atlet)')->maxLength(200)])
                    ->visible(fn (ClubMembership $r) => self::isOpen($r))
                    ->action(fn (ClubMembership $r, array $data) => self::decide(
                        fn () => ClubJoinRequests::reject($r, static::user(), $data['note'] ?? null),
                        'Ditolak',
                    )),
            ])
            ->toolbarActions([]);
    }

    protected static function scopeToClub(Builder $query, int $clubId): Builder
    {
        return $query->where('club_id', $clubId);
    }

    private static function isOpen(ClubMembership $r): bool
    {
        return $r->status === 'pending' && ! self::isExpired($r);
    }

    private static function isExpired(ClubMembership $r): bool
    {
        return $r->status === 'pending' && $r->requested_at->lessThanOrEqualTo(now()->subDays(ClubMembership::PENDING_DAYS));
    }

    /** A conflict (already decided elsewhere) becomes a notice instead of an error page. */
    private static function decide(callable $action, string $done): void
    {
        try {
            $action();
            Notification::make()->title($done)->success()->send();
        } catch (HttpException $e) {
            Notification::make()->title($e->getMessage())->danger()->send();
        }
    }

    public static function getPages(): array
    {
        return ['index' => ManageClubMemberships::route('/')];
    }
}
