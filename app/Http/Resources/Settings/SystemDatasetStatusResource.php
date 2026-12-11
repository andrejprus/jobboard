<?php

namespace App\Http\Resources\Settings;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class SystemDatasetStatusResource extends JsonResource
{
    private const MISSING_SAMPLE_SIZE = 30;

    public function toArray(Request $request): array
    {
        $datasets = array_map(static function (array $dataset): array {
            $dataset['missing'] = array_slice($dataset['missing'], 0, self::MISSING_SAMPLE_SIZE);

            return $dataset;
        }, $this->resource['datasets']);

        return ['complete' => $this->resource['complete'], 'datasets' => $datasets];
    }
}
