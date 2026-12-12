<?php

namespace App\Models\Resumes;

use App\Enums\Notifications\CandidateActivityKind;
use App\Enums\Resumes\ResumeFormat;
use App\Enums\Resumes\ResumeTemplate;
use App\Models\Notifications\CandidateActivityEvent;
use Database\Factories\Resumes\ResumeVersionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property array<string, mixed>|null $content
 * @property ResumeFormat $format
 * @property ResumeTemplate|null $template
 * @property list<array<string,mixed>> $access_history
 */
class ResumeVersion extends Model
{
    /** @use HasFactory<ResumeVersionFactory> */
    use HasFactory;

    protected $fillable = [
        'version', 'path', 'original_name', 'format', 'size_bytes', 'content', 'template', 'language',
    ];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['content' => 'array', 'template' => ResumeTemplate::class, 'format' => ResumeFormat::class];
    }

    /** @return BelongsTo<Resume, $this> */
    public function resume(): BelongsTo
    {
        return $this->belongsTo(Resume::class);
    }

    /** @return HasMany<CandidateActivityEvent, $this> */
    public function resumeAccessEvents(): HasMany
    {
        return $this->hasMany(CandidateActivityEvent::class, 'subject_id')->whereIn('kind', CandidateActivityKind::resumeAccess());
    }

    public function safeFilename(): string
    {
        $name = basename(str_replace('\\', '/', $this->original_name));

        return $name !== '' && ! preg_match('/[\x00-\x1F\x7F]/', $name) ? $name : 'resume.'.$this->format->value;
    }
}
