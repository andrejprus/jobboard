<?php

namespace App\Http\Resources\TranslationManagement;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TranslationImportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'dry_run' => $this->resource['dry_run'],
            'valid' => $this->resource['valid'],
            'invalid' => $this->resource['invalid'],
            'imported' => $this->resource['imported'],
            'issues' => (object) $this->resource['issues'],
        ];
    }
}
