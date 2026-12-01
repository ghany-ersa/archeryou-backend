<?php

namespace App\Filament\Resources\Athletes;

use App\Filament\Concerns\ScopedToClub;
use App\Filament\Resources\Athletes\Pages\ManageAthletes;
use App\Models\Athlete;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class AthleteResource extends Resource
{
    use ScopedToClub;

    protected static ?string $model = Athlete::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('user_id')
                    ->relationship('user', 'name', fn (Builder $query) => auth()->user()->isAdmin() ? $query : $query->where('club_id', auth()->user()->club_id)->where('role', 'athlete'))
                    ->unique(ignoreRecord: true),
                Select::make('club_id')
                    ->relationship('club', 'name')
                    ->visible(fn () => auth()->user()->isAdmin()),
                TextInput::make('name')
                    ->required(),
                Select::make('gender')
                    ->options(['M' => 'M', 'F' => 'F'])
                    ->required(),
                TextInput::make('birth_place')
                    ->label('Tempat lahir'),
                DatePicker::make('birth_date')
                    ->label('Tanggal lahir')
                    ->maxDate(today())
                    ->live(),
                TextInput::make('birth_year')
                    // Filled from the birth date by the model when there is one.
                    ->required(fn (Get $get) => blank($get('birth_date')))
                    ->numeric(),
                // `athletes.division` is kept in sync by the model, so the code stays out of the form.
                Select::make('division_id')
                    ->label('Divisi')
                    ->relationship('divisionRef', 'name'),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('user.name')
                    ->searchable(),
                TextColumn::make('club.name')
                    ->searchable(),
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('gender')
                    ->searchable(),
                TextColumn::make('birth_year')
                    ->numeric()
                    ->sortable(),
                TextColumn::make('divisionRef.name')
                    ->label('Divisi')
                    ->searchable(),
                TextColumn::make('age_class')
                    ->label('Kelas umur')
                    ->state(fn (Athlete $record) => $record->ageClass()?->name)
                    ->placeholder('–'),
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
        return $query->where('club_id', $clubId);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageAthletes::route('/'),
        ];
    }
}
