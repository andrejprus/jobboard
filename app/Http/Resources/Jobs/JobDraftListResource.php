<?php

namespace App\Http\Resources\Jobs;

use App\Http\Resources\Support\ApiDate;
use App\Services\Jobs\JobDrafts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class JobDraftListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $draft = $this->resource;

        return [
            'id' => $draft->id, 'company_id' => $draft->company_id, 'job_id' => $draft->job_id,
            'title' => JobDrafts::data($draft)['title'] ?? null,
            'updated_at' => ApiDate::iso($draft->updated_at), 'revision' => $draft->revision,
        ];
    }
}
