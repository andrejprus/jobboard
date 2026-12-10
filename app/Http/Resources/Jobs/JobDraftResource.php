<?php

namespace App\Http\Resources\Jobs;

use App\Http\Resources\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

final class JobDraftResource extends JsonResource
{
    public function __construct(array $draft, private readonly array $skills, private readonly ?bool $reused = null)
    {
        parent::__construct($draft);
    }

    public function toArray(Request $request): array
    {
        $draft = $this->resource;

        return [
            ...Arr::only($draft, ['id', 'company_id', 'job_id', 'copied_from_id', 'revision', 'status', 'job_status', 'form', 'published_job']),
            'updated_at' => $this->when(isset($draft['updated_at']), fn () => ApiDate::iso($draft['updated_at'])),
            'skills' => $this->skills,
            'reused' => $this->whenNotNull($this->reused),
        ];
    }
}
