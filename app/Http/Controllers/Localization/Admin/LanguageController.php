<?php

namespace App\Http\Controllers\Localization\Admin;

use App\Actions\Localization\ManageLanguages;
use App\Http\Requests\Localization\ImportTranslationRequest;
use App\Http\Requests\Localization\SaveManagedLanguageRequest;
use App\Http\Requests\Localization\ShowTranslationVersionRequest;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Http\JsonResponse;

final class LanguageController
{
    public function index(ManagedLanguage $languages): JsonResponse
    {
        return response()->json(['data' => $languages->adminCatalog()]);
    }

    public function update(SaveManagedLanguageRequest $request, ManageLanguages $languages, string $locale): JsonResponse
    {
        return response()->json(['data' => $languages->save($locale, $request->validated())]);
    }

    public function show(ShowTranslationVersionRequest $request, ManagedLanguage $languages, string $locale): JsonResponse
    {
        $languages->requireAvailable($locale);

        return response()->json(['data' => $languages->version($locale, $request->safe()->nullableInteger('version'))]);
    }

    public function import(ImportTranslationRequest $request, ManageLanguages $languages, string $locale): JsonResponse
    {
        $version = $languages->import($request->user(), $locale, $request->validated(), $request->safe()->nullableInteger('version'));

        return response()->json(['data' => $version]);
    }

    public function publicLanguages(ManagedLanguage $languages): JsonResponse
    {
        return response()->json(['data' => $languages->publicCatalog()]);
    }

    public function publicTranslations(ManagedLanguage $languages, string $locale): JsonResponse
    {
        return response()->json(['data' => $languages->publishedVersion($locale)])->header('Content-Language', $locale);
    }
}
