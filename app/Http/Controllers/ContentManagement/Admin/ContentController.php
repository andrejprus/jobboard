<?php

namespace App\Http\Controllers\ContentManagement\Admin;

use App\Actions\ContentManagement\SavePlatformContent;
use App\Http\Requests\ContentManagement\SavePlatformContentRequest;
use App\Http\Requests\ContentManagement\ShowPlatformContentRequest;
use App\Http\Requests\Support\PageRequest;
use App\Http\Resources\ContentManagement\PlatformContentResource;
use App\Queries\ContentManagement\PlatformContent;
use Illuminate\Http\JsonResponse;

final class ContentController
{
    public function index(PageRequest $request, PlatformContent $content): JsonResponse
    {
        $entries = $content->paginate($request->pageNumber());

        return response()->json(['data' => PlatformContentResource::collection($entries->items())->resolve($request), 'meta' => [
            'current_page' => $entries->currentPage(), 'last_page' => $entries->lastPage(), 'total' => $entries->total(),
        ]]);
    }

    public function update(SavePlatformContentRequest $request, string $slug, string $locale, SavePlatformContent $content): PlatformContentResource
    {
        return new PlatformContentResource($content->handle($slug, $locale, $request->contentData()));
    }

    public function publicShow(ShowPlatformContentRequest $request, string $slug, PlatformContent $content): JsonResponse
    {
        $entry = $content->published($slug, $request->validated('locale'));

        return (new PlatformContentResource($entry))->response()->header('Content-Language', $entry->locale);
    }
}
