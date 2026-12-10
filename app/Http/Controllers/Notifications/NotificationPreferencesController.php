<?php

namespace App\Http\Controllers\Notifications;

use App\Actions\Notifications\UpdateNotificationPreferences;
use App\Http\Requests\Notifications\NotificationPreferencesRequest;
use App\Http\Resources\Notifications\NotificationPreferencesResource;
use App\Services\Notifications\NotificationPreferences;
use Illuminate\Http\Request;

final class NotificationPreferencesController
{
    public function show(Request $request): NotificationPreferencesResource
    {
        return new NotificationPreferencesResource(NotificationPreferences::for($request->user()));
    }

    public function update(NotificationPreferencesRequest $request, UpdateNotificationPreferences $update): NotificationPreferencesResource
    {
        return new NotificationPreferencesResource($update->run($request->user(), $request->validated()));
    }
}
