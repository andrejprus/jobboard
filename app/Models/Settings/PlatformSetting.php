<?php

namespace App\Models\Settings;

use App\Models\Users\User;
use App\Support\Settings\PlatformUiSettings;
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
    public static function resolved(): array
    {
        $stored = Cache::rememberForever(self::CACHE_KEY, fn () => self::query()->pluck('value', 'key')->all());

        return [...self::schema()->resolve($stored), ...PlatformUiSettings::values($stored)];
    }

    /**
     * One setting, or $default for a key the platform does not define.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $settings = self::resolved();

        return array_key_exists($key, $settings) ? $settings[$key] : $default;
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
