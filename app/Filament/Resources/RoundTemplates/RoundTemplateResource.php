<?php

namespace App\Filament\Resources\RoundTemplates;

use App\Filament\Concerns\ScopedToClub;
use App\Filament\Resources\RoundTemplates\Pages\ManageRoundTemplates;
use App\Models\RoundTemplate;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class RoundTemplateResource extends Resource
{
    use ScopedToClub {
        getEloquentQuery as clubScopedQuery;
    }

    /** Athletes' own training plans are private (AR-042), even to admins browsing the catalog. */
    public static function getEloquentQuery(): Builder
    {
        return static::clubScopedQuery()->whereNull('user_id');
    }

    protected static ?string $model = RoundTemplate::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')
                    ->required()
                    ->unique(ignoreRecord: true),
                TextInput::make('name')
                    ->required(),
                Select::make('club_id')
                    ->relationship('club', 'name')
                    ->placeholder('Global')
                    ->visible(fn () => auth()->user()->isAdmin()),
                Select::make('scoring_profile_id')
                    ->relationship('scoringProfile', 'name', fn (Builder $query) => auth()->user()->isAdmin() ? $query : $query->visibleTo(auth()->user()->club_id))
                    ->required(),
                TextInput::make('face_cm')
                    ->required()
                    ->numeric(),
                Select::make('target_face_id')
                    ->label('Target face')
                    ->relationship('targetFace', 'name')
                    ->placeholder('Belum dipilih'),
                TextInput::make('distance_m')
                    ->required()
                    ->numeric(),
                TextInput::make('arrows_per_end')
                    ->required()
                    ->numeric(),
                TextInput::make('ends')
                    ->required()
                    ->numeric(),
                TextInput::make('end_time_limit_s')
                    ->numeric(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('code')
                    ->searchable(),
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('club.name')
                    ->placeholder('Global')
                    ->sortable(),
                TextColumn::make('scoringProfile.name')
                    ->searchable(),
                TextColumn::make('face_cm')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('targetFace.name')
                    ->label('Target face')
                    ->placeholder('–')
                    ->sortable(),
                TextColumn::make('distance_m')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('arrows_per_end')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('ends')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('end_time_limit_s')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                //
            ])
            ->recordActions([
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
        return $query->visibleTo($clubId);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageRoundTemplates::route('/'),
        ];
    }
}
