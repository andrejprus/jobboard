<?php

namespace App\Http\Resources\Jobs;

use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Company */
final class JobCompanyResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $document = match (true) {
            $this->relationLoaded('publicProfile') => $this->publicProfile?->descriptionDocumentMatching($this->description),
            array_key_exists('public_description_document', $this->getAttributes()) => CompanyProfile::matchingDescriptionDocument(
                $this->getAttribute('public_description_document'), $this->description,
            ),
            default => null,
        };

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'logo' => $this->logo,
            'website' => $this->website,
            'description' => $this->description,
            'description_document' => $this->whenNotNull($document),
        ];
    }
}
