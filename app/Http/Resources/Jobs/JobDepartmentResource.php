<?php

namespace App\Http\Resources\Jobs;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class JobDepartmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['id' => data_get($this->resource, 'id'), 'name' => data_get($this->resource, 'name')];
    }
}
