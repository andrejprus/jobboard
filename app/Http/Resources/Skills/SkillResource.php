<?php

namespace App\Http\Resources\Skills;

use App\Http\Resources\Support\UnwrappedResource;
use Illuminate\Http\Request;

final class SkillResource extends UnwrappedResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
