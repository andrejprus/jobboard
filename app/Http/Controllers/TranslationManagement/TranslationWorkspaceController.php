<?php

namespace App\Http\Controllers\TranslationManagement;

use App\Actions\TranslationManagement\ImportTranslationDrafts;
use App\Actions\TranslationManagement\SaveTranslationDraft;
use App\Actions\TranslationManagement\TransitionTranslation;
use App\Enums\TranslationManagement\TranslationDomain;
use App\Enums\TranslationManagement\TranslationStatus;
use App\Enums\TranslationManagement\TranslationTransition;
use App\Http\Requests\TranslationManagement\BulkTranslationRequest;
use App\Http\Requests\TranslationManagement\ImportTranslationDraftsRequest;
use App\Http\Requests\TranslationManagement\ListTranslationsRequest;
use App\Http\Requests\TranslationManagement\SaveTranslationDraftRequest;
use App\Http\Requests\TranslationManagement\TransitionTranslationRequest;
use App\Http\Requests\TranslationManagement\TranslationHistoryRequest;
use App\Http\Requests\TranslationManagement\TranslationLocaleRequest;
use App\Http\Requests\TranslationManagement\TranslationOverviewRequest;
use App\Http\Resources\Support\CompactPageCollection;
use App\Http\Resources\TranslationManagement\TranslationEntryResource;
use App\Http\Resources\TranslationManagement\TranslationEnumGroupResource;
use App\Http\Resources\TranslationManagement\TranslationExportResource;
use App\Http\Resources\TranslationManagement\TranslationImportResource;
use App\Http\Resources\TranslationManagement\TranslationOverviewResource;
use App\Http\Resources\TranslationManagement\TranslationRevisionResource;
use App\Queries\TranslationManagement\TranslationEntries;
use App\Queries\TranslationManagement\TranslationEnumGroups;
use Illuminate\Http\JsonResponse;

final class TranslationWorkspaceController
{
    public function index(ListTranslationsRequest $request, TranslationEntries $entries): JsonResponse
    {
        $domain = $request->validated('domain');
        $status = $request->validated('status');
        $page = $entries->page(
            $request->user(),
            $request->validated('locale'),
            $request->validated('q'),
            $domain === null ? null : TranslationDomain::from($domain),
            $request->validated('group'),
            $status === null ? null : TranslationStatus::from($status),
            $request->safe()->integer('per_page', 25),
            $request->pageNumber(),
        );

        return (new CompactPageCollection($page, TranslationEntryResource::class))->response()->header('Cache-Control', 'private, no-store');
    }

    public function overview(TranslationOverviewRequest $request, TranslationEntries $entries): JsonResponse
    {
        return (new TranslationOverviewResource($entries->overview($request->user(), $request->validated('locale'))))
            ->response()->header('Cache-Control', 'private, no-store');
    }

    public function history(TranslationHistoryRequest $request, TranslationEntries $entries): JsonResponse
    {
        $page = $entries->history($request->user(), $request->validated('locale'), $request->validated('key'), $request->pageNumber());

        return (new CompactPageCollection($page, TranslationRevisionResource::class))->response()->header('Cache-Control', 'private, no-store');
    }

    public function draft(SaveTranslationDraftRequest $request, SaveTranslationDraft $draft): JsonResponse
    {
        return (new TranslationRevisionResource($draft->handle($request->user(), $request->payload())))
            ->response()->setStatusCode(200)->header('Cache-Control', 'private, no-store');
    }

    public function transition(TransitionTranslationRequest $request, TranslationTransition $transition, TransitionTranslation $action): JsonResponse
    {
        return (new TranslationRevisionResource($action->handle($request->user(), $request->payload())))
            ->response()->setStatusCode(200)->header('Cache-Control', 'private, no-store');
    }

    public function import(ImportTranslationDraftsRequest $request, ImportTranslationDrafts $import): JsonResponse
    {
        return (new TranslationImportResource($import->handle($request->user(), $request->payload())))
            ->response()->header('Cache-Control', 'private, no-store');
    }

    public function bulk(BulkTranslationRequest $request, TransitionTranslation $action): JsonResponse
    {
        $data = $request->payload();

        return TranslationRevisionResource::collection($action->many($request->user(), $data->locale, $data->transition, $data->items))
            ->response()->header('Cache-Control', 'private, no-store');
    }

    public function export(TranslationLocaleRequest $request, TranslationEntries $entries): JsonResponse
    {
        return (new TranslationExportResource($entries->export($request->user(), $request->validated('locale'))))
            ->response()->header('Cache-Control', 'private, no-store');
    }

    public function enumGroups(TranslationLocaleRequest $request, TranslationEnumGroups $groups): JsonResponse
    {
        return TranslationEnumGroupResource::collection($groups->index($request->user(), $request->validated('locale')))
            ->response()->header('Cache-Control', 'private, no-store');
    }

    public function enumGroup(TranslationLocaleRequest $request, string $group, TranslationEnumGroups $groups): JsonResponse
    {
        return (new TranslationEnumGroupResource($groups->show($request->user(), $request->validated('locale'), $group)))
            ->response()->header('Cache-Control', 'private, no-store');
    }
}
