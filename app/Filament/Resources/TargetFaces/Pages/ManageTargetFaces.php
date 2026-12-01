<?php

namespace App\Filament\Resources\TargetFaces\Pages;

use App\Filament\Resources\TargetFaces\TargetFaceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTargetFaces extends ManageRecords
{
    protected static string $resource = TargetFaceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
