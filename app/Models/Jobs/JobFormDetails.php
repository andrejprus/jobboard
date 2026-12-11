<?php

namespace App\Models\Jobs;

use App\Enums\JobCategories\ReferenceKind;
use App\Enums\Jobs\ApplicationMethod;
use App\Enums\Jobs\JobContactVisibility;
use App\Models\JobCategories\ReferenceEntry;
use App\Observers\Seo\JobFormIndexingObserver;
use App\Services\ContentManagement\RichTextDocument;
use App\Support\Jobs\ApplicationDeadline;
use App\Support\SalaryAmounts;
use Database\Factories\Jobs\JobFormDetailsFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Arr;

/** @property array<string, mixed> $data */
#[ObservedBy(JobFormIndexingObserver::class)]
class JobFormDetails extends Model
{
    /** @use HasFactory<JobFormDetailsFactory> */
    use HasFactory;

    protected $primaryKey = 'job_id';

    public $incrementing = false;

    protected $fillable = ['job_id', 'data'];

    protected $hidden = ['salary_min_minor', 'salary_max_minor', 'application_deadline_micros', 'preference_latitude', 'preference_longitude', 'profession_id'];

    protected function casts(): array
    {
        return [
            'data' => 'array', 'salary_min_minor' => 'integer', 'salary_max_minor' => 'integer', 'application_deadline_micros' => 'integer',
            'preference_latitude' => 'double', 'preference_longitude' => 'double',
        ];
    }

    protected static function booted(): void
    {
        static::saving(static function (self $model): void {
            if ($model->isDirty('data')) {
                $model->forceFill(SalaryAmounts::jobForm($model->data ?? []));
                $model->setAttribute('application_deadline_micros', ApplicationDeadline::filterTimestamp(
                    $model->data['conditions']['application_deadline'] ?? null,
                ));
                [$latitude, $longitude] = self::coordinatePair(
                    $model->data['location']['latitude'] ?? null,
                    $model->data['location']['longitude'] ?? null,
                ) ?? [null, null];
                $model->forceFill(['preference_latitude' => $latitude, 'preference_longitude' => $longitude]);
            }
        });
    }

    /** @return array{float, float}|null */
    public static function coordinatePair(mixed $latitude, mixed $longitude): ?array
    {
        if (! is_numeric($latitude) || ! is_numeric($longitude) || abs((float) $latitude) > 90 || abs((float) $longitude) > 180) {
            return null;
        }

        return [(float) $latitude, (float) $longitude];
    }

    /** @return BelongsTo<JobListing, $this> */
    public function job(): BelongsTo
    {
        return $this->belongsTo(JobListing::class);
    }

    /** @return BelongsTo<JobFormDepartment, $this> */
    public function editorDepartment(): BelongsTo
    {
        return $this->belongsTo(JobFormDepartment::class, 'editor_department_id');
    }

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function profession(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class)->where('kind', ReferenceKind::Professions);
    }

    private const CARD_FIELDS = [
        'summary' => 'summary',
        'work_format' => 'work_format',
        'career_level' => 'career_level',
        'required_skill_ids' => 'required_skill_ids',
        'salary' => 'salary',
        'application_deadline' => 'conditions->application_deadline',
        'application_method' => 'application->method',
        'external_application_url' => 'application->external_url',
    ];

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function experienceLevel(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class, 'card_career_level', 'code')
            ->where('kind', ReferenceKind::ExperienceLevels);
    }

    /** @param Builder<self> $query */
    public function scopeCardFields(Builder $query): void
    {
        $columns = ['job_id', 'salary_min_minor', 'salary_max_minor'];
        foreach (self::CARD_FIELDS as $attribute => $path) {
            $columns[] = 'data->'.$path.' as card_'.$attribute;
        }

        $query->select($columns)->withCasts(['card_salary' => 'array', 'card_required_skill_ids' => 'array'])
            ->with('experienceLevel:id,code,name,labels');
    }

    public function cardData(): array
    {
        if (! array_key_exists('card_summary', $this->getAttributes())) {
            return $this->data ?? [];
        }

        $data = [];
        foreach (self::CARD_FIELDS as $attribute => $path) {
            $data[$attribute] = $this->getAttribute('card_'.$attribute);
        }

        return $data;
    }

    public static function forJob(JobListing $job): ?self
    {
        if ($job->relationLoaded('jobFormDetails')) {
            return $job->getRelation('jobFormDetails');
        }

        return self::query()->find($job->id);
    }

    public static function publicFor(JobListing $job): ?array
    {
        return self::forJob($job)?->publicProjection($job->description);
    }

    public function publicProjection(?string $description = null): array
    {
        $data = $this->data;
        if ($description !== null && isset($data['description'])
            && trim(RichTextDocument::plain($data['description'])) !== trim($description)) {
            unset($data['description']);
        }
        $salary = ! empty($data['salary']['visible'])
            ? Arr::only($data['salary'], ['min', 'max', 'currency', 'period', 'basis', 'negotiable'])
            : null;
        $application = Arr::only($data['application'] ?? [], ['method', 'external_url', 'resume_required', 'resume_upload_allowed', 'cover_letter_required']);
        foreach (['resume_required', 'resume_upload_allowed', 'cover_letter_required'] as $setting) {
            if (isset($application[$setting])) {
                $application[$setting] = (bool) $application[$setting];
            }
        }
        if (($application['method'] ?? null) !== ApplicationMethod::External->value) {
            unset($application['external_url']);
        }

        return [
            ...Arr::only($data, [
                'language', 'work_format', 'career_level', 'summary', 'description', 'responsibilities', 'requirements',
                'preferred_qualifications', 'benefits', 'benefit_codes', 'hiring_process', 'hiring_process_document', 'education_level',
                'required_skill_ids', 'preferred_skill_ids', 'languages', 'experience_min', 'experience_max',
                'certificates', 'required_certification_ids', 'preferred_certification_ids',
                'subcategory_id', 'profession_id', 'specialization_id', 'additional_category_ids',
            ]),
            'salary' => $salary,
            'location' => Arr::only($data['location'] ?? [], ['country', 'region_id', 'city_id', 'city_name', 'address', 'postal_code', 'remote_countries', 'relocation', 'visa_sponsorship']),
            ...(! empty($data['additional_locations']) ? [
                'additional_locations' => array_map(
                    fn (array $place) => Arr::only($place, ['country', 'region_id', 'city_id', 'city_name']),
                    $data['additional_locations'],
                ),
            ] : []),
            'conditions' => Arr::only($data['conditions'] ?? [], [
                'weekly_hours', 'schedule', 'schedule_type', 'contract_type', 'starts_on', 'application_deadline',
                'probation_months', 'probation_period', 'probation_period_unit', 'business_travel_required', 'travel_percent',
            ]),
            'application' => $application,
            'contact' => ($data['contact']['visibility'] ?? null) === JobContactVisibility::Public->value
                ? Arr::only($data['contact'], ['name', 'email', 'phone'])
                : null,
        ];
    }
}
