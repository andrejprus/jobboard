<?php

namespace App\Actions\Resumes;

use App\Data\Resumes\ResumeDocumentData;
use App\Models\Resumes\Resume;
use App\Models\Users\User;
use App\Services\Resumes\ResumeVersionWriter;

final class AddResumeVersion
{
    public function __construct(private readonly ResumeVersionWriter $versions) {}

    public function __invoke(User $candidate, Resume $resume, ResumeDocumentData $document, ?string $retryKey = null): Resume
    {
        abort_unless($candidate->isSeeker() && ! $candidate->isBlocked(), 403);
        abort_unless($candidate->id === $resume->user_id, 404);

        return $this->versions->write($candidate->id, $document, $resume->language,
            fn () => Resume::query()->where('user_id', $candidate->id)->lockForUpdate()->findOrFail($resume->id),
            $retryKey,
            $resume->id,
        );
    }
}
