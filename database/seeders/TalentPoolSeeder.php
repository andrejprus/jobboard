<?php

namespace Database\Seeders;

use App\Actions\TalentPools\AddCandidateToTalentPool;
use App\Actions\TalentPools\CreateTalentList;
use App\Data\TalentPools\TalentPoolEntry;
use App\Enums\Applications\ApplicationStatus;
use App\Enums\Jobs\JobStatus;
use App\Enums\Settings\ProfileAudience;
use App\Models\Jobs\JobListing;
use App\Models\TalentPools\RecruitmentTalentList;
use App\Models\Users\User;
use App\Queries\TalentPools\TalentPoolQuery;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Recruitment\RecruitmentScope;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;

final class TalentPoolSeeder extends Seeder
{
    private const array LISTS = [
        [
            'name' => 'Demo · Tolesni pokalbiai',
            'category' => 'Aktyvi atranka',
            'candidates' => [
                'ieva' => ['Ieva Vaitkutė', ['Pokalbis', 'Patirtis'], 'Suderinti kito pokalbio laiką ir aptarti darbo pradžią.', 45, 7],
                'mantas' => ['Mantas Laukaitis', ['Pokalbis', 'Grafikas'], 'Per kitą pokalbį aptarti darbo grafiką ir komandos poreikius.', 60, 10],
            ],
        ],
        [
            'name' => 'Demo · Susisiekti vėliau',
            'category' => 'Ryšio palaikymas',
            'candidates' => [
                'agne' => ['Agnė Rimkutė', ['Vėlesnė pradžia', 'Susisiekti'], 'Kitą mėnesį pasitikslinti, kada galėtų pradėti dirbti.', 90, 30],
                'tomas' => ['Tomas Žilinskas', ['Susisiekti', 'Pamainos'], 'Parašyti, kai bus aiškus būsimos atrankos pamainų grafikas.', 90, 21],
            ],
        ],
        [
            'name' => 'Demo · Būsimos pozicijos',
            'category' => 'Ilgesnio laikotarpio rezervas',
            'candidates' => [
                'ruta' => ['Rūta Daukšaitė', ['Rezervas', 'Mokymai'], 'Atsiradus panašiai vietai, aptarti mokymosi galimybes.', 120, null],
                'darius' => ['Darius Norkūnas', ['Rezervas', 'Komanda'], 'Peržiūrėti kandidatūrą planuojant kito ketvirčio atranką.', 120, null],
            ],
        ],
    ];

    public function run(TalentPoolQuery $query, CreateTalentList $createList, AddCandidateToTalentPool $addCandidate): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        DB::transaction(function () use ($query, $createList, $addCandidate): void {
            $employer = User::query()->where('email', config('identity.development_sign_in.employer.email'))->sole();
            $company = $employer->company()->lockForUpdate()->first();
            if ($company === null || ! $employer->isEmployer() || $employer->isBlocked()) {
                throw new LogicException('The development employer must own an active workspace.');
            }

            $scope = new RecruitmentScope($company, $employer);
            $jobs = $scope->jobs(CompanyAccess::TALENT_MANAGE)->where('status', JobStatus::Active)
                ->orderBy('id')->limit(count(self::LISTS))->get();
            if ($jobs->isEmpty()) {
                throw new LogicException('The development employer needs an active vacancy for the talent pool fixtures.');
            }

            foreach (self::LISTS as $index => $fixture) {
                $list = $query->companyLists($company)->where('name', $fixture['name'])->first()
                    ?? $createList->handle($company, $fixture['name'], $fixture['category'])
                    ?? throw new LogicException('The development talent list could not be created.');
                $job = $jobs[$index % $jobs->count()];

                foreach ($fixture['candidates'] as $key => $candidate) {
                    $this->seedCandidate($scope, $list, $job, $key, $candidate, $addCandidate);
                }
            }
        }, attempts: 3);
    }

    /** @param  array{string, list<string>, string, int, ?int}  $fixture */
    private function seedCandidate(RecruitmentScope $scope, RecruitmentTalentList $list, JobListing $job, string $key, array $fixture, AddCandidateToTalentPool $add): void
    {
        [$name, $tags, $note, $retentionDays, $reminderDays] = $fixture;
        $email = "talent-pool-{$key}@demo.jobboard.test";
        $candidate = User::unguarded(fn () => User::query()->firstOrCreate(
            ['email' => $email], fn () => User::factory()->seeker()->demo()->make(['name' => $name, 'email' => $email])->getAttributes(),
        ));
        if (! $candidate->is_demo || ! $candidate->isSeeker()) {
            throw new LogicException('A reserved talent pool fixture email belongs to another account.');
        }

        $candidate->settings()->firstOrCreate([], ['data' => ['profile_audience' => ProfileAudience::ApplicationsOnly->value]]);
        $application = $scope->applications(CompanyAccess::TALENT_MANAGE)->whereBelongsTo($candidate, 'user')->orderBy('id')->first()
            ?? $candidate->applications()->firstOrCreate(['job_id' => $job->id], [
                'resume_path' => '', 'cover_letter' => 'Domiuosi šia darbo vieta ir norėčiau aptarti galimybes.', 'status' => ApplicationStatus::Pending,
            ]);

        if ($application->withdrawn_at !== null || $list->entries()->whereBelongsTo($application)->exists()) {
            return;
        }

        $entry = TalentPoolEntry::fromValidated([
            'note' => $note,
            'tags' => $tags,
            'retain_until' => now()->addDays($retentionDays)->toDateString(),
            'remind_at' => $reminderDays === null ? null : now()->addDays($reminderDays)->toIso8601String(),
        ]);
        $add->handle($scope, $list->id, $application->id, $entry);
    }
}
