<?php

namespace App\Http\Resources\TranslationManagement;

use App\Data\TranslationManagement\TranslationEntry;
use App\Http\Resources\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property TranslationEntry $resource */
final class TranslationEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $entry = $this->resource;
        $definition = $entry->definition;

        return [
            'locale' => $entry->locale,
            'key' => $definition->key,
            'group' => $definition->group,
            'domain' => $definition->domain->value,
            'namespace' => $definition->namespace(),
            'source_locale' => $definition->sourceLocale,
            'source_text' => $definition->sourceText,
            'source_hash' => $definition->sourceHash(),
            'message_format' => $definition->messageFormat(),
            'usage_locations' => $definition->usageLocations,
            'reference_status' => $definition->referenceStatus(),
            'text' => $entry->text(),
            'published_text' => $entry->publicText(),
            'status' => $entry->status()->value,
            'source' => $entry->source()?->value,
            'revision' => $entry->latest->revision ?? 0,
            'comment' => $entry->latest?->comment,
            'updated_at' => ApiDate::iso($entry->latest?->created_at),
            'updated_by' => $entry->latest?->actor_id,
            'reviewed_by' => $entry->latest?->reviewer_id,
            'published_at' => ApiDate::iso($entry->latest?->published_at),
        ];
    }
}
