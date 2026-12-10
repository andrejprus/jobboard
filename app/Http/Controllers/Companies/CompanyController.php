<?php

namespace App\Http\Controllers\Companies;

use App\Actions\Companies\CreateCompany;
use App\Actions\Companies\UpdateCompany;
use App\Data\Companies\CompanyData;
use App\Http\Controllers\Controller;
use App\Http\Requests\Companies\StoreCompanyRequest;
use App\Http\Requests\Companies\UpdateCompanyRequest;
use App\Http\Requests\Support\PageRequest;
use App\Http\Requests\Companies\PublicCompanyPageRequest;
use App\Http\Resources\Companies\CompanyWriteResource;
use App\Http\Resources\Companies\Public\CompanyListResource;
use App\Http\Resources\Companies\Public\CompanyPublicResource;
use App\Http\Resources\Companies\Public\LegacyCompanyDetailResource;
use App\Http\Resources\Companies\Public\LegacyCompanyPageResource;
use App\Queries\Companies\CompanyCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CompanyController extends Controller
{
    public function index(PageRequest $request, CompanyCatalog $catalog): LegacyCompanyPageResource
    {
        return new LegacyCompanyPageResource($catalog->paginate($request->pageNumber()));
    }

    public function show(string $slug, CompanyCatalog $catalog): LegacyCompanyDetailResource
    {
        return new LegacyCompanyDetailResource($catalog->legacyDetails($slug));
    }

    public function publicIndex(PublicCompanyPageRequest $request, CompanyCatalog $catalog): AnonymousResourceCollection
    {
        return CompanyListResource::collection($catalog->paginate(
            $request->pageNumber(), $request->validated('q'), $request->safe()->nullableInteger('id'),
        )->appends($request->validated()));
    }

    public function publicShow(PageRequest $request, string $slug, CompanyCatalog $catalog): CompanyPublicResource
    {
        [$company, $jobs] = $catalog->details($slug, $request->pageNumber());

        return new CompanyPublicResource($company, $jobs);
    }

    public function store(StoreCompanyRequest $request, CreateCompany $create): JsonResponse
    {
        $company = $create($request->user(), CompanyData::fromValidated($request->profileData()));

        return (new CompanyWriteResource($company))->response()->setStatusCode(201);
    }

    public function update(UpdateCompanyRequest $request, UpdateCompany $update): CompanyWriteResource
    {
        $company = $update($request->company(), $request->validated());

        return new CompanyWriteResource($company);
    }
}
