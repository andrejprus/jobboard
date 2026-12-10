<?php

namespace App\Http\Resources\SystemHealth\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

final class BackupStatusResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return Arr::only($this->resource, ['scheduled', 'managed_restore_points']);
    }
}
