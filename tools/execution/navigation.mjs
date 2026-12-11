import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { parseArgs } from 'node:util';
import { createServer } from 'vite';
import { createMemoryHistory, createRouter } from 'vue-router';
import { phpCatalogs, phpFrontendEntries } from '../localization/catalogs.mjs';

const root = new URL('../../', import.meta.url);
const modules = '/resources/js/modules/';
const cabinets = ['candidate', 'employer', 'admin'];
const scopes = ['public', 'guest', 'footer', ...cabinets];
const checks = ['check', 'routes', 'translations', 'icons', 'relationships', 'permissions'];
const { positionals, values } = parseArgs({
    allowPositionals: true, options: { menu: { type: 'string' }, json: { type: 'boolean' } },
});
const [check = 'check'] = positionals;
if (positionals.length > 1 || !checks.includes(check) || (values.menu !== undefined && !scopes.includes(values.menu))) {
    console.error('Укажите тип проверки и меню из списка ' + scopes.join(', ') + '.');
    process.exit(2);
}

const vite = await createServer({
    root: fileURLToPath(root),
    configFile: false,
    resolve: { alias: { '@': fileURLToPath(new URL('resources/js', root)) } },
    server: { middlewareMode: true, hmr: false, watch: null },
    optimizeDeps: { noDiscovery: true, include: [] },
});

function readJson(path) {
    return JSON.parse(readFileSync(new URL(path, root), 'utf8'));
}

try {
    const [{ routes }, { publicNav, guestLinks }, { footerGroups }, { CompanyPermission }, ...sidebars] = await Promise.all([
        vite.ssrLoadModule('/resources/js/router/records.js'),
        vite.ssrLoadModule(modules + 'public/nav.ts'),
        vite.ssrLoadModule(modules + 'public/footerLinks.ts'),
        vite.ssrLoadModule('/resources/js/generated/enums/index.ts'),
        ...cabinets.map((cabinet) => vite.ssrLoadModule(modules + cabinet + '/nav.js')),
    ]);
    const router = createRouter({ routes, history: createMemoryHistory() });
    const iconCodes = readJson('resources/js/components/icons/codes.generated.json');
    const languages = Object.keys(readJson('database/data/system/locales.json').locales);
    const shipped = phpCatalogs(fileURLToPath(root), true).catalogs;
    const catalogs = languages.map((locale) => [locale, {
        ...readJson('resources/js/localization/locales/' + locale + '.json'),
        ...Object.fromEntries(phpFrontendEntries(shipped[locale])),
    }]);
    const permissions = JSON.parse(execFileSync(process.env.PHP_BIN || 'php', [
        '-r', 'require \'vendor/autoload.php\'; echo json_encode(array_map(static fn ($cabinet) => $cabinet[\'abilities\'], require \'config/cabinets.php\'), JSON_THROW_ON_ERROR);',
    ], { cwd: fileURLToPath(root), encoding: 'utf8' }));
    const companyPermissions = new Set(Object.values(CompanyPermission));
    const menus = {
        public: [{ items: publicNav }],
        guest: [{ items: Object.entries(guestLinks).map(([id, item]) => ({ id, ...item })) }],
        footer: footerGroups.map(({ labelKey, links }) => ({ labelKey, items: links })),
        ...Object.fromEntries(cabinets.map((cabinet, index) => [cabinet, sidebars[index].navSections])),
    };
    const results = [];
    for (const menu of values.menu ? [values.menu] : scopes) {
        const failures = [];
        const found = { routes: 0, icons: 0, translations: 0, permissions: 0, relationships: 0 };
        const expected = { ...found };
        const codes = new Set();
        const groupCodes = new Set();
        const inspectLabel = (label, item) => {
            for (const [locale, catalog] of catalogs) {
                expected.translations++;
                if (typeof catalog[label] === 'string' && catalog[label].trim() !== '') found.translations++;
                else failures.push({ check: 'translations', item, label, locale });
            }
        };
        for (const group of menus[menu]) {
            if (group.id) {
                if (groupCodes.has(group.id)) failures.push({ check: 'relationships', group: group.id });
                groupCodes.add(group.id);
            }
            if (group.labelKey) inspectLabel(group.labelKey, group.id ?? group.labelKey);
            for (const item of group.items) {
                const id = item.id ?? item.labelKey;
                expected.relationships++;
                if (!id || codes.has(id)) failures.push({ check: 'relationships', item: id ?? null, route: item.to });
                else found.relationships++;
                codes.add(id);
                inspectLabel(item.labelKey, id);
                if (item.mobileLabelKey) inspectLabel(item.mobileLabelKey, id);
                expected.routes++;
                const route = typeof item.to === 'string' && /^\/(?!\/)/u.test(item.to) ? router.resolve(item.to) : null;
                if (route?.matched.length && route.name !== 'not-found') found.routes++;
                else failures.push({ check: 'routes', item: id, route: item.to });
                if (item.ability || route?.meta.ability) {
                    expected.permissions++;
                    if (permissions[menu]?.includes(item.ability) && (!route?.meta.ability || route.meta.ability === item.ability)) found.permissions++;
                    else failures.push({ check: 'permissions', item: id, menuAbility: item.ability ?? null, routeAbility: route?.meta.ability ?? null });
                }
                for (const ability of [item.companyAbility, ...(item.companyAbilities ?? [])].filter(Boolean)) {
                    expected.permissions++;
                    if (menu === 'employer' && companyPermissions.has(ability)) found.permissions++;
                    else failures.push({ check: 'permissions', item: id, companyAbility: ability });
                }
                // Public footer and guest buttons currently use text labels without icons.
                if (item.icon || (menu !== 'footer' && menu !== 'guest')) {
                    expected.icons++;
                    if (item.icon && Object.hasOwn(iconCodes, item.icon)) found.icons++;
                    else failures.push({ check: 'icons', item: id, icon: item.icon ?? null });
                }
            }
        }
        const problems = check === 'check' ? failures : failures.filter((failure) => failure.check === check);
        const source = cabinets.includes(menu) ? 'resources/js/modules/' + menu + '/nav.js' : 'resources/js/modules/public/nav.ts';
        results.push({ menu, source, items: expected.routes, found, expected, problems });
    }

    if (values.json) console.log(JSON.stringify(results, null, 2));
    else for (const { menu, items, found, expected, problems } of results) {
        console.log(menu + ' · ' + items + ' · ' + Object.entries(found).map(([key, count]) => key + ' ' + count + '/' + expected[key]).join(' · '));
        for (const problem of problems) console.error(JSON.stringify({ menu, ...problem }));
    }
    if (results.some(({ problems }) => problems.length)) process.exitCode = 1;
} finally {
    await vite.close();
}
