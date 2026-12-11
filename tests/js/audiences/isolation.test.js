// @vitest-environment node
// Enforcement of the cabinet module boundaries:
//   - modules/admin, modules/candidate and modules/employer never import each other,
//   - a layout imports only its own audience module, a module only its own layout,
//   - components/** knows nothing about audiences, layouts or the registry,
//   - the audience registry imports only generated route paths, and route files lazy-load every cabinet view.
// The scanner is itself tested below with synthetic violations, so a regex bug cannot make this vacuous.
import { describe, it, expect } from 'vitest';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { specifiersOf, withoutComments, UNRESOLVABLE_IMPORT, STATIC_IMPORT } from './scan';

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..', '..');
const JS = path.join(ROOT, 'resources/js');
const AUDIENCES = ['admin', 'candidate', 'employer'];
const LAYOUT_OF = { AdminLayout: 'admin', CandidateLayout: 'candidate', EmployerLayout: 'employer', PublicLayout: 'public' };

function walk(dir) {
    return fs.readdirSync(dir, { withFileTypes: true }).flatMap((e) => {
        const full = path.join(dir, e.name);
        return e.isDirectory() ? walk(full) : [full];
    });
}

function resolve(specifier, fromFile) {
    if (specifier.startsWith('.')) return path.resolve(path.dirname(fromFile), specifier);
    if (specifier.startsWith('@/')) return path.join(JS, specifier.slice(2));
    return null; // a package or an absolute URL path
}

const inside = (target, dir) => target === dir || target.startsWith(dir + path.sep);

// Which part of the app a path belongs to.
function zoneOf(file) {
    const parts = path.relative(JS, file).split(path.sep);
    if (parts[0] === 'modules' && AUDIENCES.includes(parts[1])) return { kind: 'module', audience: parts[1] };
    if (parts[0] === 'modules' && parts[1] === 'audiences') return { kind: 'registry' };
    if (parts[0] === 'components' && parts[1] === 'layouts') {
        const name = (parts[2] ?? '').replace(/\.vue$/, '');
        if (Object.hasOwn(LAYOUT_OF, name)) return { kind: 'layout', audience: LAYOUT_OF[name] };
    }
    if (parts[0] === 'components') return { kind: 'components' };
    return { kind: 'other', rel: parts.join('/') };
}

export function violationsFor(file, text) {
    const from = zoneOf(file);
    const problems = [];
    if (UNRESOLVABLE_IMPORT.test(withoutComments(text)) && ['module', 'layout', 'components', 'registry'].includes(from.kind)) {
        problems.push('a dynamic import() with a non-literal argument cannot be checked');
    }
    for (const specifier of specifiersOf(text)) {
        const target = resolve(specifier, file);
        if (!target) continue;
        const to = zoneOf(target);
        const say = (why) => problems.push(`${specifier}: ${why}`);

        if (from.kind === 'module') {
            if (to.kind === 'module' && to.audience !== from.audience) say(`module ${from.audience} imports module ${to.audience}`);
            if (to.kind === 'layout' && to.audience !== from.audience) say(`module ${from.audience} imports the ${to.audience} layout`);
        } else if (from.kind === 'layout') {
            if (to.kind === 'module' && to.audience !== from.audience) say(`${from.audience} layout imports module ${to.audience}`);
            if (to.kind === 'layout') say('a layout imports another layout');
        } else if (from.kind === 'components') {
            if (['module', 'registry', 'layout'].includes(to.kind)) say(`components import ${to.kind === 'module' ? `module ${to.audience}` : to.kind}`);
        } else if (from.kind === 'registry') {
            if (target !== path.join(JS, 'generated/pagePaths.ts')) say('the audience registry imports only generated route paths');
        } else if (to.kind === 'module') {
            // Only the router may load a cabinet's route configuration from outside that cabinet.
            const isRoutes = /\/routes(\.js)?$/.test(target);
            if (!(from.rel === 'router/records.js' && isRoutes)) say(`${from.rel} imports module ${to.audience}`);
        } else if (to.kind === 'layout' && from.rel !== 'router/records.js') {
            say(`${from.rel} imports a layout`);
        }
    }
    return problems;
}

const files = walk(JS).filter((f) => /\.(js|ts|vue|scss)$/.test(f) && !f.split(path.sep).includes('tests'));
const read = (f) => fs.readFileSync(f, 'utf8');

describe('audience isolation (the real tree)', () => {
    it('scans a meaningful number of files in every zone (so the checks below cannot pass vacuously)', () => {
        const count = (pred) => files.filter(pred).length;
        for (const a of AUDIENCES) {
            const directory = path.join(JS, 'modules', a);
            expect(files).toContain(path.join(directory, 'routes.js'));
            expect(files).toContain(path.join(directory, 'nav.js'));
            expect(count((f) => inside(f, path.join(directory, 'pages')) && f.endsWith('.vue')), `modules/${a}/pages`).toBeGreaterThan(0);
            expect(fs.existsSync(path.join(JS, 'components/layouts', `${a[0].toUpperCase()}${a.slice(1)}Layout.vue`)), `${a} layout`).toBe(true);
        }
        expect(count((f) => inside(f, path.join(JS, 'components'))), 'components').toBeGreaterThanOrEqual(10);
        expect(count((f) => zoneOf(f).kind === 'layout'), 'route layouts').toBe(4);
        expect(files.length).toBeGreaterThan(50);
    });

    it('modules/admin, candidate and employer never import each other, components know no audience, layouts import only their own module', () => {
        const offenders = files.flatMap((f) => violationsFor(f, read(f)).map((v) => `${path.relative(ROOT, f)}: ${v}`));
        expect(offenders).toEqual([]);
    });

    it('route files only import generated constants eagerly and keep views lazy', () => {
        const registry = read(path.join(JS, 'modules/audiences/index.js'));
        expect(specifiersOf(registry)).toEqual(['@/generated/pagePaths.ts']);
        expect(specifiersOf(read(path.join(JS, 'generated/pagePaths.ts')))).toEqual([]);

        for (const a of AUDIENCES) {
            const routes = read(path.join(JS, 'modules', a, 'routes.js'));
            const withoutGeneratedConstants = routes.replace(/^import \{ TranslationPermission \} from '@\/generated\/enums\/bootstrap';$/m, '');
            expect(withoutGeneratedConstants, `${a}/routes.js`).not.toMatch(STATIC_IMPORT);
            expect(routes, `${a}/routes.js`).not.toMatch(/\bexport\s+.*\bfrom\b/);
            expect(specifiersOf(routes).length, `${a}/routes.js`).toBeGreaterThan(0);
        }
    });
});

describe('the scanner itself (synthetic violations must be caught)', () => {
    const at = (rel) => path.join(JS, rel);

    it('catches a relative import from one audience module into another', () => {
        expect(violationsFor(at('modules/admin/views/UsersView.vue'), "import nav from '../../candidate/nav.js'")).toHaveLength(1);
        expect(violationsFor(at('modules/employer/nav.js'), "export { copy } from '../candidate/copy'")).toHaveLength(1);
    });

    it('catches the @/modules alias, static, dynamic, side-effect and scss forms', () => {
        const file = at('modules/candidate/routes.js');
        expect(violationsFor(file, "import x from '@/modules/employer/api'")).toHaveLength(1);
        expect(violationsFor(file, "const v = () => import('@/modules/admin/views/AdminPlaceholderView.vue')")).toHaveLength(1);
        expect(violationsFor(file, "import '@/modules/admin/setup'")).toHaveLength(1);
        expect(violationsFor(file, "require('../admin/api')")).toHaveLength(1);
        expect(violationsFor(at('modules/admin/views/X.vue'), "<style lang=\"scss\">@use '../../employer/theme';</style>")).toHaveLength(1);
    });

    it('catches a module that imports another audience\'s layout, and layouts that cross over', () => {
        expect(violationsFor(at('modules/admin/routes.js'), "() => import('@/components/layouts/CandidateLayout.vue')")).toHaveLength(1);
        expect(violationsFor(at('components/layouts/AdminLayout.vue'), "import { navSections } from '@/modules/candidate/nav'")).toHaveLength(1);
        expect(violationsFor(at('components/layouts/PublicLayout.vue'), "import { copy } from '@/modules/admin/copy'")).toHaveLength(1);
        expect(violationsFor(at('components/layouts/EmployerLayout.vue'), "import X from './AdminLayout.vue'")).toHaveLength(1);
    });

    it('catches components that reach into an audience, the registry or a layout', () => {
        expect(violationsFor(at('components/ui/StatCard.vue'), "import { copy } from '@/modules/admin/copy'")).toHaveLength(1);
        expect(violationsFor(at('components/tables/DataTable.vue'), "import { cabinetOf } from '../../modules/audiences'")).toHaveLength(1);
        expect(violationsFor(at('components/ui/X.vue'), "import L from '@/components/layouts/AdminLayout.vue'")).toHaveLength(1);
    });

    it('catches imports of an audience module from stores, views and App, and anything inside the registry', () => {
        expect(violationsFor(at('stores/auth.js'), "import { navSections } from '@/modules/admin/nav'")).toHaveLength(1);
        expect(violationsFor(at('views/HomeView.vue'), "import Admin from '../modules/admin/views/AdminPlaceholderView.vue'")).toHaveLength(1);
        expect(violationsFor(at('modules/audiences/index.js'), "import { x } from './helpers'")).toHaveLength(1);
        expect(violationsFor(at('views/HomeView.vue'), "import L from '@/components/layouts/PublicLayout.vue'")).toHaveLength(1);
    });

    it('refuses an import whose target cannot be read statically', () => {
        expect(violationsFor(at('modules/admin/routes.js'), 'const load = (n) => import(`./views/${n}.vue`)')).toHaveLength(1);
        expect(violationsFor(at('modules/admin/routes.js'), 'const load = (n) => import(n)')).toHaveLength(1);
    });

    it('allows what is allowed', () => {
        const ok = [
            [at('modules/admin/routes.js'), "() => import('@/components/layouts/AdminLayout.vue')"],
            [at('modules/admin/routes.js'), "() => import('./views/AdminPlaceholderView.vue')"],
            [at('modules/admin/routes.js'), "() => import('@/views/Employer/EmployerDashboard.vue')"],
            [at('modules/admin/views/AdminPlaceholderView.vue'), "import PageHeader from '@/components/layouts/PageHeader.vue'; import { copy } from '../copy'; import { adminApi } from '../api'"],
            [at('modules/admin/api.js'), "import api from '@/services/api'"],
            [at('modules/admin/views/X.vue'), "import { useAuthStore } from '@/stores/auth'; import { pathIsActive } from '@/modules/audiences'; import { x } from '@/modules/jobs/api'"],
            [at('components/layouts/AdminLayout.vue'), "import { navSections } from '@/modules/admin/nav'; import SkipLink from '@/components/navigation/SkipLink.vue'; import { visibleNav } from '@/modules/audiences'"],
            [at('components/layouts/PublicLayout.vue'), "import { CABINET_LABEL_KEYS } from '@/modules/audiences'; import Footer from '@/components/layout/Footer.vue'"],
            [at('components/ui/StatCard.vue'), "import { defaults } from '../copy'; import StateBlock from '../feedback/StateBlock.vue'"],
            [at('stores/auth.js'), "import { cabinetOf } from '@/modules/audiences'"],
            [at('router/records.js'), "import { adminRoutes } from '@/modules/admin/routes'; import PublicLayout from '@/components/layouts/PublicLayout.vue'"],
        ];
        for (const [file, text] of ok) expect(violationsFor(file, text), `${path.relative(JS, file)}: ${text}`).toEqual([]);
    });

    it('ignores imports that are only mentioned in comments', () => {
        const text = "// loads views with import('./x') lazily\n/* import y from '../../candidate/y' */\nconst a = 1;";
        expect(specifiersOf(text)).toEqual([]);
        expect(violationsFor(at('modules/admin/routes.js'), text)).toEqual([]);
    });

    it('recognises a static import in a routes file (and not a lazy one)', () => {
        expect("import AdminLayout from '@/components/layouts/AdminLayout.vue'\nexport const r = []").toMatch(STATIC_IMPORT);
        expect("import{a}from'./x'").toMatch(STATIC_IMPORT);
        expect("import './side-effect'").toMatch(STATIC_IMPORT);
        expect("export const r = [{ component: () => import('./x.vue') }]").not.toMatch(STATIC_IMPORT);
        expect("  component: () =>\n    import('./x.vue')").not.toMatch(STATIC_IMPORT);
    });

    it('reads every kind of specifier', () => {
        const text = "import a from './a'; export * from './b'; import './c'; const d = () => import('./d'); const e = require('./e');\n@use './f';";
        expect(specifiersOf(text).sort()).toEqual(['./a', './b', './c', './d', './e', './f']);
    });
});
