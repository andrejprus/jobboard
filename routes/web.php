<?php

use App\Http\Controllers\Companies\Web\CompanyPageController;
use App\Http\Controllers\ContentManagement\PublicSite\AndroidDownloadController;
use App\Http\Controllers\ContentManagement\PublicSite\EditorialPageController;
use App\Http\Controllers\ContentManagement\PublicSite\InformationPageController;
use App\Http\Controllers\ContentManagement\PublicSite\PublicPolicyPageController;
use App\Http\Controllers\Identity\VerificationController;
use App\Http\Controllers\Jobs\Web\JobDiscoveryPageController;
use App\Http\Controllers\Jobs\Web\JobPageController;
use App\Http\Controllers\Jobs\Web\JobSitemapController;
use App\Http\Controllers\Jobs\Web\OfflineJobPageController;
use App\Http\Controllers\Jobs\Web\PublicJobsPageController;
use App\Http\Controllers\Jobs\Web\ReferenceSeoPageController;
use App\Http\Controllers\Jobs\Web\SeoLandingPageController;
use App\Http\Controllers\Seo\Web\SeoSocialCardController;
use App\Http\Controllers\Settings\ThemeStylesheetController;
use App\Http\Controllers\Settings\WebManifestController;
use App\Http\Middleware\Localization\UseManagedLanguage;
use App\Http\Middleware\Seo\ApplySeoRedirect;
use App\Http\Routing\RouteId;
use App\Queries\ContentManagement\PlatformContent;
use App\Services\Seo\SitemapService;
use App\Support\PublicPage;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::get('/email/verify/{id}/{hash}', [VerificationController::class, 'verify'])
    ->where(RouteId::constraints('id'))->where('hash', '[a-f0-9]{40}')
    ->middleware(['signed:relative', 'throttle:10,1'])->name('verification.verify');

Route::get('/mobile-app/download', AndroidDownloadController::class)->withoutMiddleware([
    StartSession::class, ShareErrorsFromSession::class, AddQueuedCookiesToResponse::class, PreventRequestForgery::class,
])->name('web.android.download');

Route::get('/robots.txt', [JobSitemapController::class, 'robots'])->name('web.robots');
Route::get('/sitemap.xml', [JobSitemapController::class, 'index'])->name('web.sitemap.index');
Route::get('/seo/social/{fingerprint}.png', SeoSocialCardController::class)
    ->where('fingerprint', '[a-f0-9]{64}')->withoutMiddleware([
        StartSession::class, ShareErrorsFromSession::class, AddQueuedCookiesToResponse::class, PreventRequestForgery::class,
    ])->name('web.seo.social-card');
Route::get('/sitemap-pages.xml', [JobSitemapController::class, 'pages'])->name('web.sitemap.pages');
Route::get('/sitemaps/{section}.xml', [JobSitemapController::class, 'section'])
    ->whereIn('section', SitemapService::SECTIONS)->name('web.sitemap.section');
Route::get('/sitemaps/{section}-{firstEntry}.xml', [JobSitemapController::class, 'sectionShard'])
    ->whereIn('section', SitemapService::SECTIONS)->where(RouteId::constraints('firstEntry'))->name('web.sitemap.section-shard');
Route::get('/sitemaps/companies-{firstId}.xml', [JobSitemapController::class, 'companies'])
    ->where(RouteId::constraints('firstId'))->name('web.sitemap.companies');
Route::get('/manifest.webmanifest', WebManifestController::class)->withoutMiddleware([
    StartSession::class, ShareErrorsFromSession::class, AddQueuedCookiesToResponse::class, PreventRequestForgery::class,
])->name('web.pwa.manifest');
Route::get('/theme.css', [ThemeStylesheetController::class, '__invoke'])->withoutMiddleware([
    StartSession::class, ShareErrorsFromSession::class, AddQueuedCookiesToResponse::class, PreventRequestForgery::class,
])->name('web.theme.stylesheet');
Route::get('/sitemap-jobs-{firstId}.xml', [JobSitemapController::class, 'jobs'])
    ->where(RouteId::constraints('firstId'))->name('web.sitemap.jobs');

Route::middleware([UseManagedLanguage::class, ApplySeoRedirect::class])->group(function () {
    $private = ['noIndex' => true, 'robotsDirective' => 'noindex, nofollow'];
    $privateHeaders = ['Cache-Control' => 'private, no-store', 'X-Robots-Tag' => $private['robotsDirective']];

    Route::prefix('pwa')->withoutMiddleware([
        StartSession::class, ShareErrorsFromSession::class, AddQueuedCookiesToResponse::class, PreventRequestForgery::class,
    ])->group(function () {
        Route::get('/offline', OfflineJobPageController::class)->name('web.pwa.offline');
        Route::get('/jobs', OfflineJobPageController::class)->middleware('throttle:60,1')->name('web.pwa.jobs');
    });

    Route::get('/', [PublicJobsPageController::class, 'home'])->name('web.public.home');
    Route::get('/jobs', [PublicJobsPageController::class, 'index'])->name('web.public.jobs');
    Route::get('/jobs-in-europe', [PublicJobsPageController::class, 'europe'])->name('web.public.jobs-in-europe');
    Route::get('/companies', [CompanyPageController::class, 'index'])->name('web.public.companies');
    Route::get('/companies/{slug}', [CompanyPageController::class, 'show'])->name('web.public.company');
    Route::get('/about', InformationPageController::class)->name('web.public.about');
    Route::get('/contact', InformationPageController::class)->name('web.public.contact');
    Route::get('/faq', [InformationPageController::class, 'faq'])->name('web.public.faq');
    Route::get('/mobile-app', [InformationPageController::class, 'mobileApp'])->name('web.public.mobile-app');
    Route::get('/{policy}', PublicPolicyPageController::class)
        ->whereIn('policy', PlatformContent::POLICIES)->name('web.public.policy');
    Route::get('/{collection}/{slug?}', EditorialPageController::class)
        ->whereIn('collection', ['blog', 'career-advice'])->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
        ->name('web.public.editorial');
    Route::get('/landing/{slug}', SeoLandingPageController::class)
        ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('web.public.landing');
    Route::view('/{info}', 'app', $private, headers: $privateHeaders)->whereIn('info', [
        'help', 'report-content', 'changelog',
    ])->name('web.info');

    Route::get('/email/verified', fn () => response()->view('app', [
        ...$private,
        'emailVerificationComplete' => session('identity_email_verified') === true,
    ])->withHeaders([...$privateHeaders, 'Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer']))->name('web.email.verified');

    Route::get('/reset-password/{token}', fn () => response()->view('app', $private)->withHeaders([
        ...$privateHeaders, 'Cache-Control' => 'no-store', 'Referrer-Policy' => 'no-referrer',
    ]))->where('token', '[a-fA-F0-9]{64}')->name('password.reset');

    Route::get('/job-categories/{referenceKind}/{entry}', ReferenceSeoPageController::class)
        ->whereIn('referenceKind', ['skills', 'positions'])->where(RouteId::constraints('entry'))->name('web.public.reference');
    Route::get('/job-categories/{kind?}/{entry?}', JobDiscoveryPageController::class)
        ->whereIn('kind', ['categories', 'subcategories', 'professions'])
        ->where(RouteId::constraints('entry'))->name('web.discovery.taxonomy');
    Route::get('/job-locations/{kind?}/{entry?}', JobDiscoveryPageController::class)
        ->whereIn('kind', ['countries', 'regions', 'cities'])
        ->where(RouteId::constraints('entry'))->name('web.discovery.geography');

    Route::get('/{directory}/{unmatched}', fn () => PublicPage::render(['noIndex' => true], 404))
        ->whereIn('directory', ['job-categories', 'job-locations'])->where('unmatched', '.+')->name('web.invalid-directory');

    Route::view('/jobs/create', 'app', $private, headers: $privateHeaders)->name('web.jobs.create');
    Route::view('/jobs/{job}/match', 'app', $private, headers: $privateHeaders)->where(RouteId::constraints('job'))->name('web.jobs.match');
    Route::get('/jobs/{slug}', JobPageController::class)->name('web.jobs.show');
    Route::view('/candidates/{candidate}', 'app', $private, headers: $privateHeaders)->where(RouteId::constraints('candidate'))->name('web.candidates.show');
    Route::view('/{cabinet}/{path?}', 'app', $private, headers: $privateHeaders)
        ->whereIn('cabinet', ['admin', 'candidate', 'employer', 'account', 'login', 'register', 'profile', 'chat', 'email', 'company-invitation', 'forgot-password', 'reset-password', 'verify-email'])
        ->where('path', '.*')->name('web.workspace');

    Route::fallback(static fn () => abort(404))->name('web.public.not-found');
});
