<?php

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

Artisan::command('inspire', function () {
    $this->comment(Arr::random(__('console.inspire.quotes')));
})->purpose(__('console.inspire.description'));

Schedule::call(function (): void {
    if (Schema::hasTable('recruitment_talent_entries')) {
        DB::table('recruitment_talent_entries')
            ->where('retain_until', '<=', now())->delete();
    }
})->name('prune-expired-talent-entries')->daily();

require __DIR__.'/console/jobboard.php';
