// @vitest-environment node
import { readFileSync, readdirSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { phpCatalogs, phpFrontendEntries } from '../../tools/localization/catalogs.mjs';
import { TranslationPermission } from '@/generated/enums/bootstrap';
import { navSections as admin } from '@/modules/admin/nav';
import { navSections as candidate } from '@/modules/candidate/nav';
import { navSections as employer } from '@/modules/employer/nav';
import { adminRoutes } from '@/modules/admin/routes';
import { candidateRoutes } from '@/modules/candidate/routes';
import { employerRoutes } from '@/modules/employer/routes';
import { CABINET_LABEL_KEYS, visibleNav } from '@/modules/audiences';
import { workspaceBreadcrumbs } from '@/modules/audiences/workspaceBreadcrumbs';
import { routeLanguageGroups } from '@/localization/groups';

const cabinets = [...adminRoutes, ...candidateRoutes, ...employerRoutes];
const router = createRouter({ history: createMemoryHistory(), routes: cabinets });
const menus = { admin, candidate, employer };
const icons = JSON.parse(readFileSync('resources/js/components/icons/codes.generated.json'));
const php = phpCatalogs(process.cwd(), true).catalogs;
const locales = readdirSync('resources/js/localization/locales').filter(file => file.endsWith('.json')).map(file => {
    const locale = file.slice(0, -5);
    const messages = JSON.parse(readFileSync('resources/js/localization/locales/' + file));
    return [locale, Object.assign(messages, Object.fromEntries(phpFrontendEntries(php[locale])))];
});
const keys = key => key;

describe('workspace trails', () => {
    for (const root of cabinets) {
        const { cabinet } = root.meta;
        const sections = visibleNav(menus[cabinet], { dev: false });
        for (const { name, path, meta } of root.children) {
            it(name + ' uses loaded translations, local icons and named parents', () => {
                const route = router.resolve({ name, params: path.includes(':id') ? { id: 582 } : {} });
                const groups = routeLanguageGroups(route);
                const items = workspaceBreadcrumbs(route, { sections, navSections: menus[cabinet] }, keys);
                expect(items).toHaveLength(!path ? 1 : meta?.detail ? 3 : 2);
                expect(items[0].label).toBe(CABINET_LABEL_KEYS[cabinet]);
                expect(items.at(-1)).not.toHaveProperty('to');
                expect(items.at(-1).label).not.toBe('errors.workspaceUnavailable');
                if (path && !meta?.detail) {
                    const navItem = menus[cabinet].flatMap(section => section.items).find(entry => entry.to === route.path);
                    expect(items.at(-1)).toEqual({ label: navItem.labelKey, icon: navItem.icon });
                }
                for (const item of items.slice(0, -1)) {
                    expect(item.to.name).not.toBe(name);
                    expect(router.resolve(item.to).meta.cabinet).toBe(cabinet);
                }
                for (const { label, icon } of items) {
                    expect(icons[icon]).toMatch(/^lucide:/);
                    expect(groups).toContain(label.split('.')[0]);
                    for (const [locale, messages] of locales) {
                        expect(messages[label], locale + ' ' + label).toMatch(/\S/);
                    }
                }
            });
        }
    }

    it('does not link to the admin dashboard when only translations are visible', () => {
        const sections = visibleNav(admin, { can: permission => permission === TranslationPermission.View });
        const route = router.resolve({ name: 'admin.translations' });
        expect(workspaceBreadcrumbs(route, { sections }, keys)).toEqual([
            { label: 'navigation.admin.translations', icon: 'languages' },
        ]);
    });

    it('keeps only a confirmed company in parent links, never document IDs, filters or tokens', () => {
        const route = router.resolve({
            name: 'employer.jobs.edit', params: { id: 123 },
            query: { company_id: '14', draft_id: '789', token: 'private', q: 'private' },
        });
        for (const company of [undefined, { id: 88 }, { id: 14 }]) {
            const items = workspaceBreadcrumbs(route, { sections: employer, company }, keys);
            const query = company?.id === 14 ? { company_id: '14' } : undefined;
            expect(items.map(item => item.to)).toEqual([
                { name: 'employer.dashboard', query }, { name: 'employer.jobs', query }, undefined,
            ]);
            expect(JSON.stringify(items)).not.toMatch(/123|789|private/);
        }
    });

    it('keeps the active title during membership loading and omits unavailable links', () => {
        const sections = employer.map(section => ({
            ...section, items: section.items.filter(item => !item.companyAbility),
        }));
        const context = { sections, navSections: employer };
        const jobs = router.resolve({ name: 'employer.jobs' });
        const draft = router.resolve({ name: 'employer.jobs.drafts' });
        expect(workspaceBreadcrumbs(jobs, context, keys).at(-1).label).toBe('navigation.employer.jobs');
        expect(workspaceBreadcrumbs(draft, context, keys).map(item => item.to)).toEqual([
            { name: 'employer.dashboard' }, undefined,
        ]);
    });
});
