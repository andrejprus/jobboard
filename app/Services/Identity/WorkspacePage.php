<?php

namespace App\Services\Identity;

use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Http\Request;
use Illuminate\View\View;

final readonly class WorkspacePage
{
    private const CANDIDATE = [
        'dashboard', 'profile', 'preferences', 'onboarding', 'jobs', 'recommendations',
        'resumes', 'applications', 'favorites', 'saved-searches', 'saved-searches/matches',
        'interviews', 'offers', 'messages', 'notifications', 'statistics', 'privacy', 'settings',
    ];

    private const ADMIN = [
        'admin.overview' => ['dashboard', 'analytics'],
        'admin.users' => ['users'],
        'admin.candidates' => ['candidates'],
        'admin.companies' => ['companies', 'verification'],
        'admin.jobs' => ['jobs', 'applications'],
        'admin.moderation' => ['moderation', 'content', 'faq', 'contact-messages'],
        'admin.references' => ['references', 'geography'],
        'translations.view' => ['translations', 'translation-dictionaries', 'translation-terminology'],
        'translations.manage_languages' => ['languages'],
        'admin.technical' => ['monitoring', 'backup'],
        'admin.audit' => ['audit-log'],
        'admin.avatar-media' => ['avatar-media'],
        'admin.seo' => ['seo'],
        'admin.settings' => ['settings', 'themes', 'page-sections'],
        'admin.quality' => ['platform-quality'],
    ];

    private const EMPLOYER = [
        CompanyAccess::COMPANY_MANAGE => ['onboarding'],
        CompanyAccess::JOBS_VIEW => ['jobs'],
        CompanyAccess::APPLICATIONS_VIEW => ['candidates', 'candidates/compare', 'pipeline', 'calendar', 'interviews'],
        CompanyAccess::CANDIDATES_SEARCH => ['candidate-search', 'favorite-candidates', 'candidate-lists', 'saved-searches', 'alerts'],
        CompanyAccess::TEAM_MANAGE => ['team'],
        CompanyAccess::TASKS_MANAGE => ['tasks'],
        CompanyAccess::TALENT_MANAGE => ['talent-pool'],
        CompanyAccess::ANALYTICS_VIEW => ['analytics', 'reports'],
    ];

    public function __construct(private ManagedLanguage $languages, private BrowserSessions $sessions) {}

    public function compose(View $view): void
    {
        $request = request();
        if (! $request->routeIs('web.workspace', 'web.jobs.create', 'web.jobs.match', 'web.candidates.show') || isset($view->getData()['recovery'])) {
            return;
        }

        $user = $request->user('web');
        if (! $user instanceof User || $user->isBlocked() || ! $user->cabinet() || ! $request->hasSession()
            || ! $this->sessions->isCurrent($request->session(), $user)) {
            return;
        }

        [$area, $path] = $this->destination($request, $user);
        if (! in_array($area, ['candidate', 'admin', 'employer', 'account'], true)) {
            return;
        }

        $groups = match ($area) {
            'admin' => ['admin', 'translations'],
            'account' => ['auth', 'admin'],
            'employer' => ['candidate', 'employer', 'jobForm', 'onboarding', 'common'],
            default => ['candidate', 'onboarding'],
        };
        $labels = $this->languages->publishedPageEntries(app()->getLocale(), ['navigation', 'errors', ...$groups]);
        $company = $area === 'employer' && $user->isEmployer() ? $this->company($request, $user) : null;
        $pages = match ($area) {
            'account' => ['security', 'sessions'],
            $user->cabinet() => match ($area) {
                'candidate' => self::CANDIDATE,
                'admin' => $this->permittedPages(self::ADMIN, Cabinets::abilitiesFor($user)),
                'employer' => $this->employerPages($user, $company, $path, $request->has('company_id')),
            },
            default => [],
        };

        $allowed = in_array($path, $pages, true);
        $title = $allowed ? $this->title($labels, $area, $path) : $labels['errors.workspaceUnavailable'];
        $links = [];
        foreach ($pages as $page) {
            if ($area === 'admin' && $page === 'avatar-media') {
                continue;
            }
            $parameters = ['cabinet' => $area, 'path' => $page === 'dashboard' ? null : $page];
            if ($request->has('lang')) {
                $parameters['lang'] = app()->getLocale();
            }
            if ($company && $request->has('company_id')) {
                $parameters['company_id'] = $company->getKey();
            }
            $links[$page] = [
                'title' => $this->title($labels, $area, $page),
                'url' => route('web.workspace', $parameters, false),
                'current' => $page === $path,
            ];
        }
        if (! $links) {
            $links[] = [
                'title' => $labels['navigation.public.home'],
                'url' => route('web.workspace', ['cabinet' => $user->cabinet()], false),
                'current' => false,
            ];
        }

        $view->with('pageTitle', $title.' · '.config('app.name'))->with('workspacePage', [
            'title' => $title,
            'hideFooter' => $area === 'admin' && $user->cabinet() === 'admin',
            'description' => $allowed ? $this->description($labels, $area, $path, $user) : null,
            'counts' => $allowed ? $this->counts($area, $path, $pages, $labels, $user, $company) : [],
            'menu' => $labels['navigation.menu.title'],
            'links' => array_values($links),
            'breadcrumbs' => $this->breadcrumbs($labels, $area, $path, $title, $allowed ? $links : []),
        ]);
    }

    /** Reuse the authorized links, including their validated company and locale. */
    private function breadcrumbs(array $labels, string $area, string $path, string $title, array $links): array
    {
        $lang = request()->query->has('lang') ? ['lang' => app()->getLocale()] : [];
        $trail = [['title' => $labels['navigation.public.home'], 'url' => route('web.public.home', $lang, false)]];
        if (! $links) {
            return [...$trail, ['title' => $title, 'icon' => 'warning']];
        }

        if (isset($links['dashboard'])) {
            $trail[] = [
                'title' => $labels["navigation.workspace.$area"],
                'url' => $links['dashboard']['url'],
                'icon' => $area === 'employer' ? 'jobs' : $area,
            ];
            if ($path === 'dashboard') {
                return $trail;
            }
        }

        $parent = match (true) {
            in_array($path, ['saved-searches/matches', 'alerts'], true) => 'saved-searches',
            str_starts_with($path, 'jobs/') => 'jobs',
            $path === 'candidates/compare', str_starts_with($path, 'applications/') => 'candidates',
            str_starts_with($path, 'candidates/') => 'candidate-search',
            default => null,
        };
        if ($parent && isset($links[$parent])) {
            $trail[] = [...$links[$parent], 'icon' => $this->breadcrumbIcon($area, $parent)];
        }

        $title = match ($path) {
            'sessions' => $labels['auth.browserSessions'],
            'jobs/new' => $labels['common.ui.create-vacancy'],
            'candidates/compare' => $labels['employer.ui.compare-applicant-scorecards'],
            'alerts' => $labels['common.ui.resume-alerts'],
            default => str_starts_with($path, 'candidates/') ? $labels['common.ui.candidate'] : $title,
        };
        $trail[] = ['title' => $title, 'icon' => $this->breadcrumbIcon($area, $path)];

        return $trail;
    }

    private function breadcrumbIcon(string $area, string $path): string
    {
        return match ($path) {
            'users', 'candidate-lists' => 'candidates',
            'candidates' => $area === 'admin' ? 'candidate-search' : 'candidates',
            'company' => 'companies',
            'applications' => 'document',
            'translations' => 'languages',
            'translation-dictionaries', 'talent-pool' => 'portfolio',
            'translation-terminology' => 'documents',
            'platform-quality' => 'lucide:chart-bar',
            'moderation' => 'security',
            'faq' => 'help',
            'geography' => 'map',
            'contact-messages' => 'email',
            'references' => 'database',
            'themes' => 'palette',
            'content', 'page-sections' => 'layout',
            'sessions' => 'lucide:laptop',
            'audit-log' => 'audit',
            'avatar-media' => 'photo-album',
            'resumes' => 'resume',
            'seo', 'recommendations', 'saved-searches/matches' => 'search',
            'recommended-candidates' => 'candidate-search',
            'favorite-candidates' => 'favorites',
            'preferences' => 'advanced-search',
            'saved-searches' => $area === 'employer' ? 'notifications' : 'filters',
            'interviews' => 'interview',
            'offers' => 'offer',
            'onboarding' => 'tasks',
            'alerts' => 'notifications',
            'pipeline' => 'ats',
            'reports' => 'report-analytics',
            'jobs/new' => 'add',
            'jobs/drafts' => 'draft',
            'candidates/compare' => 'comparison',
            'profile' => 'candidate',
            default => match (true) {
                str_ends_with($path, '/matches') => 'candidate-search',
                str_ends_with($path, '/edit') => 'edit',
                str_starts_with($path, 'jobs/') => 'jobs',
                str_starts_with($path, 'candidates/') => 'candidate',
                str_starts_with($path, 'applications/') => 'document',
                default => $path,
            },
        };
    }

    private function destination(Request $request, User $user): array
    {
        $role = $user->cabinet();
        $area = $request->route('cabinet');
        $path = $request->route('path');
        if (! $area) {
            return ['employer', match (true) {
                $request->routeIs('web.jobs.create') => 'jobs/new',
                $request->routeIs('web.jobs.match') => 'jobs/'.$request->route('job').'/matches',
                default => 'candidates/'.$request->route('candidate'),
            }];
        }

        return match ($area) {
            'profile' => [$role, match ($role) {
                'candidate' => 'profile', 'employer' => 'company', default => 'settings',
            }],
            'chat' => [$role, $user->isAdmin() ? 'dashboard' : 'messages'],
            'account' => [$area, $path ?: 'security'],
            'admin' => [$area, $path ?: ($user->cannot('admin.overview') && $user->can('translations.view') ? 'translations' : 'dashboard')],
            'employer' => [$area, $path === 'search' ? 'candidate-search' : ($path ?: 'dashboard')],
            default => [$area, $path ?: 'dashboard'],
        };
    }

    private function company(Request $request, User $user): ?Company
    {
        if (! $request->has('company_id')) {
            return CompanyAccess::resolve($user);
        }
        $id = filter_var($request->input('company_id'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $id ? CompanyAccess::resolve($user, $id) : null;
    }

    private function permittedPages(array $groups, array $abilities): array
    {
        return array_merge(...array_values(array_intersect_key($groups, array_flip($abilities))));
    }

    private function employerPages(User $user, ?Company $company, string $path, bool $explicit): array
    {
        $pages = ['dashboard', 'company', 'messages', 'notifications', 'settings'];
        if (! $company) {
            return $explicit ? [] : $pages;
        }

        $member = CompanyAccess::isOwner($user, $company) ? null : CompanyAccess::membership($user, $company);
        $access = CompanyAccess::summary($user, $company, $member);
        $pages = [...$pages, ...$this->permittedPages(self::EMPLOYER, $access['abilities'])];
        if ($access['can_create_jobs']) {
            array_push($pages, 'jobs/new', 'jobs/drafts');
        }
        if (in_array('candidate-search', $pages, true) && in_array('jobs', $pages, true)) {
            $pages[] = 'recommended-candidates';
        }
        if (in_array('candidates', $pages, true) && in_array(CompanyAccess::OFFERS_VIEW, $access['abilities'], true)) {
            $pages[] = 'offers';
        }

        if (preg_match('~^jobs/([1-9][0-9]{0,17})(?:/(edit|matches))?$~D', $path, $match)) {
            $ability = ($match[2] ?? '') === 'edit' ? CompanyAccess::JOBS_MANAGE : CompanyAccess::JOBS_VIEW;
            if ((($match[2] ?? '') !== 'matches' || in_array('candidate-search', $pages, true))
                && CompanyAccess::allows($user, $company, $ability, (int) $match[1])) {
                $pages[] = $path;
            }
        } elseif (preg_match('~^applications/([1-9][0-9]{0,17})$~D', $path, $match) && in_array('candidates', $pages, true)) {
            $jobId = $company->applications()->whereKey($match[1])->value('job_id');
            if ($jobId && CompanyAccess::allows($user, $company, CompanyAccess::APPLICATIONS_VIEW, $jobId)) {
                $pages[] = $path;
            }
        } elseif (preg_match('~^candidates/[1-9][0-9]{0,17}$~D', $path) && in_array('candidate-search', $pages, true)) {
            // Profile visibility and contact access remain with the audited candidate API.
            $pages[] = $path;
        }

        return $pages;
    }

    private function title(array $labels, string $area, string $path): string
    {
        $key = match ($area.'/'.$path) {
            'account/security' => 'auth.factor.security',
            'account/sessions' => 'navigation.activeSessions',
            'admin/faq' => 'navigation.footer.help',
            'admin/page-sections' => 'navigation.admin.pageSections',
            'admin/platform-quality' => 'navigation.admin.platformQuality',
            'admin/translation-dictionaries' => 'admin.translations.dictionaries.title',
            'admin/translation-terminology' => 'translations.settings.terminology.title',
            'admin/avatar-media' => 'admin.avatar-media.title',
            'candidate/onboarding', 'employer/onboarding' => 'onboarding.title',
            'candidate/saved-searches/matches' => 'candidate.dashboard.savedSearchMatches',
            'employer/jobs/new' => 'navigation.postJob',
            'employer/jobs/drafts' => 'jobForm.ui.my-vacancy-drafts',
            'employer/candidates/compare' => 'candidate.search.compare',
            'employer/candidate-lists' => 'candidate.search.lists',
            'employer/messages' => 'navigation.employer.inbox',
            'employer/settings' => 'navigation.employer.account',
            'employer/saved-searches' => 'navigation.employer.alerts',
            default => match (true) {
                str_ends_with($path, '/matches') => 'employer.ui.candidate-matches',
                str_ends_with($path, '/edit') => 'common.ui.edit-vacancy',
                str_starts_with($path, 'jobs/') => 'common.ui.vacancy-details',
                str_starts_with($path, 'applications/') => 'common.ui.application-details',
                str_starts_with($path, 'candidates/') => 'navigation.employer.candidate-search',
                default => "navigation.$area.$path",
            },
        };

        return $labels[$key] ?? $labels['navigation.menu.title'];
    }

    private function description(array $labels, string $area, string $path, User $user): ?string
    {
        $key = match ($area.'/'.$path) {
            'account/security' => $user->twoFactorEnabled() ? 'auth.factor.enabled' : 'auth.factor.intro',
            'account/sessions' => $this->sessions->isAvailable() ? null : 'admin.sessions.inventoryUnavailable',
            'candidate/offers', 'candidate/settings' => "candidate.$path.description",
            'employer/talent-pool' => 'employer.talentPool.intro',
            'employer/candidates' => 'employer.applications.intro',
            'employer/candidate-search' => 'candidate.search.intro',
            default => $area === 'admin' ? "admin.pages.$path.description" : "$area.$path.intro",
        };

        return $labels[$key] ?? null;
    }

    private function counts(string $area, string $path, array $pages, array $labels, User $user, ?Company $company): array
    {
        $queries = match ($area) {
            'candidate' => [
                'applications' => fn () => $user->applications()->count(),
                'resumes' => fn () => $user->resumes()->count(),
                'saved-searches' => fn () => $user->savedSearches()->count(),
                'messages' => fn () => $user->seekerConversations()->count(),
            ],
            'admin' => [
                'users' => fn () => User::query()->count(),
                'candidates' => fn () => User::query()->candidates()->count(),
                'companies' => fn () => Company::query()->count(),
                'jobs' => fn () => JobListing::query()->count(),
                'applications' => fn () => Application::query()->count(),
            ],
            'account' => $this->sessions->isAvailable() ? [
                'sessions' => fn () => count($this->sessions->active($user, request()->session()->getId())),
            ] : [],
            'employer' => $company && CompanyAccess::isOwner($user, $company) ? [
                'jobs' => fn () => $company->jobs()->count(),
                'candidates' => fn () => $company->applications()->count(),
            ] : [],
            default => [],
        };

        $counts = [];
        foreach ($queries as $page => $query) {
            if (in_array($page, $pages, true) && ($path === 'dashboard' || $path === $page)) {
                $counts[$this->title($labels, $area, $page)] = $query();
            }
        }

        return $counts;
    }
}
