<?php

namespace App\Filament\Resources\TargetFaces;

use App\Filament\Concerns\AdminOnlyWrites;
use App\Filament\Resources\TargetFaces\Pages\ManageTargetFaces;
use App\Models\TargetFace;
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

class TargetFaceResource extends Resource
{
    use AdminOnlyWrites;

    protected static ?string $model = TargetFace::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedViewfinderCircle;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $modelLabel = 'target face';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')
                    ->required()
                    ->unique(ignoreRecord: true),
                TextInput::make('name')
                    ->required(),
                TextInput::make('size_cm')
                    ->required()
                    ->numeric(),
                Select::make('shape')
                    ->options(TargetFace::SHAPES)
                    ->required(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('size_cm')
            ->columns([
                TextColumn::make('code')
                    ->searchable(),
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('size_cm')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('shape')
                    ->formatStateUsing(fn (string $state) => TargetFace::SHAPES[$state] ?? $state)
                    ->badge(),
                TextColumn::make('round_templates_count')
                    ->counts('roundTemplates')
                    ->label('Template ronde'),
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

    public static function getPages(): array
    {
        return [
            'index' => ManageTargetFaces::route('/'),
        ];
    }
}
