<?php

namespace App\Services\Jobs;

use App\Models\Companies\Company;
use App\Models\Jobs\JobFormDetails;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Queries\Geography\GeographicReferences;
use App\Queries\Geography\SearchLocationsQuery;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\ContentManagement\RichTextDocument;
use App\Support\Geography\GeographyNames;
use App\Support\Jobs\ScreeningQuestions;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final readonly class JobDrafts
{
    public function __construct(private Company $company, private User $actor) {}

    public function forWrite(): self
    {
        $actor = $this->actor->fresh();
        abort_unless($actor && CompanyAccess::hasAbility($actor, $this->company, CompanyAccess::JOBS_MANAGE), 403);

        return new self($this->company, $actor);
    }

    public function query(): Builder
    {
        return DB::table('job_form_drafts')->where(['company_id' => $this->company->id, 'created_by' => $this->actor->id])
            ->when(CompanyAccess::isAssignedOnly($this->actor, $this->company), fn (Builder $query) => $query
                ->whereIn('job_id', CompanyAccess::assignedJobIds($this->actor, $this->company)));
    }

    public function find(int $id, bool $lock = false): object
    {
        $draft = $this->query()->when($lock, fn ($query) => $query->lockForUpdate())->find($id);
        abort_if(! $draft, 404);

        return $draft;
    }

    public function editableJob(int $id, bool $lock = false): JobListing
    {
        $job = $this->company->jobs()->when($lock, fn ($jobs) => $jobs->lockForUpdate())->findOrFail($id);
        abort_unless(CompanyAccess::allows($this->actor, $this->company, CompanyAccess::JOBS_MANAGE, $id), 404);

        return $job;
    }

    public function create(array $data, ?JobListing $job = null, ?string $clientKey = null, ?JobListing $copy = null): array
    {
        if ($job === null) {
            abort_unless(CompanyAccess::allows($this->actor, $this->company, CompanyAccess::JOBS_MANAGE), 403);
        }
        $query = $this->query();
        if ($job !== null && ($existing = (clone $query)->where(['job_id' => $job->id, 'status' => 'draft'])->first())) {
            self::assertEditorSession($existing, $clientKey);

            return [$existing, false];
        }
        if ($clientKey !== null && ($existing = (clone $query)->where('client_key', $clientKey)->first())) {
            abort_if((int) $existing->job_id !== (int) $job?->id, 409, 'This editor session belongs to another vacancy.');

            return [$existing, false];
        }
        $now = now();
        $new = [
            'company_id' => $this->company->id,
            'created_by' => $this->actor->id,
            'job_id' => $job?->id,
            'copied_from_id' => $copy?->id,
            'source_fingerprint' => $job === null ? null : self::fingerprint($job),
            'client_key' => $clientKey,
            'data' => json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'created_at' => $now,
            'updated_at' => $now,
        ];
        $table = DB::table('job_form_drafts');
        if ($job === null && $clientKey === null) {
            return [$this->find($table->insertGetId($new)), true];
        }

        $inserted = $table->insertOrIgnore($new);
        $draft = $job !== null
            ? (clone $query)->where(['job_id' => $job->id, 'status' => 'draft'])->first()
            : (clone $query)->where('client_key', $clientKey)->first();

        abort_if($draft === null, 409, 'The draft could not be opened.');
        if ($inserted !== 1) {
            self::assertEditorSession($draft, $clientKey);
        }

        return [$draft, $inserted === 1];
    }

    private static function assertEditorSession(object $draft, ?string $clientKey): void
    {
        abort_if($draft->client_key !== $clientKey, 409, 'An editor has already opened a draft for this vacancy. Reload the latest draft.');
    }

    public function save(object $draft, int $revision, array $new): object
    {
        $previous = self::data($draft);
        if (array_key_exists('hiring_process', $new) && ! array_key_exists('hiring_process_document', $new)
            && $new['hiring_process'] !== ($previous['hiring_process'] ?? null)) {
            $new['hiring_process_document'] = null;
        }
        $updated = $this->query()->where(['id' => $draft->id, 'status' => 'draft', 'revision' => $revision])->update([
            'revision' => $revision + 1,
            'data' => json_encode(array_replace($previous, $new), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
        abort_unless($updated === 1, 409, 'This draft changed in another editor. Reload the latest saved version.');

        return $this->find($draft->id);
    }

    public static function data(object $draft): array
    {
        return json_decode($draft->data, true, flags: JSON_THROW_ON_ERROR);
    }

    public static function fingerprint(JobListing $job): string
    {
        return hash('sha256', json_encode([
            Arr::except($job->getRawOriginal(), ['views_count', 'updated_at']),
            JobFormDetails::forJob($job)?->getRawOriginal('data'),
            $job->skills()->orderBy('skills.id')->pluck('skills.id')->all(),
            DB::table('recruitment_job_details')->where('job_id', $job->id)->first(),
        ], JSON_THROW_ON_ERROR));
    }

    public static function fromJob(JobListing $job): array
    {
        $form = JobFormDetails::forJob($job)?->data ?? [];
        $rich = $form['description'] ?? null;
        if ($rich === null || trim(RichTextDocument::plain($rich)) !== trim($job->description)) {
            $rich = RichTextDocument::fromPlainText($job->description);
        }
        $details = DB::table('recruitment_job_details')->where('job_id', $job->id)->first();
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
        $form['conditions'] = [
            ...($form['conditions'] ?? []),
            'application_deadline' => $job->expires_at?->toDateString(),
        ];

        return [
            'language' => 'en', 'work_format' => $criteria['work_format'] ?? 'remote', 'career_level' => 'mid',
            'experience_min' => $criteria['minimum_experience_years'] ?? null,
            'education_level' => $criteria['education_level'] ?? null,
            'languages' => $firstLanguage,
            'required_skill_ids' => $job->skills()->pluck('skills.id')->all(),
            'location' => $location,
            ...$form,
            'title' => $job->title,
            'category_id' => $job->category_id,
            'job_type_id' => $job->job_type_id,
            'priority' => $details->priority ?? ($form['priority'] ?? 'normal'),
            'openings' => $details->openings ?? ($form['openings'] ?? 1),
            'recruiter_id' => $details->assigned_to ?? null,
            'description' => $rich,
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
            'updated_at' => Carbon::parse($draft->updated_at)->toIso8601String(),
            'published_job' => $published?->only(['id', 'slug', 'status']),
        ];
    }
}
