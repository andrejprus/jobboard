<?php

namespace App\Http\Controllers\ContentManagement\Admin;

use App\Actions\ContentManagement\ReopenContactMessage;
use App\Actions\ContentManagement\ResolveContactMessage;
use App\Http\Requests\ContentManagement\ListContactMessagesRequest;
use App\Http\Resources\ContentManagement\ContactMessageResource;
use App\Http\Resources\Support\CompactPageCollection;
use App\Models\ContentManagement\ContactMessage;
use App\Queries\ContentManagement\ContactMessages;
use Illuminate\Http\JsonResponse;

final class ContactMessageController
{
    public function index(ListContactMessagesRequest $request, ContactMessages $messages): JsonResponse
    {
        $page = $messages->paginate($request->showsResolved(), $request->pageNumber());

        return (new CompactPageCollection($page, ContactMessageResource::class))->response()->header('Cache-Control', 'private, no-store');
    }

    public function reopen(ContactMessage $contactMessage, ReopenContactMessage $reopen): JsonResponse
    {
        return (new ContactMessageResource($reopen->handle($contactMessage)))->response()->header('Cache-Control', 'private, no-store');
    }

    public function resolve(ContactMessage $contactMessage, ResolveContactMessage $resolve): JsonResponse
    {
        return (new ContactMessageResource($resolve->handle($contactMessage)))->response()->header('Cache-Control', 'private, no-store');
    }
}
