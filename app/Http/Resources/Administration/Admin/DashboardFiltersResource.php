<?php

namespace App\Http\Resources\Administration\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class DashboardFiltersResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'categories' => $this->options($this->resource['categories']),
            'companies' => $this->options($this->resource['companies']),
        ];
    }

    private function options(iterable $records): array
    {
        return collect($records)->map(fn ($record) => [
            'id' => data_get($record, 'id'),
            'name' => data_get($record, 'name'),
        ])->all();
    }
}
