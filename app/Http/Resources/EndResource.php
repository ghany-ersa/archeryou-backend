<?php

namespace App\Http\Resources;

use App\Models\End;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin End */
class EndResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'version' => $this->version,
            'locked_at' => $this->locked_at?->toIso8601ZuluString(),
            'arrows' => $this->arrows->map->only('id', 'idx', 'label', 'value', 'is_x', 'x', 'y'),
        ];
    }
}
