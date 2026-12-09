<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

\Illuminate\Support\Facades\Schedule::call(function (): void {
    if (\Illuminate\Support\Facades\Schema::hasTable('recruitment_talent_entries')) {
        \Illuminate\Support\Facades\DB::table('recruitment_talent_entries')
            ->where('retain_until', '<=', now())->delete();
    }
})->name('prune-expired-talent-entries')->daily();
