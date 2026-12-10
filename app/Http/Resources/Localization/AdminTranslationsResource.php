<?php

namespace App\Http\Resources\Localization;

use App\Http\Resources\Support\ApiDate;
use Illuminate\Http\Request;

final class AdminTranslationsResource extends PublicTranslationsResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'versions' => $this->resource['versions']->map(static fn (object $version): array => [
                'version' => $version->version,
                'actor_id' => $version->actor_id,
                'created_at' => ApiDate::iso($version->created_at),
            ]),
        ];
    }
}
