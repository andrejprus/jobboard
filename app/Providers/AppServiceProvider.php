<?php

namespace App\Providers;

use App\Http\Middleware\SystemHealth\RecordApiMetrics;
use App\Http\Resources\Localization\PublicPageLanguages;
use App\Services\Identity\Cabinets;
use App\Services\Localization\ManagedLanguage;
use App\Services\Localization\PublishedTranslationLoader;
use App\Services\Localization\TranslationAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(ManagedLanguage::class);
        $this->app->scoped(PublishedTranslationLoader::class);
        $this->app->scoped(TranslationAccess::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (in_array(config('database.default'), ['mysql', 'mariadb'], true) && ! $this->app->environment('testing')) {
            DB::prohibitDestructiveCommands();
        }
        Model::preventLazyLoading($this->app->environment('local', 'testing'));
        Relation::morphMap(config('model-types'));
        Cabinets::registerGates();
        DB::listen(RecordApiMetrics::recordQuery(...));
        View::composer('app', PublicPageLanguages::class);
    }
}
