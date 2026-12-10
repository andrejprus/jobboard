<?php

namespace App\Http\Controllers\Identity;

use App\Actions\Localization\UpdatePreferredLocale;
use App\Http\Requests\Identity\UpdatePreferredLocaleRequest;
use Illuminate\Http\Response;

final class AccountLanguageController
{
    public function __invoke(UpdatePreferredLocaleRequest $request, UpdatePreferredLocale $update): Response
    {
        $update($request->user(), $request->safe()->string('preferred_locale')->toString());

        return response()->noContent();
    }
}
