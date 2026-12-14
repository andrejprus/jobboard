<?php

namespace App\Models\Jobs;

use App\Actions\Jobs\IndexAdditionalCategories;
use App\Actions\Jobs\IndexJobCertifications;
use App\Actions\Jobs\IndexSkillPriorities;
use App\Enums\JobCategories\ReferenceKind;
use App\Enums\Jobs\ApplicationMethod;
use App\Enums\Jobs\JobContactVisibility;
use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobCategoryLink;
use App\Models\JobCategories\JobCertificationLink;
use App\Models\JobCategories\ReferenceEntry;
use App\Observers\Seo\JobFormIndexingObserver;
use App\Services\ContentManagement\RichTextDocument;
use App\Services\JobCategories\ReferenceCatalog;
use App\Support\Jobs\ApplicationDeadline;
use App\Support\SalaryAmounts;
use Database\Factories\Jobs\JobFormDetailsFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Arr;

/**
 * @property array<string, mixed> $data
 * @property-read array<string, mixed>|null $editor_salary
 * @property int|null $salary_min_minor
 * @property int|null $salary_max_minor
 */
#[ObservedBy(JobFormIndexingObserver::class)]
class JobFormDetails extends Model
{
    /** @use HasFactory<JobFormDetailsFactory> */
    use HasFactory;

    protected $primaryKey = 'job_id';

    public $incrementing = false;

    protected $fillable = ['job_id', 'data'];

    protected $hidden = ['salary_min_minor', 'salary_max_minor', 'application_deadline_micros', 'preference_latitude', 'preference_longitude', 'profession_id', 'subcategory_id', 'specialization_id'];

    protected function casts(): array
    {
        return [
            'data' => 'array', 'salary_min_minor' => 'integer', 'salary_max_minor' => 'integer', 'application_deadline_micros' => 'integer',
            'preference_latitude' => 'double', 'preference_longitude' => 'double',
        ];
    }

    protected static function booted(): void
    {
        static::saved(static function (self $details): void {
            app(IndexAdditionalCategories::class)->execute($details);
            app(IndexJobCertifications::class)->execute($details);
            app(IndexSkillPriorities::class)->execute($details);
        });
        static::saving(static function (self $model): void {
            if ($model->isDirty('data')) {
                $data = $model->data;
                $hours = $data['conditions']['weekly_hours'] ?? null;
                if (is_string($hours) && is_numeric($hours) && $hours > 0 && $hours <= 168) {
                    $data['conditions']['weekly_hours'] = $hours + 0;
                    $model->data = $data;
                }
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

    /** @return BelongsToMany<Category, $this, JobCategoryLink> */
    public function additionalCategories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, JobCategoryLink::class, 'job_id', 'category_id');
    }

    /** @return BelongsToMany<ReferenceEntry, $this, JobCertificationLink> */
    public function certifications(): BelongsToMany
    {
        return $this->belongsToMany(ReferenceEntry::class, JobCertificationLink::class, 'job_id', 'certification_id')
            ->withPivot('required')->where('kind', 'certifications');
    }

    /** @return BelongsToMany<ReferenceEntry, $this, JobCertificationLink> */
    public function visibleCertifications(): BelongsToMany
    {
        return $this->certifications()->where('active', true)
            ->orderByPivot('required', 'desc')->orderByPivot('certification_id');
    }

    /** @return BelongsToMany<ReferenceEntry, $this, JobCertificationLink> */
    public function requiredCertifications(): BelongsToMany
    {
        return $this->visibleCertifications()->wherePivot('required', true);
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

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function specialization(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class)->whereIn('kind', [ReferenceKind::Positions, ReferenceKind::Professions]);
    }

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class)->where('kind', ReferenceKind::Subcategories);
    }

    /** @param Builder<self> $query */
    public function scopeWithOccupation(Builder $query): void
    {
        $visible = static fn ($entries) => $entries->select(['id', 'kind', 'code', 'name', 'active', 'labels'])
            ->where('active', true)->withoutInactiveAncestors();
        $query->with(['profession' => $visible, 'subcategory' => $visible,
            'specialization' => static fn ($entries) => $visible($entries)->addSelect('parent_id')
                ->with('broaderLinks:occupation_id,reference_id')]);
    }

    public function selectedSpecialization(): ?ReferenceEntry
    {
        $child = $this->relationLoaded('specialization') ? $this->getRelation('specialization') : null;
        $parent = $this->relationLoaded('profession') ? $this->getRelation('profession') : null;

        return $child?->specializes($parent) ? $child : null;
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
        $columns = ['job_id', 'salary_min_minor', 'salary_max_minor', 'subcategory_id', 'profession_id', 'specialization_id'];
        foreach (self::CARD_FIELDS as $attribute => $path) {
            $columns[] = 'data->'.$path.' as card_'.$attribute;
        }

        $query->select($columns)->withCasts(['card_salary' => 'array', 'card_required_skill_ids' => 'array'])
            ->with('experienceLevel:id,code,name,labels')->withOccupation();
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

        foreach (['subcategory', 'profession', 'specialization'] as $name) {
            $key = $name.'_id';
            if (! empty($data[$key]) && (! $this->relationLoaded($name)
                || (int) $data[$key] !== $this->getRelation($name)?->id)) {
                unset($data[$key]);
            }
        }
        if (isset($data['specialization_id']) && ! $this->selectedSpecialization()) {
            unset($data['specialization_id']);
        }
        if (isset($data['required_certification_ids']) || isset($data['preferred_certification_ids'])) {
            $entries = $this->relationLoaded('visibleCertifications') ? $this->getRelation('visibleCertifications') : collect();
            $data['certifications'] = $entries->map(static fn (ReferenceEntry $entry) => [
                'id' => $entry->id, 'name' => ReferenceCatalog::label($entry, app()->getLocale()),
            ])->values()->all();
            foreach (['required_certification_ids', 'preferred_certification_ids'] as $field) {
                $data[$field] = array_values(array_intersect($data[$field] ?? [], $entries->pluck('id')->all()));
            }
        }
        if (isset($data['additional_category_ids'])) {
            $visible = $this->relationLoaded('additionalCategories') ? $this->getRelation('additionalCategories')->modelKeys() : [];
            $data['additional_category_ids'] = array_values(array_intersect($data['additional_category_ids'], $visible));
        }

        return [
            ...Arr::only($data, [
                'language', 'work_format', 'career_level', 'summary', 'description', 'responsibilities', 'requirements',
                'preferred_qualifications', 'benefits', 'benefit_codes', 'hiring_process', 'hiring_process_document', 'education_level',
                'required_skill_ids', 'preferred_skill_ids', 'languages', 'experience_min', 'experience_max',
                'certificates', 'certifications', 'required_certification_ids', 'preferred_certification_ids',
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
