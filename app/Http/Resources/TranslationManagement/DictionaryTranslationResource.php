<?php

namespace App\Http\Resources\TranslationManagement;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class DictionaryTranslationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $record = $this->resource['record'];

        return [
            'id' => $record->id,
            'code' => $record->code,
            'name' => $record->name,
            'parent_id' => $record->parent_id,
            'parent_kind' => $record->parent_kind,
            'fields' => array_map(static fn ($field) => new TranslationEntryResource($field), $this->resource['fields']),
        ];
    }
}
