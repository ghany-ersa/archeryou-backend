<?php

namespace App\Http\Resources;

use App\Models\TrainingSession;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin TrainingSession */
class TrainingSessionResource extends JsonResource
{
    public const WITH = ['roundTemplate:id,code', 'ends.arrows'];

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'round_template_code' => $this->roundTemplate->code,
            'club_session_id' => $this->club_session_id,
            'date' => $this->date->toDateString(),
            'note' => $this->note,
            'ends' => EndResource::collection($this->ends),
        ];
    }
}
