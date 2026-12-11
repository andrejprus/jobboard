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

        foreach (User::query()->where('is_demo', true)->candidates()->whereNull('account_deleted_at')->lazyById(50) as $candidate) {
            if ($candidate->isBlocked()) {
                continue;
            }

            $this->resume($upload, $version, $candidate);
            $this->portfolio($profiles, $candidate);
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
            $fields = ['name' => $certificate, 'issuer' => 'Demonstration certification programme', 'does_not_expire' => true];
            DemoMediaFiles::upload(DemoMediaFiles::pdf('Training record', 'Demonstration sample',
                'An invented exercise about inclusive recruitment. This document does not establish a qualification.'), 'training-sample.pdf',
                fn (UploadedFile $file) => $profiles->create($candidate, 'certificate',
                    new ProfileEntryChanges([...$fields, 'document' => $file], array_keys($fields))));
        }
    }
}
