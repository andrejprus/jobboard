<?php

namespace App\Models\Settings;

use App\Enums\Identity\Cabinet;
use App\Enums\Jobs\JobStatus;
use App\Enums\Notifications\DigestFrequency;
use App\Models\Users\User;
use App\Support\Settings\SettingsSchema;
use Database\Factories\Settings\UserSettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The personal settings of one account (`user_settings.data`). The keys depend on the cabinet:
 *
 *  candidate: notify_application_updates, notify_messages, profile_visibility (visible to employers in the
 *             candidate search), show_contact_to_employers (e-mail visible to every employer)
 *  employer:  notify_new_applications, notify_messages, digest (off|daily|weekly),
 *             default_job_visibility (the status new jobs start with: active|closed)
 *  admin:     none
 *
 * Unknown keys are never stored; a missing key reads as its default.
 *
 * @property array<string, mixed> $data
 */
class UserSetting extends Model
{
    /** @use HasFactory<UserSettingFactory> */
    use HasFactory;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function schema(Cabinet $cabinet): SettingsSchema
    {
        return new SettingsSchema(match ($cabinet) {
            Cabinet::Candidate => [
                'notify_application_updates' => ['type' => 'bool', 'default' => true, 'rules' => ['boolean']],
                'notify_messages' => ['type' => 'bool', 'default' => true, 'rules' => ['boolean']],
                'profile_visibility' => ['type' => 'bool', 'default' => true, 'rules' => ['boolean']],
                'show_contact_to_employers' => ['type' => 'bool', 'default' => false, 'rules' => ['boolean']],
            ],
            Cabinet::Employer => [
                'notify_new_applications' => ['type' => 'bool', 'default' => true, 'rules' => ['boolean']],
                'notify_messages' => ['type' => 'bool', 'default' => true, 'rules' => ['boolean']],
                'digest' => ['type' => 'string', 'default' => DigestFrequency::Off->value, 'rules' => ['string', Rule::enum(DigestFrequency::class)]],
                'default_job_visibility' => ['type' => 'string', 'default' => JobStatus::Active->value, 'rules' => ['string', Rule::enum(JobStatus::class)]],
            ],
            Cabinet::Admin => [],
        });
    }

    /**
     * The user's settings: defaults overlaid with the stored values (no row yet reads as all defaults).
     *
     * @return array<string, mixed>
     */
    public static function resolve(User $user): array
    {
        $cabinet = Cabinet::tryFrom($user->cabinet());

        return $cabinet === null
            ? []
            : self::schema($cabinet)->resolve($user->settings->data ?? []);
    }

    /**
     * Validate $values against the user's cabinet schema, merge them into the stored settings and return the
     * resolved settings. Unknown keys are ignored.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public static function store(User $user, array $values): array
    {
        $cabinet = Cabinet::from($user->cabinet());
        $changes = self::schema($cabinet)->validate($values);

        $setting = $user->settings()->firstOrNew();
        $setting->data = [...($setting->data ?? []), ...$changes];
        $setting->save();
        $user->setRelation('settings', $setting);

        return self::resolve($user);
    }
}
