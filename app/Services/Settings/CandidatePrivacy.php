<?php

namespace App\Services\Settings;

use App\Models\Companies\Company;
use App\Models\Users\User;
use App\Models\Settings\UserSetting;
use App\Rules\CandidateProfiles\ProfileSchema;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use SanderMuller\FluentValidation\FluentRule;

final class CandidatePrivacy
{
    private const DEFAULTS = [
        'profile_audience' => 'employers',
        'hidden_company_ids' => [],
        'visible_contacts' => [],
        'show_work_history' => true,
        'recommendations_enabled' => true,
    ];

    public static function read(User $user): array
    {
        $base = Arr::only(UserSetting::resolve($user), ['profile_visibility', 'show_contact_to_employers']);
        $extended = array_replace(self::DEFAULTS, Arr::only($user->settings?->data ?? [], array_keys(self::DEFAULTS)));

        if (! $base['profile_visibility']) {
            $extended['profile_audience'] = 'private';
        }

        if ($extended['hidden_company_ids'] !== []) {
            $extended['hidden_company_ids'] = Company::query()->whereKey($extended['hidden_company_ids'])->orderBy('id')->pluck('id')->all();
        }

        return [...$base, ...$extended];
    }

    public static function rules(): array
    {
        return [
            'profile_audience' => FluentRule::field()->sometimes()->in(['employers', 'public', 'verified', 'applied', 'private']),
            'hidden_company_ids' => FluentRule::array()->sometimes()->max(200)
                ->each(FluentRule::integer()->required()->distinct()->exists('companies', 'id')),
            'show_contact_to_employers' => FluentRule::boolean()->sometimes(),
            'visible_contacts' => FluentRule::array()->sometimes()->max(8)
                ->each(FluentRule::string()->required()->distinct()->in(ProfileSchema::CONTACTS)),
            'show_work_history' => FluentRule::boolean()->sometimes(),
            'recommendations_enabled' => FluentRule::boolean()->sometimes(),
        ];
    }

    public static function update(User $user, array $data): array
    {
        if (isset($data['profile_audience'])) {
            $data['profile_visibility'] = $data['profile_audience'] !== 'private';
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

        DB::transaction(function () use ($user, $data) {
            $settings = $user->settings()->firstOrNew();
            $settings->data = array_replace($settings->data ?? [], $data);
            $settings->save();
            $user->setRelation('settings', $settings);
        }, attempts: 3);

        return self::read($user);
    }
}
