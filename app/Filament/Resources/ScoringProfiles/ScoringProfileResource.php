<?php

namespace App\Filament\Resources\ScoringProfiles;

use App\Filament\Concerns\ScopedToClub;
use App\Filament\Resources\ScoringProfiles\Pages\ManageScoringProfiles;
use App\Models\ScoringProfile;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ScoringProfileResource extends Resource
{
    use ScopedToClub;

    protected static ?string $model = ScoringProfile::class;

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
                Repeater::make('zones')
                    ->schema([
                        TextInput::make('label')->required(),
                        TextInput::make('value')->required()->integer()->minValue(0),
                        ColorPicker::make('color'),
                        TextInput::make('r')->numeric()->minValue(0)->maxValue(1),
                        Toggle::make('is_x'),
                        Toggle::make('is_miss'),
                    ])
                    ->columns(6)
                    ->reorderable()
                    ->required()
                    ->columnSpanFull(),
                Toggle::make('drawable')
                    ->required(),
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
                IconColumn::make('drawable')
                    ->boolean(),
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
            'index' => ManageScoringProfiles::route('/'),
        ];
    }
}
