<?php

namespace App\Services\Settings;

use App\Enums\Settings\ProfileAudience;
use App\Models\Companies\Company;
use App\Models\Settings\UserSetting;
use App\Models\Users\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use SanderMuller\FluentValidation\FluentRule;

final class CandidatePrivacy
{
    public const CONTACTS = ['phone', 'website', 'portfolio', 'github', 'gitlab', 'linkedin', 'behance', 'dribbble', 'other_links'];

    private const DEFAULTS = [
        'profile_audience' => ProfileAudience::LegacyEmployers->value,
        'hidden_company_ids' => [],
        'visible_contacts' => [],
        'show_work_history' => true,
        'recommendations_enabled' => true,
        'field_visibility' => [],
    ];

    public static function read(User $user): array
    {
        $base = Arr::only(UserSetting::resolve($user), ['profile_visibility', 'show_contact_to_employers']);
        $extended = array_replace(self::DEFAULTS, Arr::only($user->settings?->data ?? [], array_keys(self::DEFAULTS)));

        if (! $base['profile_visibility']) {
            $extended['profile_audience'] = ProfileAudience::Private->value;
        }

        if ($extended['hidden_company_ids'] !== []) {
            $extended['hidden_company_ids'] = Company::query()->whereKey($extended['hidden_company_ids'])->orderBy('id')->pluck('id')->all();
        }

        $extended['field_visibility'] = array_replace(
            array_fill_keys(CandidateVisibility::FIELDS, ProfileAudience::Inherit->value),
            Arr::only($extended['field_visibility'], CandidateVisibility::FIELDS),
        );

        return [
            ...$base, ...$extended,
            'marketing_opt_in' => (bool) $user->marketing_opt_in,
            'marketing_consent_changed_at' => $user->settings?->data['marketing_consent_changed_at'] ?? null,
            'terms_accepted_at' => $user->terms_accepted_at?->toIso8601String(),
        ];
    }

    public static function rules(): array
    {
        return [
            'profile_audience' => FluentRule::enum(ProfileAudience::class, fn ($rule) => $rule->except([ProfileAudience::Inherit]))->sometimes(),
            'hidden_company_ids' => FluentRule::array()->sometimes()->max(200)
                ->each(FluentRule::integer()->required()->distinct()->exists(Company::class, 'id')),
            'show_contact_to_employers' => FluentRule::boolean()->sometimes(),
            'visible_contacts' => FluentRule::array()->sometimes()->max(8)
                ->each(FluentRule::string()->required()->distinct()->in(self::CONTACTS)),
            'show_work_history' => FluentRule::boolean()->sometimes(),
            'recommendations_enabled' => FluentRule::boolean()->sometimes(),
            'marketing_opt_in' => FluentRule::boolean()->sometimes(),
            'field_visibility' => FluentRule::array(CandidateVisibility::FIELDS)->sometimes()->children(
                collect(CandidateVisibility::FIELDS)->mapWithKeys(fn (string $field) => [
                    $field => FluentRule::string()->sometimes()->enum(ProfileAudience::class,
                        fn ($rule) => $rule->only(ProfileAudience::fieldCases($field === 'resume'))),
                ])->all(),
            ),
        ];
    }

    public static function update(User $user, array $data): array
    {
        if (isset($data['profile_audience'])) {
            $data['profile_visibility'] = ProfileAudience::from($data['profile_audience']) !== ProfileAudience::Private;
        }

        if (isset($data['hidden_company_ids'])) {
            $data['hidden_company_ids'] = array_values(array_map(intval(...), $data['hidden_company_ids']));
        }

        if (isset($data['visible_contacts'])) {
            $data['visible_contacts'] = array_values($data['visible_contacts']);
        }

        foreach (['show_contact_to_employers', 'show_work_history', 'recommendations_enabled'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = filter_var($data[$field], FILTER_VALIDATE_BOOL);
            }
        }

        $marketing = array_key_exists('marketing_opt_in', $data) ? filter_var($data['marketing_opt_in'], FILTER_VALIDATE_BOOL) : null;
        unset($data['marketing_opt_in']);

        DB::transaction(function () use ($user, $data, $marketing) {
            $account = User::query()->lockForUpdate()->findOrFail($user->id);
            $settings = $account->settings()->firstOrNew();
            $current = $settings->data ?? [];
            if (isset($data['field_visibility'])) {
                $data['field_visibility'] = array_replace($current['field_visibility'] ?? [], $data['field_visibility']);
            }
            if ($marketing !== null && $marketing !== (bool) $account->marketing_opt_in) {
                $account->forceFill(['marketing_opt_in' => $marketing])->save();
                $data['marketing_consent_changed_at'] = now()->toIso8601String();
            }
            $settings->data = array_replace($current, $data);
            $settings->save();
            $user->marketing_opt_in = $account->marketing_opt_in;
            $user->setRelation('settings', $settings);
        }, attempts: 3);

        return self::read($user);
    }
}
