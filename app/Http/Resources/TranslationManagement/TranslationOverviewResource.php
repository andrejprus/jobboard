<?php

namespace App\Http\Resources\TranslationManagement;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TranslationOverviewResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'total_keys' => $this->resource['total_keys'],
            'active_languages' => $this->resource['active_languages'],
            'inactive_languages' => $this->resource['inactive_languages'],
            'groups' => $this->resource['groups'],
            'domains' => $this->resource['domains'],
            'languages' => $this->resource['languages'],
        ];
    }
}
