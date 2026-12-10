<?php

namespace App\Http\Controllers\Localization\Admin;

use App\Actions\Localization\DeleteGlossaryTerm;
use App\Actions\Localization\SaveGlossaryTerm;
use App\Enums\TranslationManagement\TranslationDomain;
use App\Http\Requests\Localization\ListTerminologyRequest;
use App\Http\Requests\Localization\SaveTerminologyRequest;
use App\Http\Requests\Localization\SearchTerminologyMemoryRequest;
use App\Http\Resources\Localization\TerminologyGlossaryResource;
use App\Http\Resources\Localization\TerminologyLocaleResource;
use App\Http\Resources\Localization\TerminologyMemoryResource;
use App\Http\Resources\Support\CompactPageCollection;
use App\Models\Localization\GlossaryEntry;
use App\Queries\Localization\TerminologyQuery;
use App\Queries\TranslationManagement\TranslationMemoryQuery;
use App\Services\Localization\TranslationAccess;
use App\Services\TranslationManagement\TranslationCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class TerminologyController
{
    public function languages(Request $request, TerminologyQuery $query): JsonResponse
    {
        return TerminologyLocaleResource::collection($query->languages($request->user()))
            ->response()->header('Cache-Control', 'private, no-store');
    }

    public function glossary(ListTerminologyRequest $request, TerminologyQuery $query, TranslationCatalog $catalog): JsonResponse
    {
        $actor = $request->user();
        $locale = $request->validated('target_locale');
        $sourceKey = $request->validated('source_key');
        $sourceText = null;
        if ($sourceKey !== null) {
            TranslationAccess::assert($actor, $locale);
            $definition = $catalog->definition($sourceKey);
            abort_if($definition === null, 404);
            TranslationAccess::assert($actor, $locale, $definition->domain->value);
            $sourceText = $definition->sourceText;
        }

        $page = $query->glossary(
            $actor,
            $locale,
            $request->validated('source_locale'),
            $request->validated('q'),
            $request->pageNumber(),
            $sourceText,
        );

        return (new CompactPageCollection($page, TerminologyGlossaryResource::class))->response()->header('Cache-Control', 'private, no-store');
    }

    public function store(SaveTerminologyRequest $request, SaveGlossaryTerm $action): JsonResponse
    {
        return (new TerminologyGlossaryResource($action->handle($request->user(), $request->validated())))
            ->response()->header('Cache-Control', 'private, no-store');
    }

    public function update(SaveTerminologyRequest $request, GlossaryEntry $entry, SaveGlossaryTerm $action): JsonResponse
    {
        return (new TerminologyGlossaryResource($action->handle($request->user(), $request->validated(), $entry)))
            ->response()->header('Cache-Control', 'private, no-store');
    }

    public function destroy(Request $request, GlossaryEntry $entry, DeleteGlossaryTerm $action): Response
    {
        $action->handle($request->user(), $entry);

        return response()->noContent()->header('Cache-Control', 'private, no-store');
    }

    public function memory(SearchTerminologyMemoryRequest $request, TranslationMemoryQuery $query): JsonResponse
    {
        $domain = $request->validated('domain');
        $results = $query->search(
            $request->user(),
            $request->validated('target_locale'),
            $request->validated('source_text'),
            $domain === null ? null : TranslationDomain::from($domain),
            $request->safe()->boolean('include_similar'),
        );

        return TerminologyMemoryResource::collection($results)->response()->header('Cache-Control', 'private, no-store');
    }
}
