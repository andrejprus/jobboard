<?php

namespace App\Http\Resources\Localization;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property array{code: string, name: string, available_as_target: bool} $resource */
final class TerminologyLocaleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->resource['code'],
            'name' => $this->resource['name'],
            'available_as_target' => $this->resource['available_as_target'],
        ];
    }
}
