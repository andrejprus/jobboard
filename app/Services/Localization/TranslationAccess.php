<?php

namespace App\Services\Localization;

use App\Enums\Identity\AdminLevel;
use App\Enums\Localization\TranslationPermission;
use App\Models\Users\User;
use Illuminate\Support\Facades\DB;

final class TranslationAccess
{
    /** @var array<int, object|null> */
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

        $locales = json_decode($grant->locales, true, flags: JSON_THROW_ON_ERROR);
        $domains = json_decode($grant->domains, true, flags: JSON_THROW_ON_ERROR);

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

    private function grant(int $userId): ?object
    {
        if (! array_key_exists($userId, $this->grants)) {
            $this->grants[$userId] = DB::table('translator_grants')->where('user_id', $userId)->first();
        }

        return $this->grants[$userId];
    }
}
