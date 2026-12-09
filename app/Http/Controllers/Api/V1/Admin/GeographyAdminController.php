<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Requests\Geography\ExportGeographyRequest;
use App\Http\Requests\Geography\SaveGeographyRequest;
use App\Http\Resources\Geography\LocationSearchResource;
use App\Support\Geography\SearchLocationsQuery;
use App\Support\Geography\WriteGeographyAction;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class GeographyAdminController
{
    private const KINDS = ['countries' => 'country', 'regions' => 'region', 'cities' => 'city'];

    public function write(SaveGeographyRequest $request, WriteGeographyAction $action, string $kind, ?int $entry = null): JsonResponse
    {
        $record = $action->run(self::KINDS[$kind], $entry, $request->validated());

        return (new LocationSearchResource($record))->response()->setStatusCode($entry === null ? 201 : 200);
    }

    public function export(ExportGeographyRequest $request, SearchLocationsQuery $locations): StreamedResponse
    {
        $code = $request->validated('country');
        $country = $code === null ? null : $locations->country($code, true);

        return response()->streamDownload(function () use ($country): void {
            $file = fopen('php://output', 'wb');
            fputcsv($file, ['kind', 'id', 'country_code', 'region_code', 'name', 'native_name', 'type', 'is_active', 'source', 'external_id'], escape: '');
            foreach (SearchLocationsQuery::MODELS as $kind => $model) {
                $query = $model::query();
                if ($kind !== 'country') {
                    $query->with('country');
                }
                if ($kind === 'city') {
                    $query->with('region');
                }
                if ($country !== null) {
                    $query->where($kind === 'country' ? 'id' : 'country_id', $country->id);
                }
                foreach ($query->lazyById(500) as $place) {
                    $row = [
                        $kind, $place->id, $kind === 'country' ? $place->code : $place->country->code,
                        $kind === 'region' ? $place->code : ($kind === 'city' ? $place->region?->code : null),
                        $place->name, $place->native_name, $place->type, (int) $place->is_active, $place->source, $place->external_id,
                    ];
                    fputcsv($file, array_map(fn ($value) => is_string($value) && preg_match('/^[\s]*[=+@-]/u', $value)
                        ? "'".$value : $value, $row), escape: '');
                }
            }
            fclose($file);
        }, 'jobboard-geography.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
