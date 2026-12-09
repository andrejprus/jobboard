<?php

namespace App\Http\Resources\Resumes\Candidate;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class EmployerResumeGrantResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $grant = $this->resource;

        return [
            'id' => $grant->id,
            'title' => $grant->version->resume->title,
            'language' => $grant->version->resume->language,
            'version' => $grant->version->version,
            'format' => $grant->version->format,
            'created_at' => $grant->version->created_at?->toIso8601String(),
            'download_url' => route('audience.employer.resume-grants.download', [
                'grant' => $grant->id, 'company_id' => $grant->company_id,
            ], false),
            'preview_url' => in_array($grant->version->format, ['html', 'pdf', 'docx'], true)
                ? route('audience.employer.resume-grants.download', [
                    'grant' => $grant->id, 'company_id' => $grant->company_id, 'preview' => 1,
                ], false) : null,
        ];
    }
}
