<?php

namespace App\Http\Resources\Companies\Public;

use App\Http\Resources\Companies\CompanyDocumentResource;
use App\Models\Companies\Company;
use App\Services\Companies\PublicCompanyContent;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

/** @mixin Company */
final class CompanyPublicSectionsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $profile = $this->publicProfile;
        $canPublish = static fn (string $section): bool => $profile?->discloses($section) ?? true;
        $business = $canPublish('business_information');
        $contacts = $canPublish('company_contact_details');
        $personal = $canPublish('individual_employee_contacts');

        return [
            'locations' => $canPublish('office_addresses')
                ? PublicCompanyContent::offices($this->resource)->map(fn ($office) => new CompanyLocationResource($office, $contacts))->values()->all()
                : [],
            'contacts' => $contacts ? $this->publishedContacts($personal) : [],
            'team' => $canPublish('public_team_members') ? $this->loaded('members')->map(static fn ($row) => [
                'id' => $row->id, 'name' => $row->user?->name, 'job_title' => $row->position,
                'description' => $row->professional_description,
                'work_email' => $personal ? $row->work_email : null,
                'work_phone' => $personal ? $row->work_phone : null,
            ])->values()->all() : [],
            'social_links' => $contacts ? $this->loaded('socialLinks')->map(fn ($item) => [
                'id' => $item->id, 'label' => $item->label ?: PublicCompanyContent::relationLabel($item, 'platform'),
                'url' => $item->url, 'platform_code' => $item->platform?->code, 'icon' => $item->platform?->icon_code,
            ])->values()->all() : [],
            'catalog' => (object) $this->catalog($business),
            'certifications' => $canPublish('certifications') ? $this->loaded('certifications')->map(static fn ($row) => [
                'id' => $row->id, 'title' => $row->title, 'issuer' => $row->issuer,
                'type' => PublicCompanyContent::relationLabel($row, 'type'),
                'issued_at' => $row->issued_at?->toDateString(), 'expires_at' => $row->expires_at?->toDateString(),
                'does_not_expire' => $row->does_not_expire,
                'credential_url' => $row->credential_url, 'description' => $row->description,
                'verification_status' => $row->verification_status->value,
            ])->values()->all() : [],
            'hiring_stages' => $canPublish('hiring_process') ? $this->publishedStages() : [],
            'departments' => $canPublish('department_structure') ? $this->publishedDepartments($canPublish('employees_count')) : [],
            'documents' => $business ? CompanyDocumentResource::collection($this->loaded('documents')->each(
                fn ($document) => $document->setRelation('company', $this->resource),
            )) : [],
            'working_languages' => $business ? $this->loaded('catalogSelections')->where('kind', 'languages')->map(static fn ($row) => [
                'code' => $row->reference?->code,
                'label' => PublicCompanyContent::relationLabel($row, 'reference'),
                'is_primary' => (bool) ($row->details['is_primary'] ?? false),
                'usage_context' => $row->details['usage_context'] ?? null,
                'description' => $row->details['description'] ?? null,
            ])->filter(fn (array $row) => $row['code'] !== null)->values()->all() : [],
            'work_modes' => $business ? $profile->work_modes ?? [] : [],
            'employment_types' => $business ? $profile->employment_types ?? [] : [],
            'workplace' => $business ? self::fields($profile?->workplace, [
                'schedule_types', 'standard_working_hours_per_week', 'working_days', 'working_day_start', 'working_day_end',
                'flexible_working_hours', 'international_remote_work_available', 'minimum_office_days', 'maximum_remote_days',
                'work_from_abroad_policy', 'home_office_policy', 'overtime_policy', 'paid_breaks_policy',
            ]) : null,
            'career' => $business ? self::fields($profile?->career, [
                'internships_available', 'apprenticeships_available', 'graduate_program_available', 'junior_positions_available',
                'career_change_support', 'mentorship_available', 'internal_training_available', 'management_training_available',
                'certification_support_available', 'internal_promotion_available', 'international_transfer_available',
            ]) : null,
            'compensation' => $canPublish('salary_policy') ? self::fields($profile?->compensation, [
                'salary_transparency_policy', 'salary_review_frequency', 'salary_payment_frequency',
                'overtime_compensation_policy',
            ]) : null,
        ];
    }

    private function loaded(string $relation): Collection
    {
        return $this->relationLoaded($relation) ? $this->getRelation($relation) : collect();
    }

    private function publishedContacts(bool $personal): array
    {
        return $this->loaded('contacts')->filter(fn ($row) => $personal || ! $row->contact_person)
            ->map(static fn ($row) => [
                'id' => $row->id, 'kind' => self::scalar($row->kind), 'value' => $row->value,
                'contact_person' => $personal ? $row->contact_person : null,
                'contact_position' => $personal ? $row->contact_position : null,
                'preferred_contact_method' => self::scalar($row->preferred_contact_method), 'contact_hours' => $row->contact_hours,
            ])->values()->all();
    }

    private function catalog(bool $business): array
    {
        return $this->loaded('catalogSelections')->filter(static fn ($item) => $item->reference !== null
            && match ($item->kind) {
                'industries', 'business_models', 'benefits', 'technologies', 'culture_attributes', 'workplace_facilities' => $business,
                default => false,
            })->groupBy('kind')->map(fn (Collection $items) => $items->map(static fn ($item) => [
                'id' => $item->reference_id, 'code' => $item->reference->code,
                'label' => PublicCompanyContent::relationLabel($item, 'reference'),
                'icon' => $item->reference->icon_code,
                'description' => $item->kind === 'benefits' ? ($item->details['custom_description'] ?? null) : null,
                ...($item->kind === 'benefits' ? (self::fields($item->details, [
                    'currency', 'frequency', 'eligibility', 'available_from',
                ]) ?? []) + ['amount_minor' => $item->details['amount'] ?? null] : []),
            ])->values()->all())->all();
    }

    private function publishedStages(): array
    {
        $stages = $this->loaded('hiringStages');
        $ids = $stages->pluck('id')->all();

        return $stages->map(static fn ($stage) => [
            'id' => $stage->id, 'parent_id' => in_array($stage->parent_id, $ids, true) ? $stage->parent_id : null,
            'name' => $stage->translations[app()->getLocale()]['name'] ?? $stage->name,
            'description' => $stage->translations[app()->getLocale()]['description'] ?? $stage->description,
            'interview_type' => self::scalar($stage->interview_type), 'interview_format' => self::scalar($stage->interview_format),
            'estimated_duration' => $stage->estimated_duration, 'duration_unit' => self::scalar($stage->duration_unit),
            'is_optional' => (bool) $stage->is_optional,
        ])->all();
    }

    private function publishedDepartments(bool $counts): array
    {
        $departments = $this->loaded('departments');
        $ids = $departments->pluck('id')->all();

        return $departments->map(static fn (Model $row) => [
            ...$row->only(['id', 'name', 'description', 'icon']),
            'parent_id' => in_array($row->getAttribute('parent_id'), $ids, true) ? $row->getAttribute('parent_id') : null,
            'employees_count' => $counts ? $row->getAttribute('employees_count') : null,
        ])->all();
    }

    private static function fields(?array $data, array $keys): ?array
    {
        return $data === null ? null : array_intersect_key($data, array_flip($keys));
    }

    private static function scalar(mixed $value): mixed
    {
        return $value instanceof BackedEnum ? $value->value : $value;
    }
}
