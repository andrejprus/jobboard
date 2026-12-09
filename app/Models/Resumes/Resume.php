<?php

namespace App\Models\Resumes;

use Illuminate\Database\Eloquent\Model;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

class Resume extends Model
{
    use SoftDeletes;

    public const ACCEPTED_VISIBILITIES = ['private', 'applications_only', 'discoverable', 'applications', 'shared'];

    public const DISCOVERABLE = ['discoverable', 'shared'];

    protected $table = 'candidate_resumes';

    protected $fillable = ['user_id', 'title', 'language', 'visibility', 'is_primary'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean'];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(ResumeVersion::class)->orderByDesc('version');
    }
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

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
