<?php

namespace App\Http\Controllers\ContentManagement\Admin;

use App\Actions\ContentManagement\SavePlatformContent;
use App\Http\Requests\ContentManagement\SavePlatformContentRequest;
use App\Http\Requests\ContentManagement\SearchPlatformContentRequest;
use App\Http\Requests\ContentManagement\ShowPlatformContentRequest;
use App\Http\Resources\ContentManagement\PlatformContentResource;
use App\Http\Resources\ContentManagement\PublishedPlatformContentResource;
use App\Http\Resources\Support\CompactPageCollection;
use App\Queries\ContentManagement\PlatformContent;
use Illuminate\Http\JsonResponse;

final class ContentController
{
    public function index(SearchPlatformContentRequest $request, PlatformContent $content): CompactPageCollection
    {
        return new CompactPageCollection($content->paginate($request->pageNumber(), $request->validated()), PlatformContentResource::class);
    }

    public function update(SavePlatformContentRequest $request, string $slug, string $locale, SavePlatformContent $content): PlatformContentResource
    {
        return new PlatformContentResource($content->handle($request->user(), $slug, $locale, $request->contentData()));
    }

    public function publicShow(ShowPlatformContentRequest $request, string $slug, PlatformContent $content): JsonResponse
    {
        $entry = $content->published($slug, $request->validated('locale'));

        return (new PublishedPlatformContentResource($entry))->response()->header('Content-Language', $entry->locale);
    }
}
