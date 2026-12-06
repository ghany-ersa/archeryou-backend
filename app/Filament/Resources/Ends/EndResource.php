<?php

namespace App\Filament\Resources\Ends;

use App\Filament\Resources\Ends\Pages\ManageEnds;
use App\Models\End;
use App\Models\ScoreAuditLog;
use App\Models\User;
use App\Support\Scoring\EndScorer;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Correcting a wrong score by hand. Every save writes an `admin_edit` audit row with the
 * reason the admin typed, and bumps `version` so the athlete's device sees a conflict
 * against the corrected end instead of overwriting it on the next sync.
 */
class EndResource extends Resource
{
    protected static ?string $model = End::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPencilSquare;

    protected static ?string $modelLabel = 'rambahan';

    protected static ?string $pluralModelLabel = 'rambahan';

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with('trainingSession.athlete', 'arrows');

        // Only training the club may see (AR-023): created while the athlete was a member.
        return static::user()->isAdmin() ? $query : $query->whereHas(
            'trainingSession',
            fn (Builder $q) => $q->visibleToClub(static::user()->club_id),
        );
    }

    public static function getCreateAuthorizationResponse(): Response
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
        return $schema->components(static::fields());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('trainingSession.athlete.name')
                    ->label('Atlet')
                    ->searchable(),
                TextColumn::make('trainingSession.date')
                    ->label('Tanggal')
                    ->date()
                    ->sortable(),
                TextColumn::make('number')
                    ->label('Rambahan')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('labels')
                    ->label('Panah')
                    ->state(fn (End $record) => $record->arrows->pluck('label')->implode(', '))
                    ->wrap(),
                TextColumn::make('total')
                    ->state(fn (End $record) => $record->arrows->sum('value'))
                    ->numeric(),
                TextColumn::make('version')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('locked_at')
                    ->dateTime()
                    ->placeholder('–')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->recordActions([
                EditAction::make()
                    // Phase 1 never locks a training end; an event end stays read-only here.
                    ->visible(fn (End $record) => $record->locked_at === null)
                    ->schema(fn (End $record) => static::fields($record))
                    ->fillForm(fn (End $record) => ['arrows' => $record->arrows->map->only('label')->all()])
                    ->using(static::save(...)),
            ]);
    }

    /** @return array<Component> */
    protected static function fields(?End $record = null): array
    {
        return [
            Repeater::make('arrows')
                ->label('Panah (urutan input)')
                ->schema([
                    Select::make('label')
                        ->label('Zona')
                        ->options(fn () => $record ? static::labels($record) : [])
                        ->required(),
                ])
                ->reorderable()
                ->addActionLabel('Tambah panah')
                ->required(),
            Textarea::make('reason')
                ->label('Alasan perubahan')
                ->required()
                ->maxLength(500)
                ->helperText('Wajib: alasan ini tersimpan di log audit skor.'),
        ];
    }

    protected static function save(End $record, array $data): End
    {
        $scorer = new EndScorer($record->trainingSession->roundTemplate->scoringProfile->zones);

        DB::transaction(function () use ($record, $data, $scorer) {
            $old = $record->snapshot();

            $record->fill(['version' => $record->version + 1])->save();
            $record->writeArrows($scorer, $data['arrows']);

            ScoreAuditLog::record($record, 'admin_edit', 'admin', $old, $data['reason']);
        });

        return $record;
    }

    /** @return array<string, string> */
    protected static function labels(End $record): array
    {
        return collect($record->trainingSession->roundTemplate->scoringProfile->zones)
            ->pluck('label', 'label')->all();
    }

    protected static function user(): User
    {
        return auth()->user();
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageEnds::route('/'),
        ];
    }
}
