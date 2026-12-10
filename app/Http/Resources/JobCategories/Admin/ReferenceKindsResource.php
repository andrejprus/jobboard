<?php

namespace App\Http\Resources\JobCategories\Admin;

use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ReferenceKindsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ReferenceCatalog::KINDS;
    }
}
