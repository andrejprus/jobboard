<?php

namespace App\Http\Resources\Localization;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicTranslationsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'locale' => $this->resource['locale'],
            'version' => $this->resource['version'],
            'disabled_icons' => $this->when(isset($this->resource['disabled_icons']), $this->resource['disabled_icons'] ?? []),
            'entries' => $this->resource['entries'],
            'groups' => $this->when(isset($this->resource['groups']), $this->resource['groups'] ?? null),
            'group_revisions' => $this->when(isset($this->resource['group_revisions']), $this->resource['group_revisions'] ?? null),
            'plural_locales' => $this->when(! empty($this->resource['plural_locales']), (object) ($this->resource['plural_locales'] ?? [])),
        ];
    }
}
