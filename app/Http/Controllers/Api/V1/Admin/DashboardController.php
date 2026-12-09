<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Requests\Admin\AdminFilters;
use App\Support\Admin\DashboardStatistics;
use App\Support\Admin\ReferenceCatalog;
use App\Support\Admin\SystemHealth;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

final class DashboardController
{
    public function filters(ReferenceCatalog $catalog): JsonResponse
    {
        return response()->json(['data' => [
            'categories' => $catalog->entries('categories')->limit(500)->get()->map(fn ($item) => ['id' => $item->id, 'name' => $item->name]),
            'companies' => DB::table('companies')->orderBy('name')->limit(500)->get(['id', 'name']),
        ]]);
    }

    public function __invoke(AdminFilters $request, DashboardStatistics $statistics, SystemHealth $health): JsonResponse
    {
        $data = $statistics->read($request->validated());

        if ($request->user()->can('admin.technical')) {
            $technical = $health->read($request->validated('period', 'all'));

            $data['technical'] = [
                'database' => $technical['database'],
                'storage' => $technical['storage'],
                'api_requests' => $technical['api']['requests'],
                'error_requests' => $technical['api']['error_requests'],
            ];
        }

        return response()->json(['data' => $data]);
    }
}
