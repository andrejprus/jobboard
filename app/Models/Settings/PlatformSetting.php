<?php

namespace App\Models\Settings;

use App\Models\Users\User;
use App\Support\Settings\JobFieldActions;
use App\Support\Settings\LocaleDateFormats;
use App\Support\Settings\PlatformUiSettings;
use App\Support\Settings\ProfessionalProfileForm;
use App\Support\Settings\PublicHeaderNavigation;
use App\Support\Settings\SettingsSchema;
use Database\Factories\Settings\PlatformSettingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * Platform-wide settings managed by administrators (`admin.settings`). Keys, types and defaults:
 *
 *  registration_enabled          bool    true   new accounts may register
 *  maintenance_banner            ?string null   message shown to every visitor, at most 500 characters
 *  max_active_jobs_per_employer  int     0      active job limit enforced at publication, with 0 meaning unlimited
 *  candidate_headline_max        int     150    maximum length of a new professional headline
 *  candidate_headline_clearable  bool    true   show the clear action in the professional headline field
 *  date_formats                  map     locale-specific numeric date formats used by the interface
 *
 * Public interface preferences are defined in PlatformUiSettings.
 *
 * Values are cached forever and the cache is cleared on every write.
 */
class PlatformSetting extends Model
{
    /** @use HasFactory<PlatformSettingFactory> */
    use HasFactory;

    public const CACHE_KEY = 'platform_settings';

    public const CANDIDATE_HEADLINE_MIN = 20;

    public const CANDIDATE_HEADLINE_MAX = 150;

    private const DEFAULT_CANDIDATE_HEADLINE_CLEARABLE = true;

    protected $fillable = ['key', 'value', 'updated_by'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public static function schema(): SettingsSchema
    {
        return new SettingsSchema([
            'registration_enabled' => ['type' => 'bool', 'default' => true, 'rules' => ['required', 'boolean']],
            'maintenance_banner' => ['type' => 'string', 'default' => null, 'rules' => ['nullable', 'string', 'max:500']],
            'max_active_jobs_per_employer' => ['type' => 'int', 'default' => 0, 'rules' => ['required', 'integer', 'min:0', 'max:10000']],
            'candidate_headline_max' => [
                'type' => 'int',
                'default' => self::CANDIDATE_HEADLINE_MAX,
                'rules' => ['required', 'integer', 'min:'.self::CANDIDATE_HEADLINE_MIN, 'max:'.self::CANDIDATE_HEADLINE_MAX],
            ],
            'candidate_headline_label' => [
                'type' => 'string',
                'default' => ProfessionalProfileForm::DEFAULT_HEADLINE_LABEL,
                'rules' => ['required', 'string', 'in:'.implode(',', array_keys(ProfessionalProfileForm::headlineLabels()))],
            ],
            'candidate_headline_clearable' => [
                'type' => 'bool',
                'default' => self::DEFAULT_CANDIDATE_HEADLINE_CLEARABLE,
                'rules' => ['required', 'boolean'],
            ],
            'candidate_field_actions' => [
                'type' => 'map',
                'default' => ProfessionalProfileForm::actionSettings(),
                'rules' => ['bail', 'present', 'array', ProfessionalProfileForm::validateActionSettings(...)],
            ],
            'job_field_actions' => [
                'type' => 'map',
                'default' => JobFieldActions::settings(),
                'rules' => ['bail', 'present', 'array', JobFieldActions::validate(...)],
            ],
            'public_header_order' => [
                'type' => 'list',
                'default' => PublicHeaderNavigation::codes(),
                'rules' => ['bail', 'required', 'array', PublicHeaderNavigation::validate(...)],
            ],
            'public_header_icons' => [
                'type' => 'map',
                'default' => PublicHeaderNavigation::icons(),
                'rules' => ['bail', 'required', 'array', PublicHeaderNavigation::validateIcons(...)],
            ],
            'public_header_hidden' => [
                'type' => 'list',
                'default' => [],
                'rules' => ['bail', 'present', 'array', PublicHeaderNavigation::validateHidden(...)],
            ],
            'date_formats' => [
                'type' => 'map',
                'default' => LocaleDateFormats::defaults(),
                'rules' => ['bail', 'required', 'array', function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! LocaleDateFormats::validate($value)) {
                        $fail('The selected date formats are invalid.');
                    }
                }],
            ],
            ...PlatformUiSettings::fields(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return self::schema()->defaults();
    }

    /**
     * Every setting: defaults overlaid with the stored values.
     *
     * @return array<string, mixed>
     */
    public static function resolved(bool $fresh = false): array
    {
        $read = static fn (): array => self::query()->pluck('value', 'key')->all();
        $stored = $fresh ? $read() : Cache::rememberForever(self::CACHE_KEY, $read);
        $settings = self::schema()->resolve($stored);
        $settings['public_header_order'] = PublicHeaderNavigation::order($settings['public_header_order']);
        $settings['public_header_icons'] = PublicHeaderNavigation::icons($settings['public_header_icons']);
        $settings['public_header_hidden'] = PublicHeaderNavigation::hidden($settings['public_header_hidden']);
        $settings['date_formats'] = LocaleDateFormats::resolve($settings['date_formats']);
        $settings['candidate_field_actions'] = ProfessionalProfileForm::actionSettings($settings['candidate_field_actions']);
        $settings['job_field_actions'] = JobFieldActions::settings($settings['job_field_actions']);
        $limit = $settings['candidate_headline_max'];
        if (! is_int($limit) || $limit < self::CANDIDATE_HEADLINE_MIN || $limit > self::CANDIDATE_HEADLINE_MAX) {
            $settings['candidate_headline_max'] = self::CANDIDATE_HEADLINE_MAX;
        }
        $label = $settings['candidate_headline_label'];
        if (! is_string($label) || ! isset(ProfessionalProfileForm::headlineLabels()[$label])) {
            $settings['candidate_headline_label'] = ProfessionalProfileForm::DEFAULT_HEADLINE_LABEL;
        }
        if (! is_bool($settings['candidate_headline_clearable'])) {
            $settings['candidate_headline_clearable'] = self::DEFAULT_CANDIDATE_HEADLINE_CLEARABLE;
        }

        return [...$settings, ...PlatformUiSettings::values($stored)];
    }

    public static function revision(array $settings): string
    {
        ksort($settings);

        return hash('sha256', json_encode($settings, JSON_THROW_ON_ERROR));
    }

    /**
     * One setting, or $default for a key the platform does not define.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $settings = self::resolved();

        return array_key_exists($key, $settings) ? $settings[$key] : $default;
    }

    public static function candidateHeadlineMax(): int
    {
        return (int) self::get('candidate_headline_max');
    }

    /** @return array{field_limits: array{headline: int}, professional_form: array{code: string, version: int, fields: list<array<string, mixed>>}} */
    public static function candidateProfileConfiguration(): array
    {
        $settings = self::resolved();
        $limit = $settings['candidate_headline_max'];

        return [
            'field_limits' => ['headline' => $limit],
            'professional_form' => ProfessionalProfileForm::configuration(
                $settings['candidate_headline_label'],
                $limit,
                $settings['candidate_headline_clearable'],
                $settings['candidate_field_actions'],
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $defaults
     */
    public static function installDefaults(array $defaults): void
    {
        $now = now();
        $rows = [];
        foreach ($defaults as $key => $value) {
            $rows[] = [
                'key' => $key,
                'value' => json_encode($value, JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        self::query()->insertOrIgnore($rows);
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Validate and store one setting.
     *
     * @throws \InvalidArgumentException for an unknown key
     * @throws ValidationException for an invalid value
     */
    public static function set(string $key, mixed $value, ?User $by = null): void
    {
        if (! self::schema()->has($key)) {
            throw new \InvalidArgumentException("Unknown platform setting [{$key}].");
        }

        $normalized = self::schema()->validate([$key => $value])[$key];

        self::updateOrCreate(['key' => $key], ['value' => $normalized, 'updated_by' => $by?->getKey()]);
        Cache::forget(self::CACHE_KEY);
    }
}
