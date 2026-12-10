<?php

namespace App\Http\Controllers\Localization\Admin;

use App\Actions\Localization\ManageLanguages;
use App\Http\Requests\Localization\ImportTranslationRequest;
use App\Http\Requests\Localization\PublicTranslationsRequest;
use App\Http\Requests\Localization\SaveManagedLanguageRequest;
use App\Http\Requests\Localization\ShowTranslationVersionRequest;
use App\Http\Requests\Support\PageRequest;
use App\Http\Resources\Localization\AdminLanguageResource;
use App\Http\Resources\Localization\AdminTranslationsResource;
use App\Http\Resources\Localization\PublicLanguageResource;
use App\Http\Resources\Localization\PublicTranslationsResource;
use App\Http\Resources\Localization\TranslationManifestResource;
use App\Http\Resources\Support\LinkedPageCollection;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class LanguageController
{
    public function index(ManagedLanguage $languages): AnonymousResourceCollection
    {
        return AdminLanguageResource::collection($languages->adminCatalog());
    }

    public function update(SaveManagedLanguageRequest $request, ManageLanguages $languages, string $locale): AdminLanguageResource
    {
        return new AdminLanguageResource($languages->save($locale, $request->validated()));
    }

    public function show(ShowTranslationVersionRequest $request, ManagedLanguage $languages, string $locale): AdminTranslationsResource
    {
        $languages->requireAvailable($locale);

        return new AdminTranslationsResource($languages->version($locale, $request->safe()->nullableInteger('version')));
    }

    public function import(ImportTranslationRequest $request, ManageLanguages $languages, string $locale): AdminTranslationsResource
    {
        $version = $languages->import($request->user(), $locale, $request->validated(), $request->safe()->nullableInteger('version'));

        return new AdminTranslationsResource($version);
    }

    public function publicLanguages(PageRequest $request, ManagedLanguage $languages): LinkedPageCollection
    {
        return new LinkedPageCollection($languages->publicCatalog($request->pageNumber()), PublicLanguageResource::class);
    }

    public function publicTranslations(PublicTranslationsRequest $request, ManagedLanguage $languages, string $locale): JsonResponse
    {
        return (new PublicTranslationsResource($languages->publishedVersion($locale, $request->groups())))
            ->response()->header('Content-Language', $locale);
    }

    public function manifest(PublicTranslationsRequest $request, ManagedLanguage $languages, string $locale): JsonResponse
    {
        return (new TranslationManifestResource($languages->manifest($locale, $request->groups())))
            ->response()->header('Content-Language', $locale);
    }
}
