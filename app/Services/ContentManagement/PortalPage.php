<?php

namespace App\Services\ContentManagement;

use App\Models\Settings\PlatformSetting;
use App\Services\Localization\ManagedLanguage;
use App\Support\Icons\LucideIconCatalog;
use App\Support\Settings\PlatformUiSettings;
use App\Support\Settings\PublicHeaderNavigation;
use Illuminate\View\View;

final readonly class PortalPage
{
    public function __construct(private ManagedLanguage $languages) {}

    public function compose(View $view): void
    {
        $data = $view->getData();
        if (isset($data['recovery']) || ! request()->routeIs('web.*', 'password.reset')) {
            return;
        }

        $standalone = ! isset($data['publicContent']) && ! isset($data['workspacePage']);
        $groups = $standalone ? ['navigation', 'jobs', 'auth', 'public', 'employer'] : ['navigation', 'jobs'];
        if (! empty($data['publicContent']['letters'])) {
            $groups[] = 'geography';
        }
        if (isset($data['publicContent']['home'])) {
            $groups[] = 'home';
            $groups[] = 'public';
        }
        $labels = (array) ($data['publicLanguages']['translations']['entries'] ?? $this->languages->publishedPageEntries(app()->getLocale(), $groups));
        $history = json_decode(file_get_contents(resource_path('js/localization/fixed/changelog.lt.json')), true, flags: JSON_THROW_ON_ERROR);
        $settings = PlatformUiSettings::publicValues(PlatformSetting::resolved());
        $lang = request()->query->has('lang') ? ['lang' => app()->getLocale()] : [];
        $view->with('publicSettings', $settings)
            ->with('portalLabels', $labels)->with('historyLabels', $history)
            ->with('portalHeader', $this->header($settings))
            ->with('portalLang', $lang);

        if (! $standalone) {
            if (isset($data['publicContent']) && ! isset($data['publicContent']['breadcrumbs'])) {
                $content = $data['publicContent'];
                $content['breadcrumbs'] = $this->breadcrumbs(request()->path(), $content['title'], $labels, $lang);
                $view->with('publicContent', $content);
            }

            return;
        }

        $path = request()->path();
        if ($path === 'register') {
            $roles = json_decode(file_get_contents(resource_path('js/modules/identity/content/registration-roles.json')), true, flags: JSON_THROW_ON_ERROR);
            $return = request()->query('redirect');
            $view->with('registrationRoles', $roles)->with('registrationReturn',
                is_string($return) && str_starts_with($return, '/') && ! str_starts_with($return, '//')
                    ? ['redirect' => $return] : []
            );
        }
        [$title, $intro] = match (true) {
            $path === 'changelog' => [$history['title'], str_replace('{appName}', config('app.name'), $history['intro'])],
            $path === 'help' => [$labels['navigation.footer.helpCenter'], $labels['public.support.description']],
            $path === 'report-content' => [$labels['navigation.footer.reportContent'], $labels['public.support.reportDescription']],
            $path === 'register' => [$labels['auth.registerTitle'], $labels['auth.registration.intro']],
            $path === 'register/candidate' => [$labels['auth.candidateTitle'], $labels['auth.registration.candidateNeeds']],
            $path === 'register/employer' => [$labels['auth.employerTitle'], $labels['auth.registration.employerNeeds']],
            $path === 'forgot-password' => [$labels['auth.resetTitle'], $labels['auth.resetDescription']],
            request()->is('reset-password', 'reset-password/*') => [$labels['auth.newPasswordTitle'], $labels['auth.passwordHint']],
            ! empty($data['emailVerificationComplete']) => [$labels['auth.emailVerified'], null],
            request()->is('email/*', 'verify-email') => [$labels['auth.verifyEmail'], $labels['auth.registration.emailStep']],
            request()->is('company-invitation', 'company-invitation/*') => [$labels['employer.team.invitationTitle'], $labels['auth.registration.companyAnswer']],
            default => [$labels['auth.signInTitle'], $labels['auth.signInDescription']],
        };

        $tab = null;
        if ($path === 'changelog') {
            $tab = request()->query('tab') === 'mobile' ? 'mobile' : 'website';
        }
        $view->with('pageTitle', $title)->with('portalPage', [
            'title' => $title, 'intro' => $intro, 'path' => $path,
            'breadcrumbs' => $this->breadcrumbs($path, $title, $labels, $lang, ! empty($data['emailVerificationComplete'])),
            'tab' => $tab,
            'day' => $tab ? $this->changelogDay($tab, request()->query('date')) : null,
        ]);
    }

    /** @return list<array{title: string, url?: string, icon?: string, lang?: string}> */
    private function breadcrumbs(string $path, string $title, array $labels, array $lang, bool $emailVerified = false): array
    {
        $trail = [['title' => $labels['navigation.public.home'], 'url' => route('web.public.home', $lang, false)]];
        if ($path === '/') {
            return $trail;
        }

        $section = explode('/', $path, 2)[0];
        $parent = match (true) {
            in_array($path, ['register/candidate', 'register/employer'], true) => ['navigation.register', 'register', 'web.workspace', ['cabinet' => 'register']],
            in_array($section, ['forgot-password', 'reset-password'], true) => ['navigation.login', 'login', 'web.workspace', ['cabinet' => 'login']],
            in_array($path, ['faq', 'report-content'], true) => ['navigation.footer.helpCenter', 'messages', 'web.info', ['info' => 'help']],
            $path === 'jobs-in-europe' => ['navigation.public.jobs', 'jobs', 'web.public.jobs', []],
            default => null,
        };
        if ($parent) {
            [$key, $icon, $route, $parameters] = $parent;
            $trail[] = ['title' => $labels[$key], 'icon' => $icon, 'url' => route($route, $parameters + $lang, false)];
        }
        $link = PublicHeaderNavigation::links()[$path] ?? null;
        [$title, $icon] = $link ? [$labels[$link['labelKey']], $link['icon']] : match ($path) {
            'login' => [$labels['navigation.login'], 'login'],
            'register' => [$labels['navigation.register'], 'register'],
            'register/candidate' => [$title, 'candidate'],
            'register/employer' => [$title, 'companies'],
            'jobs-in-europe' => [$title, 'website'],
            'help' => [$title, 'messages'],
            'faq' => [$labels['navigation.footer.help'], 'help'],
            'report-content' => [$title, 'flag'],
            'privacy' => [$labels['navigation.public.privacy'], 'privacy'],
            'cookies' => [$labels['navigation.footer.cookieSettings'], 'settings'],
            'accessibility' => [$labels['navigation.footer.accessibilityStatement'], 'accessibility'],
            'mobile-app' => [$labels['navigation.footer.mobile'], 'smartphone'],
            'terms' => [$labels['navigation.public.terms'], 'document'],
            'email/verified' => [$title, $emailVerified ? 'verification' : 'email'],
            'changelog' => [$title, 'history'],
            default => [$title, match ($section) {
                'email', 'verify-email', 'company-invitation' => 'email',
                'forgot-password', 'reset-password' => 'password',
                'blog', 'career-advice' => 'document',
                default => 'login',
            }],
        };
        $trail[] = $path === 'changelog' ? ['title' => $title, 'icon' => $icon, 'lang' => 'lt'] : compact('title', 'icon');

        return $trail;
    }

    private function changelogDay(string $tab, mixed $date): ?array
    {
        $file = $tab === 'mobile' ? 'js/modules/public/content/changelog.mobile.lt.json' : 'js/modules/public/content/changelog.lt.json';
        $days = json_decode(file_get_contents(resource_path($file)), true, flags: JSON_THROW_ON_ERROR);
        $latest = null;
        foreach ($days as $day) {
            if (! $day['sections']) {
                continue;
            }
            if (! is_string($date) || $day['date'] === $date) {
                return $day;
            }
            $latest ??= $day;
        }

        return $latest;
    }

    /** @return array{brand: string, links: array<string, array{route: string, labelKey: string, icon: string}>} */
    private function header(array $settings): array
    {
        $registered = PublicHeaderNavigation::links();
        $links = [];
        foreach ($settings['public_header_order'] as $id) {
            if (in_array($id, $settings['public_header_hidden'], true) || ($id === 'companies' && ! $settings['ui_company_navigation'])) {
                continue;
            }
            $item = $registered[$id];
            $links[$id] = [
                'route' => $item['route'] === 'job-locations' ? 'web.discovery.geography' : 'web.public.'.$item['route'],
                'labelKey' => $item['labelKey'],
                'icon' => $this->serverIcon($settings['public_header_icons'][$id], $item['icon']),
            ];
        }

        return ['brand' => $this->serverIcon($settings['ui_brand_icon'], 'jobs'), 'links' => $links];
    }

    // The first HTML uses a subset of Lucide. Fall back to the link's own glyph until Vue loads.
    private function serverIcon(string $code, string $fallback): string
    {
        $icons = [
            'lucide:house' => 'home', 'lucide:briefcase-business' => 'briefcase', 'lucide:map-pin' => 'map-pin',
            'lucide:building-complex' => 'building', 'lucide:building-2' => 'building', 'lucide:info' => 'info',
            'lucide:mail' => 'mail', 'lucide:search' => 'search', 'lucide:calendar' => 'calendar',
            'lucide:layout-grid' => 'category', 'lucide:send' => 'send', 'lucide:circle-question-mark' => 'help-circle',
        ];

        return $icons[LucideIconCatalog::canonical($code)] ?? $icons[LucideIconCatalog::canonical($fallback)] ?? 'info';
    }
}
