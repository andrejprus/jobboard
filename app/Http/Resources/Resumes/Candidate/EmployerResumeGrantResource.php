<?php

namespace App\Http\Resources\Resumes\Candidate;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class EmployerResumeGrantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $grant = $this->resource;
        $version = $this->whenLoaded('version', default: null);
        $resume = $version?->relationLoaded('resume') ? $version->resume : null;

        return [
            'id' => $grant->id,
            'title' => $this->when($resume !== null, fn () => $resume->title),
            'language' => $this->when($resume !== null, fn () => $resume->language),
            'version' => $this->when($version !== null, fn () => $version->version),
            'format' => $this->when($version !== null, fn () => $version->format),
            'created_at' => $version?->created_at?->toIso8601String(),
            'download_url' => route('audience.employer.resume-grants.download', [
                'grant' => $grant->id, 'company_id' => $grant->company_id,
            ], false),
            'preview_url' => in_array($version?->format, ['html', 'pdf', 'docx'], true)
                ? route('audience.employer.resume-grants.download', [
                    'grant' => $grant->id, 'company_id' => $grant->company_id, 'preview' => 1,
                ], false) : null,
        ];
    }
}
