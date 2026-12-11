<?php

namespace App\Http\Resources\Companies;

use App\Models\Companies\CompanyDocument;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CompanyDocument */
final class CompanyDocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'title' => $this->translations[app()->getLocale()] ?? $this->title,
            'mime' => $this->mime,
            'size_bytes' => $this->size_bytes,
            'download_url' => route('audience.public.company-documents.download', [
                'company' => $this->company->slug, 'document' => $this->id,
            ], false),
        ];
    }
}
