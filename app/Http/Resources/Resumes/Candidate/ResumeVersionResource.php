<?php

namespace App\Http\Resources\Resumes\Candidate;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ResumeVersionResource extends JsonResource
{
    public function __construct(mixed $resource, private readonly int $resumeId)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $parameters = ['id' => $this->resumeId, 'version' => $this->id];

        return [
            'id' => $this->id,
            'version' => $this->version,
            'name' => $this->original_name,
            'format' => $this->format,
            'language' => $this->language,
            'size_bytes' => $this->size_bytes,
            'created_at' => $this->created_at?->toIso8601String(),
            'content' => $this->content,
            'downloads' => $this->whenAggregated('accessHistory', 'downloads', 'sum', default: 0),
            'views' => $this->whenAggregated('accessHistory', 'views', 'sum', default: 0),
            'access_history' => $this->access_history ?? [],
            'template' => $this->template,
            'download_url' => route('audience.candidate.resumes.versions.download', $parameters, false),
            'preview_url' => in_array($this->format, ['html', 'pdf', 'docx'], true)
                ? route('audience.candidate.resumes.versions.download', $parameters + ['preview' => 1], false)
                : null,
            'pdf_url' => $this->content && $this->template
                ? route('audience.candidate.resumes.versions.pdf', $parameters, false)
                : null,
        ];
    }
}
