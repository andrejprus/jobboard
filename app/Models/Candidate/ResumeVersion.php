<?php

namespace App\Models\Candidate;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResumeVersion extends Model
{
    protected $fillable = [
        'version', 'path', 'original_name', 'format', 'size_bytes', 'content', 'template',
    ];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['content' => 'array'];
    }

    public function resume(): BelongsTo
    {
        return $this->belongsTo(Resume::class);
    }
    public function safeFilename(): string
    {
        $name = basename(str_replace('\\', '/', $this->original_name));

        return $name !== '' && ! preg_match('/[\x00-\x1F\x7F]/', $name) ? $name : 'resume.'.$this->format;
    }

}
