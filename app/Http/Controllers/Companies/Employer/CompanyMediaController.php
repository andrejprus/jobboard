<?php

namespace App\Http\Controllers\Companies\Employer;

use App\Actions\Companies\ManageCompanyMedia;
use App\Enums\Companies\CompanyMediaType;
use App\Http\Requests\Companies\CompanyMediaRequest;
use App\Http\Resources\Companies\Employer\CompanyMediaResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

final class CompanyMediaController
{
    public function store(CompanyMediaRequest $request, ManageCompanyMedia $media): JsonResponse
    {
        $scope = $request->scope();
        $item = $media->upload($scope->company, $scope->actor, CompanyMediaType::from($request->validated('type')), $request->validated('image'));

        return (new CompanyMediaResource($item))->response()->setStatusCode(201);
    }

    public function update(CompanyMediaRequest $request, string $file, ManageCompanyMedia $media): CompanyMediaResource
    {
        $scope = $request->scope();

        return new CompanyMediaResource($media->updateMetadata($scope->company, $scope->actor, $file, $request->validated()));
    }

    public function destroy(CompanyMediaRequest $request, string $file, ManageCompanyMedia $media): Response
    {
        $scope = $request->scope();
        $media->remove($scope->company, $scope->actor, $file);

        return response()->noContent();
    }
}
