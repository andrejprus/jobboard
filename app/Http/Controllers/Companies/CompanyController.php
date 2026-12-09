<?php

namespace App\Http\Controllers\Companies;

use App\Actions\Companies\CreateCompany;
use App\Actions\Companies\UpdateCompany;
use App\Data\Companies\CompanyData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Companies\StoreCompanyRequest;
use App\Http\Requests\Companies\UpdateCompanyRequest;
use App\Http\Requests\Support\PageRequest;
use App\Http\Resources\Companies\CompanyWriteResource;
use App\Http\Resources\Companies\Public\CompanyPublicResource;
use App\Http\Resources\Companies\Public\LegacyCompanyDetailResource;
use App\Models\Companies\Company;
use App\Queries\Companies\CompanyCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CompanyController extends Controller
{
    public function index(PageRequest $request, CompanyCatalog $catalog): JsonResponse
    {
        return response()->json($catalog->paginate($request->pageNumber())->through(
            fn (Company $company) => (new CompanyPublicResource($company))->resolve($request),
        ));
    }

    public function show(Request $request, string $slug, CompanyCatalog $catalog): JsonResponse
    {
        return response()->json((new LegacyCompanyDetailResource($catalog->legacyDetails($slug)))->resolve($request));
    }

    public function publicIndex(PageRequest $request, CompanyCatalog $catalog): AnonymousResourceCollection
    {
        return CompanyPublicResource::collection($catalog->paginate($request->pageNumber()));
    }

    public function publicShow(PageRequest $request, string $slug, CompanyCatalog $catalog): CompanyPublicResource
    {
        [$company, $jobs] = $catalog->details($slug, $request->pageNumber());

        return (new CompanyPublicResource($company))->additional(['meta' => ['jobs' => [
            'current_page' => $jobs->currentPage(),
            'last_page' => $jobs->lastPage(),
            'per_page' => $jobs->perPage(),
            'total' => $jobs->total(),
        ]]]);
    }

    public function store(StoreCompanyRequest $request, CreateCompany $create): JsonResponse
    {
        $company = $create($request->user(), CompanyData::fromValidated($request->validated()));

        return response()->json((new CompanyWriteResource($company))->resolve($request), 201);
    }

    public function update(UpdateCompanyRequest $request, UpdateCompany $update): JsonResponse
    {
        $company = $update($request->company(), $request->validated());

        return response()->json((new CompanyWriteResource($company))->resolve($request));
    }
}
