<?php

namespace App\Actions\Localization;

use App\Models\Localization\ManagedLocale;
use App\Models\Users\User;
use Illuminate\Validation\ValidationException;

final class UpdatePreferredLocale
{
    public function __invoke(User $actor, string $locale): void
    {
        $updated = User::query()->whereKey($actor->id)
            ->whereExists(ManagedLocale::query()->whereKey($locale)->where('active', true)->select('code'))
            ->update(['preferred_locale' => $locale]);

        if ($updated === 0) {
            throw ValidationException::withMessages([
                'preferred_locale' => __('validation.exists', ['attribute' => __('validation.attributes.preferred_locale')]),
            ]);
        }
    }
}
