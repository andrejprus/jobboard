<?php

namespace App\Queries\Resumes;

use App\Models\Notifications\CandidateActivityEvent;
use App\Models\Resumes\Resume;
use App\Models\Resumes\ResumeVersion;
use App\Models\Users\User;
use App\Services\Notifications\CandidateActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;

final class CandidateResumes
{
    private const DETAILS = ['versions', 'grants.company:id,name'];

    /** @return LengthAwarePaginator<int, Resume> */
    public function page(User $user, int $number): LengthAwarePaginator
    {
        $page = $this->timeline($user)->paginate(20, page: $number);
        CandidateActivity::attachResumeHistory($user, $page->getCollection());

        return $page;
    }

    /** @return Builder<Resume> */
    public function timeline(User $user): Builder
    {
        return Resume::query()->where('user_id', $user->id)
            ->with(self::DETAILS)->orderByDesc('is_primary')->latest('updated_at')->orderByDesc('id');
    }

    /** @return array{count: int, has_version: bool, guidance: list<string>} */
    public function dashboardSummary(User $user): array
    {
        $documents = User::query()->whereKey($user->id)->select('id')->withCount('resumes')
            ->withExists(['resumes as has_primary' => fn (Builder $resumes) => $resumes->where('is_primary', true)])
            ->firstOrFail();
        $latestVersion = ResumeVersion::query()
            ->whereIn('resume_id', Resume::query()->where('user_id', $user->id)->select('id'))
            ->max('created_at');

        $guidance = [];
        if ($latestVersion === null) {
            $guidance[] = 'add_resume';
        } else {
            if (! $documents->getAttribute('has_primary')) {
                $guidance[] = 'choose_default';
            }
            if (Carbon::parse($latestVersion)->isBefore(now()->subMonths(6))) {
                $guidance[] = 'review_version';
            }
            $guidance[] = 'tailor_resume';
        }

        return ['count' => (int) $documents->resumes_count, 'has_version' => $latestVersion !== null, 'guidance' => $guidance];
    }

    public function owned(int $userId, int $id): Resume
    {
        return Resume::query()->where('user_id', $userId)->findOrFail($id);
    }

    public function version(Resume $resume, int $id): ResumeVersion
    {
        return $resume->versions()->findOrFail($id);
    }

    /** @return CursorPaginator<int, CandidateActivityEvent> */
    public function accessHistory(User $user, ResumeVersion $version, ?string $cursor): CursorPaginator
    {
        return CandidateActivity::resumeEvents($user)->where('subject_id', $version->id)
            ->select(['id', 'created_at', 'kind'])->withAggregate('company as name', 'name')
            ->orderByDesc('id')
            ->cursorPaginate(20, cursor: $cursor);
    }

    public function withDetails(Resume $resume): Resume
    {
        return $resume->load(self::DETAILS);
    }
}
