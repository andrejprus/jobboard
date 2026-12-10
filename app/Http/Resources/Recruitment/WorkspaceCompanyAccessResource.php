<?php

namespace App\Http\Resources\Recruitment;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class WorkspaceCompanyAccessResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['id'],
            'name' => $this->resource['name'],
            'role' => $this->resource['role'],
            'abilities' => $this->resource['abilities'],
            'can_create_jobs' => $this->resource['can_create_jobs'],
        ];
    }
}
