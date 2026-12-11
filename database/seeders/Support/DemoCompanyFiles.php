<?php

namespace Database\Seeders\Support;

use App\Actions\Companies\ManageCompanyMedia;
use App\Enums\Companies\CompanyDocumentType;
use App\Enums\Companies\CompanyDocumentVisibility;
use App\Enums\Companies\CompanyMediaType;
use App\Models\Avatars\AvatarAsset;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyDocument;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Media\MediaAsset;
use App\Models\Media\MediaAttachment;
use App\Models\Users\User;
use App\Support\Media\StudioMedia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final readonly class DemoCompanyFiles
{
    private const SCENES = [
        'software' => ['design', 'onboarding', 'finance', 'science'],
        'finance' => ['onboarding', 'design', 'software', 'hospitality'],
        'manufacturing' => ['automotive', 'construction', 'energy', 'logistics'],
        'logistics' => ['manufacturing', 'retail', 'automotive', 'onboarding'],
        'construction' => ['manufacturing', 'automotive', 'energy', 'design'],
        'healthcare' => ['science', 'education', 'onboarding', 'software'],
        'retail' => ['logistics', 'hospitality', 'onboarding', 'design'],
        'education' => ['science', 'design', 'software', 'onboarding'],
        'design' => ['software', 'onboarding', 'education', 'retail'],
        'restaurant' => ['hospitality', 'retail', 'education', 'onboarding'],
        'hospitality' => ['restaurant', 'design', 'retail', 'onboarding'],
        'automotive' => ['manufacturing', 'construction', 'logistics', 'energy'],
        'agriculture' => ['energy', 'science', 'manufacturing', 'logistics'],
        'energy' => ['agriculture', 'construction', 'science', 'manufacturing'],
    ];

    public function __construct(private ManageCompanyMedia $media) {}

    public function populate(Company $company, string $sectorScene, int $index, bool $showcase): void
    {
        if ($index >= 195) {
            return;
        }

        $profile = $company->publicProfile()->firstOrFail();
        $owner = $company->user()->firstOrFail();
        if (blank($company->logo)) {
            DemoMediaFiles::upload(DemoMediaFiles::logo($company->slug), 'company-mark.webp',
                fn (UploadedFile $file) => $this->media->upload($company, $owner, CompanyMediaType::Logo, $file, preserveFeatured: true));
        }
        if (blank($profile->cover_url)) {
            $this->media->upload($company, $owner, CompanyMediaType::Cover, DemoMediaFiles::image($sectorScene), preserveFeatured: true);
        }
        $this->gallery($company, $owner, $profile->media ?? [], $sectorScene, $showcase);

        $this->document($company, CompanyDocumentType::Presentation, 'Company presentation', 'company-presentation.pdf',
            'Illustrative company structure, work environment and contact process. All organisations and roles in this example are fictitious.');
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

        $asset = MediaAsset::query()->where('code', 'studio-'.$sectorScene)->sole();
        foreach ($company->jobs()->whereDoesntHave('coverImage')->lazyById(50) as $job) {
            $job->coverImage()->firstOrCreate(['slot' => MediaAttachment::COVER], ['media_asset_id' => $asset->id]);
        }
    }

    /** @param array<string, string> $existing */
    private function gallery(Company $company, User $owner, array $existing, string $sectorScene, bool $showcase): void
    {
        $scene = self::SCENES[$sectorScene];
        $groups = $showcase
            ? [
                CompanyMediaType::Office->value => ['software', 'design', 'finance', 'onboarding', 'education', 'science', 'retail', 'hospitality'],
                CompanyMediaType::Workplace->value => ['software', 'design', 'onboarding', 'education', 'science'],
            ]
            : [
                CompanyMediaType::Office->value => [$sectorScene, $scene[0]],
                CompanyMediaType::Workplace->value => [$scene[1], $scene[2]],
                CompanyMediaType::Equipment->value => [$scene[3]],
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
                    'caption' => 'Illustration from the JobBoard demonstration studio collection.',
                    'alt_text' => $description,
                    'location_id' => $office?->id,
                    'sort_order' => $order,
                ]);
            }
        }

        if ($showcase) {
            $preexisting = count(array_keys($existing, CompanyMediaType::Team->value, true));
            $portraits = AvatarAsset::query()->where('source', 'tabler')->orderBy('key')
                ->offset($preexisting)->limit(max(0, 3 - $preexisting))->get();
            foreach ($portraits as $portrait) {
                if (! $portrait->isAvailable()) {
                    continue;
                }
                $file = new UploadedFile(Storage::disk('local')->path($portrait->path), 'team-portrait.webp', 'image/webp', null, true);
                $item = $this->media->upload($company, $owner, CompanyMediaType::Team, $file);
                $this->media->updateMetadata($company, $owner, $item['id'], [
                    'title' => 'DEMO · Illustrative team portrait',
                    'alt_text' => 'Portrait from the Tabler demonstration collection',
                    'sort_order' => $order += 10,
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
            'issuer' => 'JobBoard demonstration programme', 'issued_at' => now()->subMonths(3)->toDateString(),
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
