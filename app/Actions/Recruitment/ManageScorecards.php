<?php

namespace App\Actions\Recruitment;

use App\Models\Applications\Application;
use App\Models\Recruitment\RecruitmentScorecard;
use App\Models\Recruitment\RecruitmentScorecardTemplate;
use App\Queries\Recruitment\Scorecards;
use App\Services\ContentManagement\RichTextDocument;
use App\Services\Notifications\RecruitmentActivity;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final readonly class ManageScorecards
{
    public const COMMENT_LIMIT = 2000;

    public function __construct(private Scorecards $scorecards) {}

    public function createTemplate(RecruitmentScope $scope, array $data): array
    {
        $data['criteria'] = json_encode(array_values($data['criteria']), JSON_THROW_ON_ERROR);
        $id = RecruitmentScorecardTemplate::query()->insertGetId([
            ...$data, 'company_id' => $scope->company->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $this->scorecards->template($this->scorecards->forCompany($scope, $id));
    }

    public function save(RecruitmentScope $scope, Application $record, array $data): array
    {
        $template = $this->scorecards->forCompany($scope, $data['template_id']);
        $criteria = $this->scorecards->template($template)['criteria'];
        $submitted = array_column($data['ratings'], 'criterion');
        if (array_diff($criteria, $submitted) || array_diff($submitted, $criteria)) {
            throw ValidationException::withMessages(['ratings' => __('recruitment_validation.scorecard.ratings')]);
        }
        if ($template->category_id !== null && (int) $template->category_id !== (int) $record->job->category_id) {
            throw ValidationException::withMessages(['template_id' => __('recruitment_validation.scorecard.template_category')]);
        }

        $application = $record->id;
        $key = ['template_id' => $template->id, 'application_id' => $application, 'author_id' => $scope->actor->id];
        $ratings = [];
        foreach ($data['ratings'] as $index => $rating) {
            $ratings[] = RichTextDocument::withPlainFields($rating, ['comment' => self::COMMENT_LIMIT], "ratings.$index.");
        }
        DB::transaction(function () use ($scope, $ratings, $key, $application) {
            RecruitmentScorecard::query()->upsert([[
                ...$key, 'ratings' => json_encode($ratings, JSON_THROW_ON_ERROR),
                'created_at' => now(), 'updated_at' => now(),
            ]], ['application_id', 'template_id', 'author_id'], ['ratings', 'updated_at']);
            RecruitmentActivity::record($scope->company->id, $scope->actor->id, 'scorecard.saved', 'application', $application);
        });

        return $this->scorecards->rows($scope, [$application], $template->id);
    }
}
