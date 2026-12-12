<?php

namespace App\Models\Settings;

use App\Support\Settings\Sections\JobDetailSectionLayout;
use Illuminate\Database\Eloquent\Model;

/** @property array<mixed>|null $sections */
final class JobDetailSection extends Model
{
    public const PAGE = 'job-details';

    protected $primaryKey = 'page';

    protected $keyType = 'string';

    public $incrementing = false;

    protected $fillable = ['revision', 'sections'];

    protected function casts(): array
    {
        return ['revision' => 'integer', 'sections' => 'array'];
    }

    public static function installDefault(): void
    {
        $now = now();
        self::query()->insertOrIgnore([
            'page' => self::PAGE,
            'revision' => 0,
            'sections' => json_encode(JobDetailSectionLayout::resolve()->sections, JSON_THROW_ON_ERROR),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function layout(): JobDetailSectionLayout
    {
        $sections = $this->sections;

        return JobDetailSectionLayout::resolve($this->revision, is_array($sections) ? $sections : []);
    }
}
