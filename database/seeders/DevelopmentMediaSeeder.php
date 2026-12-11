<?php

namespace Database\Seeders;

use App\Actions\CandidateProfiles\ProfileEntryWriter;
use App\Actions\Companies\ManageCompanyMedia;
use App\Actions\Resumes\AddResumeVersion;
use App\Actions\Resumes\UploadResume;
use App\Data\CandidateProfiles\ProfileEntryChanges;
use App\Data\Resumes\ResumeDocumentData;
use App\Data\Resumes\ResumeUploadData;
use App\Enums\Companies\CompanyMediaType;
use App\Enums\Resumes\ResumeVisibility;
use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\Companies\Company;
use App\Models\Media\MediaAsset;
use App\Models\Media\MediaAttachment;
use App\Models\Resumes\Resume;
use App\Models\Users\User;
use App\Support\Media\StudioMedia;
use Database\Seeders\Support\DemoMediaFiles;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class DevelopmentMediaSeeder extends Seeder
{
    private const WORKPLACES = ['software', 'design', 'finance', 'logistics', 'retail', 'hospitality', 'manufacturing', 'energy'];

    public function run(ManageCompanyMedia $media, UploadResume $upload, AddResumeVersion $version, ProfileEntryWriter $profiles): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }
        if (StudioMedia::check() !== []) {
            throw new RuntimeException('The studio media dataset did not pass validation.');
        }

        $companies = Company::query()->whereHas('user', fn ($query) => $query->where('is_demo', true))
            ->with(['user', 'publicProfile'])->lazyById(50);
        foreach ($companies as $company) {
            $this->company($media, $company);
        }

        foreach (User::query()->where('is_demo', true)->candidates()->whereNull('account_deleted_at')->lazyById(50) as $candidate) {
            if ($candidate->isBlocked()) {
                continue;
            }

            $this->resume($upload, $version, $candidate);
            $this->portfolio($profiles, $candidate);
        }
    }

    private function company(ManageCompanyMedia $media, Company $company): void
    {
        $profile = $company->publicProfile;
        $hash = hexdec(substr(hash('sha256', $company->slug), 0, 4));
        $scene = $company->slug === 'tech-corp' ? 'software' : self::WORKPLACES[$hash % count(self::WORKPLACES)];
        if (blank($company->logo)) {
            DemoMediaFiles::upload(DemoMediaFiles::logo($company->slug), 'company-mark.webp',
                fn (UploadedFile $file) => $media->upload($company, $company->user, CompanyMediaType::Logo, $file));
        }
        if (blank($profile?->cover_url)) {
            $media->upload($company, $company->user, CompanyMediaType::Cover, DemoMediaFiles::image($scene));
        }
        if (empty($profile?->office_photos) && ! in_array(CompanyMediaType::Office->value, $profile?->media ?? [], true)) {
            $media->upload($company, $company->user, CompanyMediaType::Office, DemoMediaFiles::image($scene));
            $media->upload($company, $company->user, CompanyMediaType::Office,
                DemoMediaFiles::image(in_array($scene, ['logistics', 'manufacturing', 'energy'], true) ? 'construction' : 'onboarding'));
        }
        $asset = MediaAsset::query()->where('code', 'studio-'.$scene)->first();
        if ($asset !== null) {
            foreach ($company->jobs()->whereDoesntHave('coverImage')->lazyById(50) as $job) {
                $job->coverImage()->firstOrCreate(['slot' => MediaAttachment::COVER], ['media_asset_id' => $asset->id]);
            }
        }

    }

    private function resume(UploadResume $upload, AddResumeVersion $version, User $candidate): void
    {
        $title = 'Demonstration sample · Professional resume';
        if (Resume::withTrashed()->where('user_id', $candidate->id)->where('title', $title)->exists()) {
            return;
        }

        $roles = ['Product designer', 'Platform engineer', 'Operations coordinator', 'Data analyst'];
        $role = $roles[$candidate->id % count($roles)];
        $summary = match ($role) {
            'Product designer' => 'Research, accessible interface design and usability testing. Sample project: a recruitment dashboard with a keyboard-first review flow.',
            'Operations coordinator' => 'Supplier coordination, inventory reviews and scheduling. Sample project: a delivery exception process with a shared handover checklist.',
            'Data analyst' => 'Data quality, reporting and exploratory analysis. Sample project: a vacancy funnel report with transparent assumptions.',
            default => 'Web application design, automated testing and deployment. Sample project: a private document workflow with versioned access controls.',
        };
        DB::transaction(function () use ($upload, $version, $candidate, $title, $role, $summary): void {
            $resume = DemoMediaFiles::upload(DemoMediaFiles::docx($role, $summary), 'demonstration-resume.docx',
                fn (UploadedFile $file) => $upload($candidate, new ResumeUploadData($title, 'en', ResumeVisibility::ApplicationsOnly, false),
                    ResumeDocumentData::fromValidated(['file' => $file])));
            DemoMediaFiles::upload(DemoMediaFiles::pdf($candidate->name, $role, $summary), 'demonstration-resume.pdf',
                fn (UploadedFile $file) => $version($candidate, $resume, ResumeDocumentData::fromValidated(['file' => $file])));
        });
    }

    private function portfolio(ProfileEntryWriter $profiles, User $candidate): void
    {
        $portfolio = 'Demonstration sample · Project walkthrough';
        if (! ProfileEntry::query()->where(['user_id' => $candidate->id, 'type' => 'portfolio'])->where('data->title', $portfolio)->exists()) {
            $fields = [
                'title' => $portfolio,
                'description' => 'Fictional project planning, evaluation and handover materials.',
                'image' => DemoMediaFiles::image($candidate->id % 2 === 0 ? 'design' : 'software'),
            ];
            $profiles->create($candidate, 'portfolio', new ProfileEntryChanges($fields, array_keys($fields)));
        }

        $certificate = 'Demonstration sample · Training record';
        if (! ProfileEntry::query()->where(['user_id' => $candidate->id, 'type' => 'certificate'])->where('data->name', $certificate)->exists()) {
            $fields = ['name' => $certificate, 'issuer' => 'JobBoard demonstration programme', 'does_not_expire' => true];
            DemoMediaFiles::upload(DemoMediaFiles::pdf('Training record', 'Demonstration sample',
                'An invented exercise about inclusive recruitment. This document does not establish a qualification.'), 'training-sample.pdf',
                fn (UploadedFile $file) => $profiles->create($candidate, 'certificate',
                    new ProfileEntryChanges([...$fields, 'document' => $file], array_keys($fields))));
        }
    }
}
