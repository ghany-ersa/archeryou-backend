<?php

namespace App\Filament\Resources\RoundTemplates\Pages;

use App\Filament\Resources\RoundTemplates\RoundTemplateResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageRoundTemplates extends ManageRecords
{
    protected static string $resource = RoundTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->mutateDataUsing(fn (array $data) => RoundTemplateResource::withForcedClub($data)),
        ];
    }
}
