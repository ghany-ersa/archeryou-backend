<?php

namespace App\Filament\Resources\ScoreAuditLogs;

use App\Filament\Concerns\ScopedToClub;
use App\Filament\Resources\ScoreAuditLogs\Pages\ManageScoreAuditLogs;
use App\Models\ScoreAuditLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Append-only trail: no create, edit or delete action anywhere in the panel. */
class ScoreAuditLogResource extends Resource
{
    use ScopedToClub;

    protected static ?string $model = ScoreAuditLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $modelLabel = 'log audit skor';

    protected static ?string $pluralModelLabel = 'log audit skor';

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
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Waktu')
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('end.trainingSession.athlete.name')
                    ->label('Atlet')
                    ->searchable(),
                TextColumn::make('user.name')
                    ->label('Oleh')
                    ->placeholder('Sistem'),
                TextColumn::make('action')
                    ->label('Aksi')
                    ->formatStateUsing(fn (string $state) => ScoreAuditLog::ACTIONS[$state] ?? $state)
                    ->badge(),
                TextColumn::make('source')
                    ->label('Sumber')
                    ->formatStateUsing(fn (string $state) => ScoreAuditLog::SOURCES[$state] ?? $state)
                    ->badge(),
                TextColumn::make('diff')
                    ->label('Nilai')
                    ->state(fn (ScoreAuditLog $record) => $record->arrowLabels('old_value').' → '.$record->arrowLabels('new_value'))
                    ->wrap(),
                TextColumn::make('reason')
                    ->label('Alasan')
                    ->placeholder('–')
                    ->wrap(),
            ])
            ->filters([
                SelectFilter::make('action')
                    ->label('Aksi')
                    ->options(ScoreAuditLog::ACTIONS),
                SelectFilter::make('source')
                    ->label('Sumber')
                    ->options(ScoreAuditLog::SOURCES),
            ])
            ->recordActions([])
            ->toolbarActions([]);
    }

    protected static function scopeToClub(Builder $query, int $clubId): Builder
    {
        // Only training the club may see (AR-023): created while the athlete was a member.
        return $query->whereHas('end.trainingSession', fn (Builder $q) => $q->visibleToClub($clubId));
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageScoreAuditLogs::route('/'),
        ];
    }
}
