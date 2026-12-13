<?php

namespace App\Services\ContentManagement;

use App\Services\Localization\ManagedLanguage;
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
        $groups = $standalone ? ['navigation', 'auth', 'public', 'employer'] : ['navigation'];
        if (! empty($data['publicContent']['letters'])) {
            $groups[] = 'geography';
            $groups[] = 'jobs';
        } elseif (! empty($data['publicContent']['uzt']) || ! empty($data['publicContent']['partnerLinks'])) {
            $groups[] = 'jobs';
        }
        $labels = $data['publicLanguages']['translations']['entries'] ?? $this->languages->publishedPageEntries(app()->getLocale(), $groups);
        $history = json_decode(file_get_contents(resource_path('js/localization/fixed/changelog.lt.json')), true, flags: JSON_THROW_ON_ERROR);
        $view->with('portalLabels', (array) $labels)->with('historyLabels', $history)
            ->with('portalLang', request()->query->has('lang') ? ['lang' => app()->getLocale()] : []);

        if (! $standalone) {
            return;
        }

        $path = request()->path();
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
            request()->is('company-invitation/*') => [$labels['employer.team.invitationTitle'], $labels['auth.registration.companyAnswer']],
            default => [$labels['auth.signInTitle'], $labels['auth.signInDescription']],
        };

        $view->with('pageTitle', $title)->with('portalPage', [
            'title' => $title, 'intro' => $intro, 'path' => $path,
            'day' => $path === 'changelog'
                ? json_decode(file_get_contents(resource_path('js/modules/public/content/changelog.lt.json')), true, flags: JSON_THROW_ON_ERROR)[0] : null,
        ]);
    }
}
