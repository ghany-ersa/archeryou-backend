<?php

namespace App\Filament\Resources\AgeClasses;

use App\Filament\Concerns\AdminOnlyWrites;
use App\Filament\Resources\AgeClasses\Pages\ManageAgeClasses;
use App\Models\AgeClass;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class AgeClassResource extends Resource
{
    use AdminOnlyWrites;

    protected static ?string $model = AgeClass::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $modelLabel = 'kelas umur';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('code')
                    ->required()
                    ->unique(ignoreRecord: true),
                TextInput::make('name')
                    ->required(),
                TextInput::make('min_age')
                    ->numeric()
                    ->minValue(0)
                    ->helperText('Kosongkan untuk tanpa batas bawah.'),
                TextInput::make('max_age')
                    ->numeric()
                    ->minValue(0)
                    ->helperText('Kosongkan untuk tanpa batas atas.'),
                TextInput::make('sort_order')
                    ->required()
                    ->numeric()
                    ->default(0)
                    ->helperText('Urutan ini juga menentukan kelas mana yang dipakai bila atlet cocok di beberapa kelas.'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('code')
                    ->searchable(),
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('min_age')
                    ->numeric()
                    ->placeholder('–')
                    ->sortable(),
                TextColumn::make('max_age')
                    ->numeric()
                    ->placeholder('–')
                    ->sortable(),
                TextColumn::make('sort_order')
                    ->numeric()
                    ->sortable(),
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
            'index' => ManageAgeClasses::route('/'),
        ];
    }
}
