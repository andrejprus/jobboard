<?php

namespace App\Http\Resources\TalentPools;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TalentListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'category' => $this->category];
    }
}
