<?php

namespace App\Http\Resources\Resumes\Candidate;

use App\Enums\Resumes\ResumeFormat;
use App\Models\Resumes\ResumeVersion;
use App\Rules\Resumes\ResumeOccupation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ResumeVersion */
final class ResumeVersionResource extends JsonResource
{
    public function __construct(mixed $resource, private readonly int $resumeId)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $parameters = ['id' => $this->resumeId, 'version' => $this->id];
        $content = $this->content;
        $builder = $this->format === ResumeFormat::Html && is_array($content);

        return [
            'id' => $this->id,
            'version' => $this->version,
            'name' => $this->original_name,
            'format' => $this->format->value,
            'language' => $this->language,
            'size_bytes' => $this->size_bytes,
            'created_at' => $this->created_at?->toIso8601String(),
            'category_key' => $content['category_key'] ?? null,
            'subcategory_code' => $content['subcategory_code'] ?? null,
            'profession_code' => $content['profession_code'] ?? null,
            'occupation_label' => $this->occupation_label ?? null,
            'content' => $builder ? array_diff_key($content, ResumeOccupation::KINDS) : null,
            'downloads' => $this->whenAggregated('accessHistory', 'downloads', 'sum', default: 0),
            'views' => $this->whenAggregated('accessHistory', 'views', 'sum', default: 0),
            'access_history' => $this->access_history ?? [],
            'template' => $this->template?->value,
            'download_url' => route('audience.candidate.resumes.versions.download', $parameters, false),
            'preview_url' => route('audience.candidate.resumes.versions.download', $parameters + ['preview' => 1], false),
            'pdf_url' => $builder && $this->template
                ? route('audience.candidate.resumes.versions.pdf', $parameters, false)
                : null,
        ];
    }
}
