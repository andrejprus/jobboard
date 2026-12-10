<?php

namespace App\Http\Controllers\Localization\Admin;

use App\Actions\Localization\SaveTranslatorGrant;
use App\Http\Requests\Localization\SaveTranslatorGrantRequest;
use App\Http\Resources\Localization\TranslatorGrantResource;
use App\Models\Users\User;

final class TranslatorGrantController
{
    public function update(SaveTranslatorGrantRequest $request, User $user, SaveTranslatorGrant $save): TranslatorGrantResource
    {
        return new TranslatorGrantResource($save->handle($user, $request->validated('locales'), $request->validated('domains')));
    }
}
