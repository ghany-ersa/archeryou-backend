<?php

namespace App\Filament\Resources\ScoringProfiles\Pages;

use App\Filament\Resources\ScoringProfiles\ScoringProfileResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageScoringProfiles extends ManageRecords
{
    protected static string $resource = ScoringProfileResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->mutateDataUsing(fn (array $data) => ScoringProfileResource::withForcedClub($data)),
        ];
    }
}
