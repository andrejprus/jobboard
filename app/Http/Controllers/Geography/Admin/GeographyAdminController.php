<?php

namespace App\Http\Controllers\Geography\Admin;

use App\Actions\Geography\WriteGeographyAction;
use App\Http\Requests\Geography\ExportGeographyRequest;
use App\Http\Requests\Geography\StoreGeographyRequest;
use App\Http\Requests\Geography\UpdateGeographyRequest;
use App\Http\Resources\Geography\LocationSearchResource;
use App\Queries\Geography\SearchLocationsQuery;
use App\Services\Geography\GeographyCsv;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class GeographyAdminController
{
    private const KINDS = ['countries' => 'country', 'regions' => 'region', 'cities' => 'city'];

    public function store(StoreGeographyRequest $request, WriteGeographyAction $action, string $kind): JsonResponse
    {
        $record = $action->run(self::KINDS[$kind], null, $request->placeData());

        return (new LocationSearchResource($record, $request->locale()))->response()->setStatusCode(201);
    }

    public function update(UpdateGeographyRequest $request, WriteGeographyAction $action, string $kind, int $entry): LocationSearchResource
    {
        $record = $action->run(self::KINDS[$kind], $entry, $request->placeData());

        return new LocationSearchResource($record, $request->locale());
    }

    public function export(ExportGeographyRequest $request, SearchLocationsQuery $locations, GeographyCsv $csv): StreamedResponse
    {
        $code = $request->validated('country');
        $country = $code === null ? null : $locations->country($code, true);

        return response()->streamDownload(function () use ($country, $csv): void {
            $file = fopen('php://output', 'wb');
            try {
                $csv->write($file, $country);
            } finally {
                fclose($file);
            }
        }, 'jobboard-geography.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
