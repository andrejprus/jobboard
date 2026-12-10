<?php

namespace App\Queries\Resumes;

use App\Models\Resumes\Resume;
use App\Models\Resumes\ResumeVersion;
use App\Models\Users\User;
use App\Services\Notifications\CandidateActivity;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

final class CandidateResumes
{
    private const DETAILS = ['versions', 'grants.company:id,name'];

    public function page(User $user, int $number): LengthAwarePaginator
    {
        $page = Resume::query()->where('user_id', $user->id)
            ->with(self::DETAILS)->orderByDesc('is_primary')->latest('updated_at')->orderByDesc('id')->paginate(20, page: $number);
        CandidateActivity::attachResumeHistory($user, $page->getCollection());

        return $page;
    }

    /** @return array{count: int, has_version: bool, guidance: list<string>} */
    public function dashboardSummary(User $user): array
    {
        $documents = Resume::query()->where('user_id', $user->id)
            ->selectRaw('COUNT(*) AS total, MAX(is_primary) AS has_primary')->firstOrFail();
        $latestVersion = ResumeVersion::query()
            ->whereIn('resume_id', Resume::query()->where('user_id', $user->id)->select('id'))
            ->max('created_at');

        $guidance = [];
        if ($latestVersion === null) {
            $guidance[] = 'add_resume';
        } else {
            if (! $documents->has_primary) {
                $guidance[] = 'choose_default';
            }
            if (Carbon::parse($latestVersion)->isBefore(now()->subMonths(6))) {
                $guidance[] = 'review_version';
            }
            $guidance[] = 'tailor_resume';
        }

        return ['count' => (int) $documents->total, 'has_version' => $latestVersion !== null, 'guidance' => $guidance];
    }

    public function owned(int $userId, int $id): Resume
    {
        return Resume::query()->where('user_id', $userId)->findOrFail($id);
    }

    public function version(Resume $resume, int $id): ResumeVersion
    {
        return $resume->versions()->findOrFail($id);
    }

    public function accessHistory(User $user, ResumeVersion $version, ?string $cursor): CursorPaginator
    {
        return CandidateActivity::resumeEvents($user)->where('event.subject_id', $version->id)
            ->select(['event.id as id', 'event.created_at', 'event.kind', 'company.name'])
            ->orderByDesc('id')
            ->cursorPaginate(20, cursor: $cursor);
    }

    public function withDetails(Resume $resume): Resume
    {
        return $resume->load(self::DETAILS);
    }
}
