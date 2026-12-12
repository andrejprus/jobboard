<?php

namespace Database\Seeders\Support;

use App\Actions\Companies\ManageCompanyMedia;
use App\Enums\Companies\CompanyDocumentType;
use App\Enums\Companies\CompanyDocumentVisibility;
use App\Enums\Companies\CompanyMediaType;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyDocument;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Users\User;
use App\Support\Media\StudioMedia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final readonly class DemoCompanyFiles
{
    // Cover, premises, two working environments, equipment or product, and the sector team.
    private const SCENES = [
        'technology' => ['software', 'occupations-technology', 'occupations-product', 'it-infrastructure', 'cybersecurity', 'team-software'],
        'finance' => ['finance', 'banking-investment', 'occupations-finance', 'consulting', 'administration-office', 'team-finance'],
        'manufacturing' => ['manufacturing', 'occupations-industrial', 'occupations-metal', 'electronics-robotics', 'engineering', 'team-manufacturing'],
        'logistics' => ['logistics', 'road-transport', 'occupations-transport', 'occupations-supply', 'logistics-supply-chain', 'team-logistics'],
        'construction' => ['construction', 'architecture-planning', 'occupations-property', 'real-estate', 'skilled-trades-maintenance', 'team-construction'],
        'healthcare' => ['healthcare', 'nursing-rehabilitation', 'science', 'occupations-medical', 'pharmaceutical', 'team-healthcare'],
        'retail' => ['retail', 'logistics', 'ecommerce', 'occupations-sales', 'fashion-textile', 'team-retail'],
        'education' => ['education', 'occupations-culture', 'occupations-hr', 'occupations-travel', 'occupations-science', 'team-education'],
        'marketing' => ['marketing', 'design', 'media-content', 'communications-pr', 'printing-advertising-production', 'team-marketing'],
        'restaurants' => ['restaurant', 'occupations-horeca', 'occupations-food', 'food-production', 'procurement', 'team-restaurant'],
        'hotels' => ['hospitality', 'occupations-travel', 'restaurant', 'tourism-events', 'occupations-cleaning', 'team-hotel'],
        'automotive' => ['automotive', 'occupations-auto', 'engineering', 'skilled-trades-maintenance', 'occupations-metal', 'team-automotive'],
        'consulting' => ['consulting', 'executive-management', 'occupations-management', 'project-product-management', 'finance', 'team-consulting'],
        'agriculture' => ['agriculture', 'forestry-fisheries', 'occupations-environment', 'environment-sustainability', 'science', 'team-agriculture'],
        'environment' => ['environment-sustainability', 'energy', 'occupations-power', 'occupations-environment', 'science', 'team-environment'],
    ];

    public function __construct(private ManageCompanyMedia $media, private DemoWorkplace $workplaces) {}

    public function populate(Company $company, string $industry, array $sector, int $index, bool $showcase): void
    {
        $scene = self::SCENES[$industry];
        $sectorScene = $sector[2];
        $profile = $company->publicProfile()->firstOrFail();
        $owner = $company->user()->firstOrFail();
        if (blank($company->logo)) {
            DemoMediaFiles::upload(DemoMediaFiles::logo($company->slug), 'company-mark.webp',
                fn (UploadedFile $file) => $this->media->upload($company, $owner, CompanyMediaType::Logo, $file, preserveFeatured: true));
        }
        if (blank($profile->cover_url)) {
            $this->media->upload($company, $owner, CompanyMediaType::Cover, DemoMediaFiles::image($scene[0]), preserveFeatured: true);
        }
        $this->gallery($company, $owner, $profile->media ?? [], $scene, $showcase);

        $this->document($company, CompanyDocumentType::Presentation, 'Company presentation', 'company-presentation.pdf',
            $company->name.' '.$sector[4].".\n\nOur priorities\nWe ".$sector[5].".\n\nDepartments\n".implode(', ', $sector[9]).".\n\nExample positions\n".implode(', ', array_keys($sector[8])).'.');
        if ($showcase || $index % 10 === 0) {
            $this->document($company, CompanyDocumentType::Brochure, 'Recruitment brochure', 'recruitment-brochure.pdf',
                'The demonstration recruitment journey starts with a written application, an interview and a written decision. Please use only synthetic personal data when practising.');
        }
        if ($showcase) {
            $this->document($company, CompanyDocumentType::Registration, 'Registration exercise', 'registration-exercise.pdf',
                'Training material for restricted document access. This file contains no registration number, signature or legal evidence.');
        }
        if ($showcase || $index % 16 === 0) {
            $this->certification($company, $sectorScene);
        }

        $this->workplaces->assignJobs($company, $scene[0]);
    }

    /** @param array<string, string> $existing */
    private function gallery(Company $company, User $owner, array $existing, array $scene, bool $showcase): void
    {
        $groups = $showcase
            ? [
                CompanyMediaType::Office->value => ['software', 'occupations-service', 'project-product-management', 'onboarding', 'occupations-hr', 'administration-office', 'executive-management', 'customer-service'],
                CompanyMediaType::Workplace->value => ['occupations-technology', 'occupations-product', 'it-infrastructure', 'cybersecurity', 'artificial-intelligence-data'],
                CompanyMediaType::Team->value => ['team-software', 'team-consulting', 'team-marketing'],
            ]
            : [
                CompanyMediaType::Office->value => [$scene[0], $scene[1]],
                CompanyMediaType::Workplace->value => [$scene[2], $scene[3]],
                CompanyMediaType::Equipment->value => [$scene[4]],
                CompanyMediaType::Team->value => [$scene[5]],
            ];
        $office = $company->offices()->where('is_headquarters', true)->first();
        $studioEntries = StudioMedia::entries();
        $order = 0;
        foreach ($groups as $value => $scenes) {
            $type = CompanyMediaType::from($value);
            $previous = count(array_keys($existing, $value, true));
            foreach ($scenes as $position => $assetCode) {
                $order += 10;
                if ($position < $previous) {
                    continue;
                }

                $item = $this->media->upload($company, $owner, $type, DemoMediaFiles::image($assetCode));
                $description = $studioEntries[$assetCode]['description'];
                $this->media->updateMetadata($company, $owner, $item['id'], [
                    'title' => 'DEMO · '.$description,
                    'caption' => 'Illustration from the demonstration studio collection.',
                    'alt_text' => $description,
                    'location_id' => $office?->id,
                    'sort_order' => $order,
                ]);
            }
        }
    }

    private function certification(Company $company, string $sectorScene): void
    {
        $code = match ($sectorScene) {
            'software', 'finance' => 'iso-27001',
            'restaurant', 'hospitality' => 'iso-22000',
            'manufacturing', 'logistics', 'construction' => 'iso-45001',
            'agriculture', 'energy' => 'iso-14001',
            default => 'professional-accreditation',
        };
        $type = ReferenceEntry::query()->where(['kind' => 'company_certification_types', 'code' => $code, 'active' => true])->first();
        if ($type === null) {
            return;
        }
        $title = 'DEMO · '.$type->name.' evidence exercise';
        $description = 'Fictional training material. This entry and its attachment certify no organisation or qualification.';
        $document = $this->document($company, CompanyDocumentType::Certificate, $type->name.' evidence exercise', 'certification-exercise.pdf', $description);
        $company->certifications()->firstOrCreate(['certification_type_id' => $type->id, 'title' => $title], [
            'issuer' => 'Demonstration certification programme', 'issued_at' => now()->subMonths(3)->toDateString(),
            'does_not_expire' => true, 'is_public' => true, 'document_id' => $document->id, 'description' => $description,
        ]);
    }

    private function document(Company $company, CompanyDocumentType $type, string $name, string $filename, string $summary): CompanyDocument
    {
        $existing = $company->documents()->where('type', $type)->first();
        if ($existing !== null) {
            return $existing;
        }
        $title = 'DEMO · '.$name;
        $path = "company-documents/{$company->id}/demo-{$filename}";
        $bytes = DemoMediaFiles::pdf($title, $company->name, $summary);
        if (! Storage::disk('local')->put($path, $bytes)) {
            throw new RuntimeException('Unable to write the demo company document.');
        }

        return $company->documents()->create([
            'uploaded_by' => $company->user_id, 'type' => $type, 'title' => $title, 'filename' => 'demo-'.$filename, 'path' => $path,
            'visibility' => $type->mayPublish() ? CompanyDocumentVisibility::Public : CompanyDocumentVisibility::Private,
            'mime' => 'application/pdf', 'size_bytes' => strlen($bytes),
        ]);
    }
}
