import { describe, expect, it } from 'vitest';
import { createMemoryHistory, createWebHistory, parseQuery, stringifyQuery } from 'vue-router';
import { fromPageUrl, toPageUrl } from '@/router/pageAddress';
import { createPageRouter } from '@/router/pageHistory';
import { safeRedirect } from '@/router/redirect';

const component = { render: () => null };
const routes = ['/', '/jobs', '/email/verify', '/login', '/candidate/onboarding'].map(path => ({
    path, component, name: path.slice(1) || 'home',
}));

describe('page addresses', () => {
    it.each([
        ['/email/verify?next=/candidate/onboarding', '/email/verify/next/candidate/onboarding'],
        ['/email/verified?next=%2Femployer%2Fonboarding', '/email/verified/next/employer/onboarding'],
        ['/login?redirect=/admin', '/login/redirect/admin'],
        ['/register/employer?redirect=/employer/jobs/2', '/register/employer/redirect/employer/jobs/2'],
        ['/forgot-password?redirect=/job-locations', '/forgot-password/redirect/job-locations'],
        ['/login?redirect=/jobs%3Fq%3DA%26page%3D2', '/login/_/redirect/~2Fjobs%3Fq%3DA%26page%3D2'],
        ['/login?next=/_', '/login/_/next/~2F_'],
        ['/jobs?country_code=SE&category_id=1', '/jobs/_/country_code/SE/category_id/1'],
        ['/jobs?ids[]=2&lang=lt&ids[]=9', '/jobs/_/ids%5B%5D/2/lang/lt/ids%5B%5D/9'],
        ['/jobs?q=C%2B%2B+%26+UX%3F', '/jobs/_/q/C%2B%2B%20%26%20UX%3F'],
        ['/jobs?_=_%2F%5C%3D&x=&b=.&c=..&d=~2F', '/jobs/_/_/_~2F~5C%3D/x/~/b/~2E/c/~2E~2E/d/~7E2F'],
        ['/?lang=lt', '/_/lang/lt'],
        ['/changelog?tab=mobile#latest', '/changelog/_/tab/mobile#latest'],
        ['/job-locations/regions/39?q=Šiauliai', '/job-locations/regions/39/_/q/%C5%A0iauliai'],
    ])('round-trips %s', (internal, visible) => {
        expect(toPageUrl(internal)).toBe(visible);
        expect(toPageUrl(visible)).toBe(visible);
        const restored = fromPageUrl(visible);
        const [path, query] = internal.split('#')[0].split('?');
        const ordered = query.split('&').map(pair => stringifyQuery(parseQuery(pair))).join('&');
        expect(restored).toBe(path + '?' + ordered + (visible.includes('#') ? '#latest' : ''));
    });

    it('combines legacy parameters and a previously shared address once', () => {
        expect(toPageUrl('/jobs/_/q/a?lang=lt')).toBe('/jobs/_/q/a/lang/lt');
        expect(toPageUrl('/email/verify/next/candidate/onboarding?lang=lt'))
            .toBe('/email/verify/_/next/~2Fcandidate~2Fonboarding/lang/lt');
        expect(fromPageUrl('/jobs/_/q/a?page=4')).toBe('/jobs?q=a&page=4');
        expect(toPageUrl('/jobs?')).toBe('/jobs');
        expect(toPageUrl('/jobs?&&page=4&&')).toBe('/jobs/_/page/4');
        expect(toPageUrl(window.location.origin + '/jobs?lang=en')).toBe(window.location.origin + '/jobs/_/lang/en');
        expect(fromPageUrl(window.location.origin + '/jobs/_/lang/en')).toBe(window.location.origin + '/jobs?lang=en');
    });

    it.each([
        'https://other.invalid/jobs?q=x', '//other.invalid/?q=x', 'mailto:info@example.invalid?subject=x',
        '/api/v1/jobs?q=x', '/sanctum/csrf-cookie?x=y', '/mobile-app/download?version=1',
        '/theme.css?v=1', '/storage/avatars/a?size=64', '/pwa/manifest?abc=12', '/sitemap.xml?q=1',
        '/jobs/_/field', '/jobs/_/field/%ZZ', '/jobs/_/field/~99', '/jobs/_/field//', '/jobs/_/field/%2F',
        '/jobs/_/constructor/x', '/jobs/_/__proto__/x', '/jobs/_/q/%00', '/jobs/_/q/..',
        '/jobs/_/q/%ZZ', '/jobs/_/q/A+b=c', '/jobs/_/q/f&v', '/jobs//_/q/42', '/jobs/_/q/~2F~20',
        '/jobs/_/q/ab=5', '/api/_/page/1', '/%61pi/_/page/2', '/theme.CSS/_/v/1',
        '/login/redirect//domain.invalid', '/email/verify/next/../admin', '/login/redirect/https://other.invalid',
    ])('preserves non-page and malformed addresses: %s', value => {
        expect(toPageUrl(value)).toBe(value);
        expect(fromPageUrl(value)).toBe(value);
    });

    it('restores complex internal targets while rejecting external or ambiguous targets', () => {
        const target = '/jobs?q=Šiauliai & UX / C++';
        const redirect = toPageUrl('/login?redirect=' + encodeURIComponent(target));
        expect(parseQuery(fromPageUrl(redirect).split('?').slice(1).join('?')).redirect).toBe(target);
        expect(safeRedirect('/jobs/_/page/2')).toBe('/jobs?page=2');
        for (const unsafe of ['//other.invalid', '/\\other.invalid', '/\n/other.invalid', 'https://other.invalid']) {
            expect(safeRedirect(unsafe)).toBe('/jobs');
        }
    });
});

describe('Vue Router path history', () => {
    it('resolves named links and consumes the resulting href in push, replace and back/forward navigation', async () => {
        const history = createMemoryHistory();
        const router = createPageRouter({ history, routes });
        const link = router.resolve({ name: 'email/verify', query: { next: '/candidate/onboarding' } });
        expect(link.href).toBe('/email/verify/next/candidate/onboarding');
        expect(router.resolve(link.href).name).toBe('email/verify');
        expect(router.resolve({ path: '/jobs/_/q/a#results', query: { page: 2 } })).toMatchObject({
            name: 'jobs', href: '/jobs/_/q/a/page/2#results', hash: '#results', query: { q: 'a', page: '2' },
        });
        await router.push(link.href);
        expect(router.currentRoute.value.query.next).toBe('/candidate/onboarding');
        await router.push({ name: 'jobs', query: { q: 'a b', id: [1, 2] } });
        expect(history.location).toBe('/jobs/_/q/a%20b/id/1/id/2');
        expect(router.options.history.location).toBe(router.currentRoute.value.fullPath);
        await router.replace({ path: '/jobs/_/id/1/id/2', query: { page: 2 } });
        expect(history.location).toBe('/jobs/_/id/1/id/2/page/2');
        const move = direction => new Promise(resolve => {
            const stop = router.afterEach(to => { stop(); resolve(to); });
            router.go(direction);
        });
        expect((await move(-1)).query).toEqual({ next: '/candidate/onboarding' });
        expect((await move(1)).query).toEqual({ id: ['1', '2'], page: '2' });
        history.destroy();
    });

    it('normalizes the entry before rendering, keeps history state and avoids an extra browser entry', async () => {
        window.history.replaceState(null, '', '/jobs?q=A+B&lang=lt');
        const length = window.history.length;
        const history = createWebHistory();
        try {
            const router = createPageRouter({ history, routes });
            expect(window.location.pathname).toBe('/jobs/_/q/A%20B/lang/lt');
            expect(window.location.search).toBe('');
            expect(window.history.length).toBe(length);
            await router.push(router.options.history.location);
            expect(router.currentRoute.value.query).toEqual({ q: 'A B', lang: 'lt' });
            await router.replace({ name: 'jobs', query: { q: 'B' }, state: { jobSearchScroll: 420 } });
            expect(window.location.pathname).toBe('/jobs/_/q/B');
            expect(router.options.history.state.jobSearchScroll).toBe(420);
            expect(window.history.length).toBe(length);
        } finally {
            history.destroy();
            window.history.replaceState(null, '', '/');
        }
    });
});
