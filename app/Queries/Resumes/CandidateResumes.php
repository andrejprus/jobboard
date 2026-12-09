<?php

namespace App\Queries\Resumes;

use App\Models\Resumes\Resume;
use App\Models\Resumes\ResumeVersion;
use App\Models\Users\User;
use App\Services\Notifications\CandidateActivity;
use Illuminate\Database\Eloquent\Collection;

final class CandidateResumes
{
    private const DETAILS = ['versions', 'grants.company:id,name'];

    public function all(User $user): Collection
    {
        $resumes = Resume::query()->where('user_id', $user->id)
            ->with(self::DETAILS)->orderByDesc('is_primary')->latest('updated_at')->orderByDesc('id')->get();
        CandidateActivity::attachResumeHistory($user, $resumes);

        return $resumes;
    }

    public function owned(int $userId, int $id): Resume
    {
        return Resume::query()->where('user_id', $userId)->findOrFail($id);
    }

    public function version(Resume $resume, int $id): ResumeVersion
    {
        return $resume->versions()->findOrFail($id);
    }

    public function withDetails(Resume $resume): Resume
    {
        return $resume->load(self::DETAILS);
    }
}
