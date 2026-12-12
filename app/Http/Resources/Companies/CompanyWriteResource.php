<?php

namespace App\Http\Resources\Companies;

use App\Models\Companies\Company;
use App\Http\Resources\Support\UnwrappedResource;
use Illuminate\Http\Request;

/** @mixin Company */
final class CompanyWriteResource extends UnwrappedResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->whenHas('description'),
            'logo' => $this->whenHas('logo'),
            'website' => $this->whenHas('website'),
            'verified_at' => $this->whenHas('verified_at', static fn ($value) => $value?->toISOString()),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
