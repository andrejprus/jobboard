import { readFileSync, readdirSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
import { createMemoryHistory, createRouter } from 'vue-router';
import { routes } from '@/router/records';
import { publicBreadcrumbs } from '@/modules/public/breadcrumbs';
import { routeLanguageGroups } from '@/localization/groups';
import icons from '@/components/icons/codes.generated.json';
import { immediateIcons } from '@/components/icons/registry';

const pages = routes[0].children.filter(route => !route.meta?.legacy);
const router = createRouter({ history: createMemoryHistory(), routes });
const locales = readdirSync('resources/js/localization/locales')
    .filter(file => file.endsWith('.json'))
    .map(file => [file, JSON.parse(readFileSync('resources/js/localization/locales/' + file))]);

describe('public breadcrumb coverage', () => {
    for (const route of pages) {
        it(route.name + ' has a translated trail, semantic icons and safe parents', () => {
            const groups = routeLanguageGroups({ name: route.name, meta: route.meta ?? {} });
            for (const [locale, messages] of locales) {
                const items = publicBreadcrumbs(route.name, key => {
                    expect(groups).toContain(key.split('.')[0]);
                    expect(messages[key], locale + ' ' + key).toMatch(/\S/);
                    return messages[key];
                }, 'lt');
                expect(items[0].label).toBe(messages['navigation.public.home']);
                expect(items.length).toBeGreaterThanOrEqual(route.name === 'home' ? 1 : 2);
                for (const { icon } of items) {
                    expect(icons[icon] ?? immediateIcons[icon], icon).toBeTruthy();
                }
                for (const parent of items.slice(0, -1)) {
                    const destination = router.resolve(parent.to);
                    expect(destination.name).not.toBe(route.name);
                    expect(destination.name).not.toBe('not-found');
                    expect(destination.query).toEqual({ lang: 'lt' });
                }
                if (route.name !== 'not-found') expect(items.at(-1).label).not.toBe(messages['errors.notFound.title']);
                if (route.name !== 'home') expect(items.at(-1).to).toBeUndefined();
            }
        });
    }

    it('never sends a visitor to a confirmation screen without a verified action', () => {
        expect(publicBreadcrumbs('email-verified', key => key).at(-1).label).toBe('auth.verifyEmail');
    });
});
