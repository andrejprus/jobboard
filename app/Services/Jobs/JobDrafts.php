<?php

namespace App\Services\Jobs;

use App\Enums\Jobs\JobDraftStatus;
use App\Enums\Jobs\JobPriority;
use App\Enums\Jobs\JobWorkMode;
use App\Exceptions\ApiProblem;
use App\Models\Companies\Company;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobFormDraft;
use App\Models\Jobs\JobListing;
use App\Models\Jobs\RecruitmentJobDetail;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use App\Queries\Geography\GeographicReferences;
use App\Queries\Geography\SearchLocationsQuery;
use App\Rules\Jobs\JobFormValidation;
use App\Rules\Jobs\JobOccupationRules;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\ContentManagement\RichTextDocument;
use App\Support\Geography\GeographyNames;
use App\Support\Jobs\ScreeningQuestions;
use App\Support\SalaryAmounts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class JobDrafts
{
    public function __construct(private Company $company, private User $actor) {}

    public function forWrite(): self
    {
        $actor = $this->actor->fresh();
        $company = Company::query()->lockForUpdate()->findOrFail($this->company->id);
        abort_unless($actor && CompanyAccess::hasAbility($actor, $company, CompanyAccess::JOBS_MANAGE), 403);

        return new self($company, $actor);
    }

    /** @return Builder<JobFormDraft> */
    public function query(): Builder
    {
        return JobFormDraft::query()->where(['company_id' => $this->company->id, 'created_by' => $this->actor->id])
            ->when(CompanyAccess::isAssignedOnly($this->actor, $this->company), fn (Builder $query) => $query
                ->whereIn('job_id', CompanyAccess::assignedJobIds($this->actor, $this->company)));
    }

    public function find(int $id, bool $lock = false): JobFormDraft
    {
        $draft = $this->query()->when($lock, fn ($query) => $query->lockForUpdate())->find($id);
        abort_if(! $draft, 404);

        return $draft;
    }

    public function editableJob(int $id, bool $lock = false, bool $allowArchived = false): JobListing
    {
        $job = $this->company->jobs()->when($lock, fn ($jobs) => $jobs->lockForUpdate())->findOrFail($id);
        abort_unless(Gate::forUser($this->actor)->allows('update', $job), 404);
        ApiProblem::when(! $allowArchived && $job->archived_at !== null, 422, 'jobboard_validation.job_archive_copy');

        return $job;
    }

    public function create(array $data, ?JobListing $job = null, ?string $clientKey = null, ?JobListing $copy = null): array
    {
        if ($job === null) {
            Gate::forUser($this->actor)->authorize('create', [JobListing::class, $this->company]);
        }
        $query = $this->query();
        if ($job !== null && ($existing = (clone $query)->where(['job_id' => $job->id, 'status' => JobDraftStatus::Draft])->first())) {
            self::assertEditorSession($existing, $clientKey);

            return [$existing, false];
        }
        if ($clientKey !== null && ($existing = (clone $query)->where('client_key', $clientKey)->first())) {
            abort_if((int) $existing->job_id !== (int) $job?->id, 409, __('jobs.drafts.wrong_vacancy'));

            return [$existing, false];
        }
        JobFormValidation::assertSkillLists($data);
        $this->assertAvailableOffice($data, ($job ?? $copy)?->company_office_id);
        $now = now();
        $new = [
            'company_id' => $this->company->id,
            'created_by' => $this->actor->id,
            'job_id' => $job?->id,
            'copied_from_id' => $copy?->id,
            'source_fingerprint' => $job === null ? null : self::fingerprint($job),
            'client_key' => $clientKey,
            ...SalaryAmounts::jobForm($data),
            'data' => json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'created_at' => $now,
            'updated_at' => $now,
        ];
        $table = JobFormDraft::query();
        if ($job === null && $clientKey === null) {
            return [$this->find($table->insertGetId($new)), true];
        }

        $inserted = $table->insertOrIgnore($new);
        $draft = $job !== null
            ? (clone $query)->where(['job_id' => $job->id, 'status' => JobDraftStatus::Draft])->first()
            : (clone $query)->where('client_key', $clientKey)->first();

        abort_if($draft === null, 409, __('jobs.drafts.open_failed'));
        if ($inserted !== 1) {
            self::assertEditorSession($draft, $clientKey);
        }

        return [$draft, $inserted === 1];
    }

    private static function assertEditorSession(object $draft, ?string $clientKey): void
    {
        abort_if($draft->client_key !== $clientKey, 409, __('jobs.drafts.already_open'));
    }

    public function save(object $draft, int $revision, array $new): object
    {
        $previous = self::data($draft);
        if (array_key_exists('hiring_process', $new) && ! array_key_exists('hiring_process_document', $new)
            && $new['hiring_process'] !== ($previous['hiring_process'] ?? null)) {
            $new['hiring_process_document'] = null;
        }
        $data = JobOccupationRules::merge($previous, $new);
        JobFormValidation::assertSkillLists($data);
        $this->assertAvailableOffice($new, isset($previous['company_office_id']) ? (int) $previous['company_office_id'] : null);
        $updated = $this->query()->where(['id' => $draft->id, 'status' => JobDraftStatus::Draft, 'revision' => $revision])->update([
            'revision' => $revision + 1,
            ...SalaryAmounts::jobForm($data),
            'data' => json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
        abort_unless($updated === 1, 409, __('jobboard_messages.draft_edit_conflict'));

        return $this->find($draft->id);
    }

    private function assertAvailableOffice(array $form, ?int $previousOffice): void
    {
        if (! JobFormValidation::companyOfficeIsAvailable($form, $this->company, $previousOffice)) {
            throw ValidationException::withMessages(['form.company_office_id' => __('jobboard_validation.active_option')]);
        }
    }

    public static function data(object $draft): array
    {
        return json_decode($draft->data, true, flags: JSON_THROW_ON_ERROR);
    }

    public static function fingerprint(JobListing $job): string
    {
        $skills = $job->skills();
        $skillKey = $skills->getRelated()->getQualifiedKeyName();

        return hash('sha256', json_encode([
            Arr::except($job->getRawOriginal(), ['views_count', 'updated_at', 'matching_salary_max_minor']),
            JobFormDetails::forJob($job)?->getRawOriginal('data'),
            $skills->orderBy($skillKey)->pluck($skillKey)->all(),
            RecruitmentJobDetail::query()->find($job->id)?->getRawOriginal(),
        ], JSON_THROW_ON_ERROR));
    }

    public static function editableFields(JobListing $job): array
    {
        $allowed = JobFormValidation::draftRules()['form']->getChildRules();

        return Arr::only(self::fromJob($job), array_keys($allowed));
    }

    public static function fromJob(JobListing $job): array
    {
        $form = JobFormDetails::forJob($job)->data ?? [];
        $rich = $form['description'] ?? null;
        if ($rich === null || trim(RichTextDocument::plain($rich)) !== trim($job->description)) {
            $rich = RichTextDocument::fromPlainText($job->description);
        }
        $details = RecruitmentJobDetail::query()->find($job->id);
        $criteria = $job->matching_requirements ?? [];
        $country = $job->country !== null ? GeographicReferences::countryByName($job->country) : null;
        $city = null;
        if ($country !== null && $job->city !== null && ! isset($form['location'])) {
            $matches = app(SearchLocationsQuery::class)->available('city')
                ->where('country_id', $country->id)->where('search_name', GeographyNames::normalize($job->city))
                ->limit(2)->get();
            if ($matches->count() === 1) {
                $city = $matches->first();
            }
        }
        $firstLanguage = isset($criteria['language'], $criteria['language_level'])
            ? [['language' => $criteria['language'], 'level' => $criteria['language_level'], 'required' => true]]
            : [];
        $location = [
            'country' => $country?->code,
            'region_id' => $city?->region_id,
            'city_id' => $city?->id,
            'city_name' => $job->city,
        ];
        if (! array_key_exists('expires_on', $form) && ! isset($form['conditions']['application_deadline'])) {
            $form['conditions']['application_deadline'] = $job->expires_at?->toDateString();
        }

        return [
            'language' => 'en', 'work_format' => $criteria['work_format'] ?? JobWorkMode::Remote->referenceCode(), 'career_level' => 'mid',
            'experience_min' => $criteria['minimum_experience_years'] ?? null,
            'education_level' => $criteria['education_level'] ?? null,
            'languages' => $firstLanguage,
            'required_skill_ids' => $job->skills()->pluck((new Skill)->qualifyColumn('id'))->all(),
            'location' => $location,
            ...$form,
            'title' => $job->title,
            'category_id' => $job->category_id,
            'company_office_id' => $job->company_office_id,
            'job_type_id' => $job->job_type_id,
            'priority' => $details?->priority->value ?? ($form['priority'] ?? JobPriority::Normal->value),
            'openings' => $details->openings ?? ($form['openings'] ?? 1),
            'recruiter_id' => $details->assigned_to ?? null,
            'description' => $rich,
            'expires_on' => $job->expires_at?->toDateString(),
            'screening_questions' => ScreeningQuestions::publicDefinition($job->screening_questions ?? []),
        ];
    }

    public static function record(object $draft): array
    {
        $published = $draft->published_job_id === null ? null : JobListing::query()->where('company_id', $draft->company_id)
            ->find($draft->published_job_id, ['id', 'slug', 'status']);

        return [
            'id' => $draft->id,
            'company_id' => $draft->company_id,
            'job_id' => $draft->job_id,
            'copied_from_id' => $draft->copied_from_id,
            'revision' => $draft->revision,
            'status' => $draft->status,
            'form' => self::data($draft),
            'updated_at' => $draft->updated_at,
            'published_job' => $published === null ? null : [
                'id' => $published->id, 'slug' => $published->slug, 'status' => $published->status?->value,
            ],
        ];
    }
}
