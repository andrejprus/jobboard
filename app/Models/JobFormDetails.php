<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

class JobFormDetails extends Model
{
    protected $primaryKey = 'job_id';

    public $incrementing = false;

    protected $fillable = ['job_id', 'data'];

    protected function casts(): array
    {
        return ['data' => 'array'];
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
        return self::forJob($job)?->publicProjection();
    }

    public function publicProjection(): array
    {
        $data = $this->data;
        $salary = ! empty($data['salary']['visible'])
            ? Arr::only($data['salary'], ['min', 'max', 'currency', 'period', 'basis', 'negotiable'])
            : null;
        $application = Arr::only($data['application'] ?? [], ['method', 'external_url', 'resume_required', 'cover_letter_required']);
        if (($application['method'] ?? null) !== 'external') {
            unset($application['external_url']);
        }

        return [
            ...Arr::only($data, [
                'language', 'work_format', 'career_level', 'summary', 'description', 'responsibilities', 'requirements',
                'preferred_qualifications', 'benefits', 'hiring_process', 'education_level',
                'required_skill_ids', 'preferred_skill_ids', 'languages', 'experience_min', 'experience_max',
                'certificates',
            ]),
            'salary' => $salary,
            'location' => Arr::only($data['location'] ?? [], ['country', 'region_id', 'city_id', 'city_name', 'postal_code', 'remote_countries', 'relocation', 'visa_sponsorship']),
            'conditions' => Arr::only($data['conditions'] ?? [], ['weekly_hours', 'schedule', 'contract_type', 'starts_on', 'application_deadline', 'probation_months', 'travel_percent']),
            'application' => $application,
            'contact' => ($data['contact']['visibility'] ?? null) === 'public'
                ? Arr::only($data['contact'], ['name', 'email', 'phone'])
                : null,
        ];
    }
}
