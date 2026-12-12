<?php

namespace Database\Seeders;

use App\Actions\CandidateProfiles\ProfileEntryWriter;
use App\Actions\Resumes\AddResumeVersion;
use App\Actions\Resumes\UploadResume;
use App\Data\CandidateProfiles\ProfileEntryChanges;
use App\Data\Resumes\ResumeDocumentData;
use App\Data\Resumes\ResumeUploadData;
use App\Enums\Resumes\ResumeVisibility;
use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\Media\MediaAsset;
use App\Models\Media\MediaAttachment;
use Database\Seeders\Support\DemoWorkplace;
use Database\Factories\JobCategories\CatalogOccupation;
use App\Models\Resumes\Resume;
use App\Models\Users\User;
use Database\Seeders\Support\DemoMediaFiles;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

final class DevelopmentMediaSeeder extends Seeder
{
    public function run(UploadResume $upload, AddResumeVersion $version, ProfileEntryWriter $profiles): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }
        $this->call(DevelopmentCompanyProfilesSeeder::class);

        if (!\App\Models\JobCategories\ReferenceEntry::query()->fromLpk()->exists()) {
            $this->call(LpkCatalogSeeder::class);
        }
        $occupations = CatalogOccupation::load(['251203','251207','251306','332304','251111','251901']);
        if ($occupations->isEmpty()) {
            return;
        }

        $pictures = MediaAsset::query()->whereLike('code', 'studio-%')->pluck('id', 'code');
        foreach (User::query()->where('is_demo', true)->candidates()->whereNull('account_deleted_at')->with('careerProfile')->lazyById(50) as $candidate) {
            if ($candidate->isBlocked()) {
                continue;
            }

            $code = $candidate->careerProfile?->data['profession_code'] ?? ($candidate->email === config('identity.development_sign_in.candidate.email') ? '251203' : null);
            $occupation = $occupations->get($code ?? '') ?? $occupations->values()[$candidate->id % $occupations->count()];
            $profile = $candidate->careerProfile ?? $candidate->careerProfile()->create(['data' => $occupation->profile()]);
            $scene = DemoWorkplace::forRole($occupation->codes['profession_code'], 'software');
            if (! array_key_exists('cover_file', $profile->data ?? []) && $pictures->has('studio-'.$scene)) {
                $profile->coverImage()->firstOrCreate(['slot' => MediaAttachment::COVER], [
                    'media_asset_id' => $pictures->get('studio-'.$scene),
                ]);
            }
            $this->resume($upload, $version, $candidate,$occupation);
            $this->portfolio($profiles, $candidate, $occupation);
        }
    }

    private function summary(CatalogOccupation $occupation): string
    {
        return match ($occupation->codes['profession_code']) {
            '251306' => 'Research, accessible interface design and usability testing. Sample project: a recruitment dashboard with a keyboard-first review flow.',
            '332304' => 'Supplier coordination, inventory reviews and scheduling. Sample project: a delivery exception process with a shared handover checklist.',
            '251111' => 'Data quality, reporting and exploratory analysis. Sample project: a vacancy funnel report with transparent assumptions.',
            '251901' => 'Application testing and release verification. Sample project: a cross-browser regression suite for date and salary filters.',
            '251207' => 'Infrastructure monitoring and operations. Sample project: a service dashboard and an incident handover checklist.',
            default => 'Web application design, automated testing and deployment. Sample project: a private document workflow with versioned access controls.',
        };
    }

    private function resume(UploadResume $upload, AddResumeVersion $version, User $candidate,CatalogOccupation $occupation): void
    {
        $title = 'Demonstration sample · Professional resume';
        if (Resume::withTrashed()->where('user_id', $candidate->id)->where('title', $title)->exists()) {
            return;
        }

        $role = $occupation->name;
        $summary = $this->summary($occupation);
        DB::transaction(function () use ($upload, $version, $candidate, $title, $role, $summary,$occupation): void {
            $resume = DemoMediaFiles::upload(DemoMediaFiles::docx($role, $summary), 'demonstration-resume.docx',
                fn (UploadedFile $file) => $upload($candidate, new ResumeUploadData($title, 'en', ResumeVisibility::ApplicationsOnly, false),
                    ResumeDocumentData::fromValidated(['file' => $file,...$occupation->codes])));
            DemoMediaFiles::upload(DemoMediaFiles::pdf($candidate->name, $role, $summary), 'demonstration-resume.pdf',
                fn (UploadedFile $file) => $version($candidate, $resume, ResumeDocumentData::fromValidated(['file' => $file,...$occupation->codes])));
        });
    }

    private function portfolio(ProfileEntryWriter $profiles, User $candidate, CatalogOccupation $occupation): void
    {
        $portfolio = 'Demonstration sample · Project walkthrough';
        if (! ProfileEntry::query()->where(['user_id' => $candidate->id, 'type' => 'portfolio'])->where('data->title', $portfolio)->exists()) {
            $fields = [
                'title' => $portfolio,
                'description' => $this->summary($occupation),
                'image' => DemoMediaFiles::image(match ($occupation->codes['profession_code']) {
                    '251306' => 'occupations-product',
                    '332304' => 'team-logistics',
                    '251111' => 'occupations-management',
                    '251901' => 'occupations-technology',
                    '251207' => 'cybersecurity',
                    default => 'team-software',
                }),
            ];
            $profiles->create($candidate, 'portfolio', new ProfileEntryChanges($fields, array_keys($fields)));
        }

        $certificate = 'Demonstration sample · Training record';
        if (! ProfileEntry::query()->where(['user_id' => $candidate->id, 'type' => 'certificate'])->where('data->name', $certificate)->exists()) {
            $fields = ['name' => $certificate, 'issuer' => 'Demonstration certification programme', 'does_not_expire' => true];
            DemoMediaFiles::upload(DemoMediaFiles::pdf('Training record', 'Demonstration sample',
                'An invented exercise about inclusive recruitment. This document does not establish a qualification.'), 'training-sample.pdf',
                fn (UploadedFile $file) => $profiles->create($candidate, 'certificate',
                    new ProfileEntryChanges([...$fields, 'document' => $file], array_keys($fields))));
        }
    }
}
