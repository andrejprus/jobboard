<?php

namespace App\Models\Skills;

use Database\Factories\Skills\SkillSynonymFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

final class SkillSynonym extends Model
{
    /** @use HasFactory<SkillSynonymFactory> */
    use HasFactory;

    public const MAXIMUM_LENGTH = 120;

    public const MAXIMUM_PER_SKILL = 30;

    protected $fillable = ['name'];

    /** @return BelongsTo<Skill, $this> */
    public function skill(): BelongsTo
    {
        return $this->belongsTo(Skill::class);
    }

    public static function normalize(string $name): string
    {
        return Str::lower(Str::squish($name));
    }

    protected function setNameAttribute(string $name): void
    {
        $this->attributes['name'] = Str::squish($name);
        $this->attributes['normalized_name'] = self::normalize($name);
    }
}
