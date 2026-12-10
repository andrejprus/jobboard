<?php

namespace App\Actions\Resumes;

use App\Enums\Resumes\ResumeVisibility;
use App\Models\Resumes\Resume;
use Illuminate\Support\Facades\DB;

final class DuplicateResume
{
    public function __invoke(Resume $original): Resume
    {
        return DB::transaction(function () use ($original) {
            $original = Resume::query()->where('user_id', $original->user_id)->lockForUpdate()->findOrFail($original->id);
            $suffix = ' ('.mb_substr(__('jobboard_messages.copy_label'), 0, 25).')';
            $copy = Resume::query()->create([
                'user_id' => $original->user_id,
                'title' => mb_substr($original->title, 0, 150 - mb_strlen($suffix)).$suffix,
                'language' => $original->language,
                'visibility' => ResumeVisibility::Private,
            ]);
            $copy->versions()->create([
                ...$original->versions()->firstOrFail()->only(['path', 'original_name', 'size_bytes', 'format', 'content', 'template', 'language']),
                'version' => 1,
            ]);

            return $copy;
        }, attempts: 3);
    }
}
