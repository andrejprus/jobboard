<?php

namespace App\Models\Resumes;

use App\Models\Users\User;
use Database\Factories\Resumes\ResumeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

class Resume extends Model
{
    /** @use HasFactory<ResumeFactory> */
    use HasFactory, SoftDeletes;

    public const ACCEPTED_VISIBILITIES = ['private', 'applications_only', 'discoverable', 'applications', 'shared'];

    public const DISCOVERABLE = ['discoverable', 'shared'];

    protected $table = 'candidate_resumes';

    protected $fillable = ['user_id', 'title', 'language', 'visibility', 'is_primary'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }

    /** @return HasMany<ResumeVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(ResumeVersion::class)->orderByDesc('version');
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasManyThrough<ResumeGrant, ResumeVersion, $this> */
    public function grants(): HasManyThrough
    {
        return $this->hasManyThrough(ResumeGrant::class, ResumeVersion::class, 'resume_id', 'resume_version_id');
    }

    public static function canonicalVisibility(string $value): string
    {
        return match ($value) {
            'applications' => 'applications_only',
            'shared' => 'discoverable',
            default => $value,
        };
    }
}
