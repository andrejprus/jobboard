<?php

namespace App\Http\Resources\Users\Admin;

use App\Data\Users\ManagedAccountFields;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ManagedContactsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return array_replace(array_fill_keys(ManagedAccountFields::CONTACTS, null), $this->resource);
    }
}
