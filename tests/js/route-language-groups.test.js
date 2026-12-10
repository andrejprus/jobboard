import { expect, it } from 'vitest';
import { commonLanguageGroups, routeLanguageGroups } from '@/localization/groups';
import { phpCatalogs, phpFrontendEntries } from '../../tools/localization/catalogs.mjs';
import english from '@/localization/locales/en.json';

it('requests only translation groups that the API can serve', () => {
    const installed = new Set(Object.keys(english).map((key) => key.split('.')[0]));
    for (const [key] of phpFrontendEntries(phpCatalogs(process.cwd(), true).catalogs.en)) installed.add(key.split('.')[0]);
    const pages = ['home', 'jobs', 'job-details', 'companies', 'company-details', 'candidate-public', 'contact', 'about', 'account-sessions', 'register'];
    const routes = [
        ...pages.map((name) => ({ name, meta: {} })),
        { name: 'candidate.jobs', meta: { cabinet: 'candidate' } },
        { name: 'admin.languages', meta: { cabinet: 'admin' } },
        { name: 'admin.translation-terminology', meta: { cabinet: 'admin' } },
        { name: 'employer.pipeline', meta: { cabinet: 'employer' } },
        ...['admin', 'candidate', 'employer'].map((cabinet) => ({ meta: { cabinet } })),
    ];

    for (const groups of [commonLanguageGroups, ...routes.map(routeLanguageGroups)]) {
        expect(groups.length).toBeLessThanOrEqual(24);
        for (const group of groups) expect(installed.has(group), group).toBe(true);
    }
    expect(routeLanguageGroups({ name: 'employer.pipeline', meta: { cabinet: 'employer' } })).toContain('enums');
});
