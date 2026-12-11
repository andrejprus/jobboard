<?php

namespace App\Queries\Recruitment;

use App\Models\Recruitment\RecruitmentScorecard;
use App\Models\Recruitment\RecruitmentScorecardTemplate;
use App\Models\Users\User;
use App\Queries\Avatars\VisibleAvatar;
use App\Services\Avatars\AvatarUrls;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

final class Scorecards
{
    public function templates(RecruitmentScope $scope): Collection
    {
        return RecruitmentScorecardTemplate::query()->whereBelongsTo($scope->company)
            ->orderBy('name')->limit(100)->get()->map($this->template(...));
    }

    public function forApplication(RecruitmentScope $scope, int $application): array
    {
        $scope->applications(CompanyAccess::SCORECARDS_WRITE)->findOrFail($application);

        return $this->rows($scope, [$application]);
    }

    public function compare(RecruitmentScope $scope, array $applicationIds, int $templateId): array
    {
        $template = $this->forCompany($scope, $templateId);
        if ($scope->applications(CompanyAccess::SCORECARDS_WRITE)->whereKey($applicationIds)->count() !== count($applicationIds)) {
            abort(404);
        }

        return [
            'scores' => $this->rows($scope, $applicationIds, $template->id, includeDocuments: false),
            'template' => $this->template($template),
        ];
    }

    public function forCompany(RecruitmentScope $scope, int $id): RecruitmentScorecardTemplate
    {
        return RecruitmentScorecardTemplate::query()->whereBelongsTo($scope->company)->findOrFail($id);
    }

    public function template(RecruitmentScorecardTemplate $row): array
    {
        return ['id' => $row->id, 'name' => $row->name, 'category_id' => $row->category_id, 'criteria' => json_decode($row->criteria, true, flags: JSON_THROW_ON_ERROR)];
    }

    public function rows(RecruitmentScope $scope, array $applicationIds, ?int $templateId = null, bool $includeDocuments = true): array
    {
        $scores = RecruitmentScorecard::query()->whereRelation('template', 'company_id', $scope->company->id)
            ->whereIn('application_id', $applicationIds)
            ->when(! $scope->can(CompanyAccess::NOTES_VIEW), fn (Builder $query) => $query->whereBelongsTo($scope->actor, 'author'))
            ->when($templateId !== null, fn (Builder $query) => $query->where('template_id', $templateId))
            ->select(['id', 'application_id', 'template_id', 'ratings', 'created_at', 'author_id'])
            ->withAggregate('template as template_name', 'name')->with('author:'.AvatarUrls::CONTACT_COLUMNS)
            ->latest('created_at')->limit(100)->get();
        $visible = VisibleAvatar::candidates($scope->actor, $scope->company)->select((new User)->qualifyColumn('id'));
        $applications = $scope->applications(CompanyAccess::SCORECARDS_WRITE)->with('user:id,name')
            ->withExists(['user as avatar_visible' => static fn (Builder $users) => $users->whereIn((new User)->qualifyColumn('id'), $visible)])
            ->whereKey($scores->pluck('application_id')->unique()->all())->get()->keyBy('id');

        return $scores->map(function (RecruitmentScorecard $row) use ($includeDocuments, $applications, $scope): array {
            $ratings = json_decode($row->ratings, true, flags: JSON_THROW_ON_ERROR);
            if (! $includeDocuments) {
                $ratings = array_map(fn (array $rating) => Arr::except($rating, 'comment_document'), $ratings);
            }

            $application = $applications->get($row->application_id);
            $candidate = $application?->user?->only(['id', 'name']);
            if ($candidate !== null && $application->avatar_visible) {
                $candidate['avatar_url'] = AvatarUrls::companyCandidate($candidate['id'], $scope->company->id);
            }

            return [
                'id' => $row->id, 'application_id' => $row->application_id, 'template_id' => $row->template_id,
                'ratings' => $ratings, 'created_at' => $row->getRawOriginal('created_at'), 'author_id' => $row->author_id,
                'author' => $row->author?->name, 'template' => $row->getAttribute('template_name'), 'candidate' => $candidate,
                'author_avatar_url' => AvatarUrls::contact($row->author),
            ];
        })
            ->all();
    }
}
