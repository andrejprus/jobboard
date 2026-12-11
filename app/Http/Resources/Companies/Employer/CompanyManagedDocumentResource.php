<?php

namespace App\Http\Resources\Companies\Employer;

use App\Models\Companies\CompanyDocument;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CompanyDocument */
final class CompanyManagedDocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'visibility' => $this->visibility->value,
            'title' => $this->title,
            'translations' => (object) ($this->translations ?? []),
            'filename' => $this->filename,
            'mime' => $this->mime,
            'size_bytes' => $this->size_bytes,
            'updated_at' => $this->updated_at?->toISOString(),
            'download_url' => route('audience.employer.company.documents.download', [
                'document' => $this->id, 'company_id' => $this->company_id,
            ], false),
        ];
    }
}
