<?php

namespace App\Http\Resources\Jobs;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

final class VacancyRefreshResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        if (! $this->resource) {
            return ['code' => 'refresh_busy', 'message' => __('runtime.error_page.titles.429')];
        }

        return array_map(static fn (array $row) => Arr::only($row, [
            'status', 'read', 'selected', 'hidden', 'completed_at', 'code',
        ]), $this->resource);
    }
}
