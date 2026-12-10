<?php

namespace App\Http\Controllers\TranslationManagement;

use App\Actions\TranslationManagement\SaveDictionaryTranslationDraft;
use App\Actions\TranslationManagement\TransitionDictionaryTranslation;
use App\Enums\TranslationManagement\DictionaryTranslationField;
use App\Enums\TranslationManagement\TranslationTransition;
use App\Http\Requests\TranslationManagement\DictionaryTranslationDraftRequest;
use App\Http\Requests\TranslationManagement\DictionaryTranslationListRequest;
use App\Http\Requests\TranslationManagement\DictionaryTranslationTransitionRequest;
use App\Http\Resources\Support\CompactPageCollection;
use App\Http\Resources\TranslationManagement\DictionaryTranslationOptionsResource;
use App\Http\Resources\TranslationManagement\DictionaryTranslationResource;
use App\Http\Resources\TranslationManagement\TranslationEntryResource;
use App\Http\Resources\TranslationManagement\TranslationRevisionResource;
use App\Queries\TranslationManagement\DictionaryTranslationEntries;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class DictionaryTranslationController
{
    public function options(Request $request, DictionaryTranslationEntries $query): JsonResponse
    {
        return $this->respond(new DictionaryTranslationOptionsResource($query->options($request->user())));
    }

    public function index(DictionaryTranslationListRequest $request, string $kind, DictionaryTranslationEntries $query): JsonResponse
    {
        $page = $query->paginate($request->user(), $kind, $request->validated('locale'), $request->validated('q'), $request->pageNumber());

        return $this->respond(new CompactPageCollection($page, DictionaryTranslationResource::class));
    }

    public function history(DictionaryTranslationListRequest $request, string $kind, int $entry, DictionaryTranslationField $field, DictionaryTranslationEntries $query): JsonResponse
    {
        $page = $query->history($request->user(), $request->validated('locale'), $kind, $entry, $field, $request->pageNumber());

        return $this->respond(new CompactPageCollection($page, TranslationRevisionResource::class));
    }

    public function draft(DictionaryTranslationDraftRequest $request, string $kind, int $entry, DictionaryTranslationField $field, SaveDictionaryTranslationDraft $action): JsonResponse
    {
        $record = $action->handle($request->user(), $kind, $entry, $field, $request->validated('locale'), $request->validated('text'),
            $request->safe()->integer('expected_revision'), $request->validated('comment'));

        return $this->respond(new TranslationEntryResource($record));
    }

    public function transition(DictionaryTranslationTransitionRequest $request, string $kind, int $entry, DictionaryTranslationField $field, TranslationTransition $transition, TransitionDictionaryTranslation $action): JsonResponse
    {
        $record = $action->handle($request->user(), $kind, $entry, $field, $request->validated('locale'), $transition,
            $request->safe()->integer('expected_revision'), $request->safe()->nullableInteger('restore_revision'), $request->validated('comment'));

        return $this->respond(new TranslationEntryResource($record));
    }

    private function respond(JsonResource $resource): JsonResponse
    {
        return $resource->response()->header('Cache-Control', 'private, no-store');
    }
}
