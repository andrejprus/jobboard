<?php

use App\Actions\ContentManagement\DeliverContactMail;
use App\Actions\Jobs\ImportUztVacancies;
use App\Models\TalentPools\RecruitmentTalentEntry;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

Artisan::command('inspire', function () {
    $this->comment(Arr::random(__('console.inspire.quotes')));
})->purpose(__('console.inspire.description'));

Schedule::call(function (): void {
    if (Schema::hasTable((new RecruitmentTalentEntry)->getTable())) {
        RecruitmentTalentEntry::query()->where('retain_until', '<=', now())->delete();
    }
})->name('prune-expired-talent-entries')->daily();

Artisan::command('jobboard:contact:retry', function (DeliverContactMail $delivery): void {
    $delivery->retryDue();
});

Schedule::command('jobboard:contact:retry')->everyFiveMinutes()->withoutOverlapping();

require __DIR__.'/console/jobboard.php';

require base_path('routes/console/avatars.php');

require __DIR__.'/console/seo.php';

require __DIR__.'/console/media.php';

Schedule::call(static fn () => app(ImportUztVacancies::class)->refreshIfDue())
    ->name('import-public-uzt-vacancies')->dailyAt('06:20')->timezone('Europe/Vilnius')
    ->when(static fn () => config('app.url') === 'https://jobboard.prus.dev')
    ->environments('production')->withoutOverlapping(45);
