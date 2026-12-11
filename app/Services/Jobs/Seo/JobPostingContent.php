<?php

namespace App\Services\Jobs\Seo;

use App\Models\Jobs\JobListing;
use App\Services\ContentManagement\RichTextDocument;
use App\Support\PublicPage;
use App\Support\SalaryAmounts;
use Illuminate\Validation\ValidationException;
use Locale;

final readonly class JobPostingContent
{
    public function __construct(private JobSeoEligibility $eligibility) {}

    public function present(JobListing $job, array $form): array
    {
        $apply = $this->eligibility->application($job);
        $body = PublicPage::plain(preg_replace('~<(?:br\s*/?|/p|/div|/li|/h[1-6])>~i', "\n", $job->description ?? ''));
        $company = $job->company;
        $salary = $form['salary'] ?? null;
        $summary = is_string($form['summary'] ?? null) ? trim($form['summary']) : '';
        $intro = $summary !== '' && $summary !== $body ? '<p>'.nl2br(e($summary), false).'</p>' : '';
        $salaryLabel = $salary !== null ? SalaryAmounts::jobLabel($salary) : ($job->jobFormDetails === null ? $job->salary_range : null);
        $salaryBasis = $salary['basis'] ?? null;
        if ($salaryLabel !== null && in_array($salaryBasis, ['gross', 'net'], true)) {
            $salaryLabel .= ' · '.__('enums.salary_tax_type.'.$salaryBasis.'.label');
        }
        $locations = $this->eligibility->remote($form)
            ? array_map(fn (string $code): string => self::countryName($code, app()->getLocale()), $this->eligibility->remoteCountries($form))
            : array_map(self::addressLabel(...), $this->eligibility->workplaces($job, $form));
        if ($locations === [] && ! $this->eligibility->remote($form) && filled($job->location)) {
            $locations = [$job->location];
        }

        return [
            'title' => $job->title,
            'intro' => $company?->name,
            'company' => $company?->slug ? ['name' => $company->name, 'url' => route('web.public.company', ['slug' => $company->slug], absolute: false)] : null,
            'body' => $body,
            'bodyHtml' => $intro.self::bodyHtml($form, $body),
            'salary' => $salaryLabel,
            'locations' => $locations,
            'remote' => $this->eligibility->remote($form),
            'sections' => $this->sections($job, $form),
            'apply' => $apply,
            'closed' => $apply === null,
            'postedAt' => $job->published_at?->toAtomString(),
            'validThrough' => $this->eligibility->deadline($job)?->toAtomString(),
        ];
    }

    /** @param array{bodyHtml: string, sections: array, remote: bool, locations: list<string>} $content */
    public function schemaDescription(array $content): string
    {
        $html = $content['bodyHtml'];
        foreach ($content['sections'] as $section) {
            $html .= '<p><strong>'.e($section['label']).'</strong></p><ul>';
            $html .= implode('', array_map(static fn (string $item): string => '<li>'.e($item).'</li>', $section['items']));
            $html .= '</ul>';
        }
        if ($content['remote'] && $content['locations'] !== []) {
            $html .= '<p>'.e(__('seo.jobs.remote_countries')).': '.e(implode(', ', $content['locations'])).'</p>';
        }

        return $html;
    }

    /** @param list<array{key: string, label: string, items: list<string>}> $sections */
    public function schemaDetails(array $sections): array
    {
        $mapping = [
            'responsibilities' => 'responsibilities',
            'requirements' => 'qualifications',
            'education' => 'educationRequirements',
            'experience' => 'experienceRequirements',
            'skills' => 'skills',
            'schedule' => 'workHours',
            'benefits' => 'jobBenefits',
        ];
        $fields = [];
        foreach ($sections as $section) {
            $property = $mapping[$section['key']] ?? null;
            if ($property !== null) {
                $fields[$property] = implode("\n", $section['items']);
            }
        }

        return $fields;
    }

    private static function bodyHtml(array $form, string $body): string
    {
        if (is_array($form['description'] ?? null)) {
            try {
                $document = RichTextDocument::document($form['description'], 'content');
                if (trim(RichTextDocument::plain($document)) === $body) {
                    return RichTextDocument::html($document);
                }
            } catch (ValidationException) {
                // Older saved documents may require a plain-text presentation.
            }
        }

        return $body === '' ? '' : '<p class="whitespace-pre-line">'.e($body).'</p>';
    }

    private function sections(JobListing $job, array $form): array
    {
        $references = $job->getRelations()['seoReferenceLabels'] ?? [];
        $conditions = $form['conditions'] ?? [];
        $format = $form['work_format'] ?? null;
        $workMode = match ($format) {
            'onsite', 'office' => 'office',
            'remote', 'hybrid' => $format,
            default => null,
        };
        $experience = array_filter([
            $form['experience_min'] ?? null, $form['experience_max'] ?? null,
        ], static fn (mixed $value): bool => is_numeric($value));
        $scheduleType = $conditions['schedule_type'] ?? null;
        $rows = [
            'employment_type' => [$references['employment_types:'.($job->jobType?->slug ?? '')] ?? $job->jobType?->name],
            'work_format' => [$references['work_formats:'.($format ?? '')] ?? ($workMode === null ? null : __('enums.work_mode.'.$workMode.'.label'))],
            'responsibilities' => (array) ($form['responsibilities'] ?? []),
            'requirements' => [...(array) ($form['requirements'] ?? []), ...(array) ($form['certificates'] ?? [])],
            'preferred_qualifications' => (array) ($form['preferred_qualifications'] ?? []),
            'education' => [$references['education_levels:'.($form['education_level'] ?? '')] ?? $form['education_level'] ?? null],
            'experience' => [implode('–', array_unique($experience))],
            'skills' => $job->skills->pluck('name')->all(),
            'conditions' => [$references['contract_types:'.($conditions['contract_type'] ?? '')] ?? $conditions['contract_type'] ?? null],
            'schedule' => [$conditions['schedule'] ?? null, $scheduleType !== null ? trans('enums.job_schedule_type.'.$scheduleType.'.label') : null],
            'weekly_hours' => [isset($conditions['weekly_hours']) ? (string) $conditions['weekly_hours'] : null],
            'benefits' => [
                ...(array) ($form['benefits'] ?? []),
                ...array_map(static fn (string $code): ?string => $references['benefits:'.$code] ?? null, $form['benefit_codes'] ?? []),
            ],
        ];
        $sections = [];
        foreach ($rows as $field => $values) {
            $items = array_values(array_unique(array_filter($values, static fn (mixed $value): bool => is_string($value) && trim($value) !== '')));
            if ($items !== []) {
                $sections[] = ['key' => $field, 'label' => __('seo.jobs.'.$field), 'items' => $items];
            }
        }

        return $sections;
    }

    public static function countryName(string $code, string $locale): string
    {
        return (class_exists(Locale::class) ? Locale::getDisplayRegion('en_'.$code, $locale) : null) ?: $code;
    }

    /** @param array<string, string> $address */
    private static function addressLabel(array $address): string
    {
        return implode(', ', array_filter([
            $address['streetAddress'] ?? null, $address['postalCode'] ?? null, $address['addressLocality'] ?? null,
            self::countryName($address['addressCountry'], app()->getLocale()),
        ]));
    }
}
