<?php

namespace App\Queries\Recruitment;

use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class Scorecards
{
    public function templates(RecruitmentScope $scope): Collection
    {
        return DB::table('recruitment_scorecard_templates')->where('company_id', $scope->company->id)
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

    public function forCompany(RecruitmentScope $scope, int $id): object
    {
        $template = DB::table('recruitment_scorecard_templates')->where('company_id', $scope->company->id)->find($id);
        abort_if($template === null, 404);

        return $template;
    }

    public function template(object $row): array
    {
        return ['id' => $row->id, 'name' => $row->name, 'category_id' => $row->category_id, 'criteria' => json_decode($row->criteria, true, flags: JSON_THROW_ON_ERROR)];
    }

    public function rows(RecruitmentScope $scope, array $applicationIds, ?int $templateId = null, bool $includeDocuments = true): array
    {
        return DB::table('recruitment_scorecards as scores')
            ->join('recruitment_scorecard_templates as templates', 'templates.id', '=', 'scores.template_id')
            ->leftJoin('users AS authors', 'authors.id', '=', 'scores.author_id')
            ->where('templates.company_id', $scope->company->id)
            ->whereIn('scores.application_id', $applicationIds)
            ->when(! $scope->can(CompanyAccess::NOTES_VIEW), fn ($query) => $query->where('scores.author_id', $scope->actor->id))
            ->when($templateId !== null, fn ($query) => $query->where('scores.template_id', $templateId))
            ->latest('scores.created_at')->limit(100)
            ->get(['scores.id', 'scores.application_id', 'scores.template_id', 'scores.ratings', 'scores.created_at', 'authors.name AS author', 'templates.name AS template'])
            ->map(function (object $row) use ($includeDocuments): array {
                $ratings = json_decode($row->ratings, true, flags: JSON_THROW_ON_ERROR);
                if (! $includeDocuments) {
                    $ratings = array_map(fn (array $rating) => Arr::except($rating, 'comment_document'), $ratings);
                }

                return [...(array) $row, 'ratings' => $ratings];
            })
            ->all();
    }
}
