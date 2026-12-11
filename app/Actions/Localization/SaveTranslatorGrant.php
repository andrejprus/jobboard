<?php

namespace App\Actions\Localization;

use App\Enums\Identity\AdminLevel;
use App\Models\Localization\TranslatorGrant;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class SaveTranslatorGrant
{
    public function __construct(private AuditLogger $audit) {}

    /** @param list<string> $locales @param list<string> $domains */
    public function handle(User $translator, array $locales, array $domains): array
    {
        return DB::transaction(function () use ($translator, $locales, $domains): array {
            $account = User::query()->lockForUpdate()->findOrFail($translator->id);
            if (! $account->is_admin || ! in_array($account->admin_level, [AdminLevel::Translator, AdminLevel::TranslationReviewer], true)) {
                throw ValidationException::withMessages(['user' => [__('translations.errors.invalid_translator')]]);
            }

            TranslatorGrant::query()->upsert([[
                'user_id' => $account->id,
                'locales' => json_encode($locales, JSON_THROW_ON_ERROR),
                'domains' => json_encode($domains, JSON_THROW_ON_ERROR),
                'created_at' => now(),
                'updated_at' => now(),
            ]], ['user_id'], ['locales', 'domains', 'updated_at']);
            $this->audit->record('translation.access.saved', $account, ['locales' => $locales, 'domains' => $domains]);

            return ['user_id' => $account->id, 'locales' => $locales, 'domains' => $domains];
        }, 3);
    }
}
