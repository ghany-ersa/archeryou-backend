<?php

namespace App\Filament\Resources\AgeClasses\Pages;

use App\Filament\Resources\AgeClasses\AgeClassResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageAgeClasses extends ManageRecords
{
    protected static string $resource = AgeClassResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
