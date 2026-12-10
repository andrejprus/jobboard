<?php

namespace App\Http\Controllers\Identity;

use App\Actions\Identity\PasswordRecovery;
use App\Http\Requests\Identity\RequestPasswordLink;
use App\Http\Requests\Identity\ResetPasswordRequest;
use App\Http\Resources\Support\MessageResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

final class PasswordController
{
    public function requestLink(RequestPasswordLink $request, PasswordRecovery $recovery): JsonResponse
    {
        $recovery->send($request->validated('email'), $request->ip());

        return (new MessageResource(__('identity.reset_link_requested')))->response();
    }

    public function reset(ResetPasswordRequest $request, PasswordRecovery $recovery): JsonResponse
    {
        $updated = $recovery->reset($request->validated(), $request->ip());

        if ($request->hasSession() && $request->user('web')?->is($updated)) {
            Auth::guard('web')->logoutCurrentDevice();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return (new MessageResource(__('identity.password_reset')))->response();
    }
}
