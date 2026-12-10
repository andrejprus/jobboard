<?php

namespace App\Actions\Resumes;

use App\Data\Resumes\ResumeDocumentData;
use App\Data\Resumes\ResumeUploadData;
use App\Models\Resumes\Resume;
use App\Models\Users\User;
use App\Services\Resumes\ResumeVersionWriter;

final class UploadResume
{
    public function __construct(private readonly ResumeVersionWriter $versions) {}

    public function __invoke(User $candidate, ResumeUploadData $data, ResumeDocumentData $document, ?string $retryKey = null): Resume
    {
        abort_unless($candidate->isSeeker() && ! $candidate->isBlocked(), 403);
        $attributes = $data->attributes();

        return $this->versions->write($candidate->id, $document, $data->language, function () use ($candidate, $data, $attributes) {
            $resumes = Resume::query()->where('user_id', $candidate->id);
            if ($data->makeDefault) {
                (clone $resumes)->where('is_primary', true)->update(['is_primary' => false]);
            }

            return Resume::query()->create([
                ...$attributes,
                'user_id' => $candidate->id,
                'is_primary' => $data->makeDefault || ! $resumes->exists(),
            ]);
        }, $retryKey, metadata: $attributes);
    }
}
