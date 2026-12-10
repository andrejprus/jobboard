<?php

namespace App\Http\Controllers\ContentManagement\Admin;

use App\Actions\ContentManagement\EditPlatformContentRevision;
use App\Enums\TranslationManagement\TranslationTransition;
use App\Http\Requests\ContentManagement\SavePlatformContentRequest;
use App\Http\Requests\ContentManagement\TransitionPlatformContentRequest;
use App\Http\Requests\Support\PageRequest;
use App\Http\Resources\ContentManagement\PlatformContentRevisionResource;
use App\Http\Resources\Support\CompactPageCollection;
use App\Services\ContentManagement\PlatformContentRevisions;

final class ContentRevisionController
{
    public function index(PageRequest $request, string $slug, string $locale, PlatformContentRevisions $history): CompactPageCollection
    {
        return new CompactPageCollection($history->forLocale($slug, $locale)->latest('version')->paginate(15, page: $request->pageNumber()), PlatformContentRevisionResource::class);
    }

    public function draft(SavePlatformContentRequest $request, string $slug, string $locale, EditPlatformContentRevision $editor): PlatformContentRevisionResource
    {
        $input = $request->contentData();

        return new PlatformContentRevisionResource($editor->save(
            $request->user(), $slug, $locale, $request->safe()->integer('expected_revision'), $input['title'], $input['body'], $input['body_document'],
        ));
    }

    public function transition(TransitionPlatformContentRequest $request, string $slug, string $locale, TranslationTransition $transition, EditPlatformContentRevision $editor): PlatformContentRevisionResource
    {
        return new PlatformContentRevisionResource($editor->transition(
            $request->user(), $slug, $locale, $transition, $request->safe()->integer('expected_revision'), $request->safe()->nullableInteger('restore_revision'),
        ));
    }
}
