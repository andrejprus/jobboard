import { expect, it } from 'vitest';
import { commonLanguageGroups, routeLanguageGroups } from '@/localization/groups';
import english from '@/localization/locales/en.json';

it('requests only translation groups that the API can serve', () => {
    const installed = new Set(Object.keys(english).map((key) => key.split('.')[0]));
    const pages = ['home', 'jobs', 'job-details', 'companies', 'company-details', 'candidate-public', 'contact', 'about', 'account-sessions', 'register'];
    const routes = [
        ...pages.map((name) => ({ name, meta: {} })),
        { name: 'candidate.jobs', meta: { cabinet: 'candidate' } },
        ...['admin', 'candidate', 'employer'].map((cabinet) => ({ meta: { cabinet } })),
    ];

    for (const groups of [commonLanguageGroups, ...routes.map(routeLanguageGroups)]) {
        expect(groups.length).toBeLessThanOrEqual(24);
        for (const group of groups) expect(installed.has(group), group).toBe(true);
    }
});
