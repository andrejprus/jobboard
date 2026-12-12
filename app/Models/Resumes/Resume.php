<?php

namespace App\Models\Resumes;

use App\Enums\Resumes\ResumeVisibility;
use App\Models\Users\User;
use Database\Factories\Resumes\ResumeFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property ResumeVisibility $visibility
 */
class Resume extends Model
{
    /** @use HasFactory<ResumeFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'candidate_resumes';

    protected $fillable = ['user_id', 'title', 'language', 'visibility', 'is_primary'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean', 'visibility' => ResumeVisibility::class];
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
}
