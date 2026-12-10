<?php

namespace App\Providers;

use App\Http\Middleware\SystemHealth\RecordApiMetrics;
use App\Services\Identity\Cabinets;
use App\Services\Localization\PublishedTranslationLoader;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(PublishedTranslationLoader::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Relation::morphMap(config('model-types'));
        Cabinets::registerGates();
        DB::listen(RecordApiMetrics::recordQuery(...));
    }
}
