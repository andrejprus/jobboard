<?php

namespace App\Http\Controllers\ContentManagement\PublicSite;

use App\Actions\ContentManagement\SubmitContactMessage;
use App\Http\Requests\ContentManagement\SendContactMessageRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

final class ContactMessageController
{
    public function store(SendContactMessageRequest $request, SubmitContactMessage $submit): JsonResponse
    {
        $data = $request->safe();
        $submit->handle($data->string('name')->toString(), $data->string('email')->toString(), $data->string('message')->toString());

        return JsonResource::make(['received' => true])->response()->setStatusCode(201)->header('Cache-Control', 'no-store');
    }
}
