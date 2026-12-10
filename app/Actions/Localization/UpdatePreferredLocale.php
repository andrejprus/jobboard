<?php

namespace App\Actions\Localization;

use App\Models\Users\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\ValidationException;

final class UpdatePreferredLocale
{
    public function __invoke(User $actor, string $locale): void
    {
        $updated = User::query()->whereKey($actor->id)
            ->whereExists(fn (Builder $languages) => $languages->selectRaw('1')->from('managed_languages')
                ->where('code', $locale)->where('active', true))
            ->update(['preferred_locale' => $locale]);

        if ($updated === 0) {
            throw ValidationException::withMessages([
                'preferred_locale' => __('validation.exists', ['attribute' => __('validation.attributes.preferred_locale')]),
            ]);
        }
    }
}
