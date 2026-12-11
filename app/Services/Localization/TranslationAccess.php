<?php

namespace App\Services\Localization;

use App\Enums\Identity\AdminLevel;
use App\Enums\Localization\TranslationPermission;
use App\Models\Localization\TranslatorGrant;
use App\Models\Users\User;

final class TranslationAccess
{
    /** @var array<int, TranslatorGrant|null> */
    private array $grants = [];

    public static function allows(User $actor, string $locale, ?string $domain = null): bool
    {
        if (! $actor->can(TranslationPermission::View->value)) {
            return false;
        }

        if (in_array($actor->admin_level, [AdminLevel::Owner, AdminLevel::TranslationManager], true)) {
            return true;
        }

        $grant = app(self::class)->grant($actor->id);
        if ($grant === null) {
            return false;
        }

        $locales = $grant->locales;
        $domains = $grant->domains;

        return ($locales === [] || in_array($locale, $locales, true))
            && ($domain === null || $domains === [] || in_array($domain, $domains, true));
    }

    public static function assert(User $actor, string $locale, ?string $domain = null): void
    {
        abort_unless(self::allows($actor, $locale, $domain), 403);
    }

    public function clear(): void
    {
        $this->grants = [];
    }

    private function grant(int $userId): ?TranslatorGrant
    {
        if (! array_key_exists($userId, $this->grants)) {
            $this->grants[$userId] = TranslatorGrant::query()->find($userId);
        }

        return $this->grants[$userId];
    }
}
