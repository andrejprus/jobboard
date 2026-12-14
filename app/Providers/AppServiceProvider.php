<?php

namespace App\Providers;

use App\Actions\Jobs\ImportUztVacancies;
use App\Http\Middleware\SystemHealth\RecordApiMetrics;
use App\Http\Resources\Localization\PublicPageLanguages;
use App\Services\ContentManagement\AndroidRelease;
use App\Services\ContentManagement\PortalPage;
use App\Services\ContentManagement\Rendering\VueEngine;
use App\Services\Identity\Cabinets;
use App\Services\Identity\SignInOptions;
use App\Services\Identity\WorkspacePage;
use App\Services\Localization\ManagedLanguage;
use App\Services\Localization\PublishedTranslationLoader;
use App\Services\Localization\TranslationAccess;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Foundation\Vite;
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
        if (SignInOptions::configured()) {
            // WebKit blocks HTTP development scripts on the HTTPS sign-in page.
            if ($this->app->isLocal() && ! $this->app->runningInConsole() && request()->isSecure()) {
                $vite = $this->app->make(Vite::class);
                if ($vite->isRunningHot() && str_starts_with(trim((string) file_get_contents($vite->hotFile())), 'http://')
                    && is_file(public_path('build/manifest.json'))) {
                    $vite->useHotFile(public_path('https.hot'));
                }
            }
            config([
                'app.private_site' => true,
                'seo-indexing.capture' => false,
                'seo-indexing.enabled' => false,
                'seo-indexing.site_url' => null,
                'mail.default' => 'array',
            ]);
        }
        Model::preventLazyLoading($this->app->environment('local', 'testing'));
        Relation::morphMap(config('model-types'));
        Cabinets::registerGates();
        DB::listen(RecordApiMetrics::recordQuery(...));
        View::addExtension('vue', 'vue', fn () => $this->app->make(VueEngine::class));
        View::composer('app', PublicPageLanguages::class);
        View::composer('app', AndroidRelease::class);
        View::composer('app', WorkspacePage::class);
        View::composer('app', PortalPage::class);
        // Shared hosting may not provide cron. Do the daily refresh after returning the response.
        if ($this->app->isProduction() && config('app.url') === 'https://jobboard.prus.dev' && ! $this->app->runningInConsole()) {
            $this->app->terminating(static function (): void {
                if (request()->routeIs('web.public.home', 'web.public.jobs') && request()->isMethod('GET')
                    && request()->getHost() === parse_url(config('app.url'), PHP_URL_HOST)) {
                    app(ImportUztVacancies::class)->refreshIfDue();
                }
            });
        }
    }
}
