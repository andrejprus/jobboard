<?php

namespace App\Http\Resources\Resumes\Candidate;

use App\Models\Resumes\Resume;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ResumeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'language' => $this->language,
            'visibility' => Resume::canonicalVisibility($this->visibility),
            'is_primary' => $this->is_primary,
            'is_default' => $this->is_primary,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'grants' => $this->whenLoaded('grants', fn () => $this->grants->map(fn ($grant) => [
                'id' => $grant->id,
                'company' => $grant->company->only(['id', 'name']),
                'version_id' => $grant->resume_version_id,
                'created_at' => $grant->created_at?->toIso8601String(),
            ])),
            'versions' => $this->whenLoaded('versions', fn () => $this->versions->map(function ($version) {
                $parameters = ['id' => $this->id, 'version' => $version->id];

                return [
                    'id' => $version->id,
                    'version' => $version->version,
                    'name' => $version->original_name,
                    'format' => $version->format,
                    'size_bytes' => $version->size_bytes,
                    'created_at' => $version->created_at?->toIso8601String(),
                    'content' => $version->content,
                    'downloads' => $version->downloads ?? 0,
                    'views' => $version->views ?? 0,
                    'access_history' => $version->access_history ?? [],
                    'template' => $version->template,
                    'download_url' => route('audience.candidate.resumes.versions.download', $parameters, false),
                    'preview_url' => in_array($version->format, ['html', 'pdf', 'docx'], true)
                        ? route('audience.candidate.resumes.versions.download', $parameters + ['preview' => 1], false)
                        : null,
                    'pdf_url' => $version->content && $version->template
                        ? route('audience.candidate.resumes.versions.pdf', $parameters, false)
                        : null,
                ];
            })),
        ];
    }
}
