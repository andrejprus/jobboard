# Environment and package compatibility (agent P0-B)

Date of research: 2026-12-09. Project: Laravel 13.46.0, PHP 8.6.0 (EnvKit static-php-cli build), SQLite only,
Vue 3.5.47, Vite 8.4.2, Vitest 5.1.2, Tailwind 4.3.5, Node 26.14.0, npm 12.2.3, Composer 2.11.3.

Method. Nothing was installed in the project. Backend experiments ran in a scratch copy of the app (`vendor/` cloned,
real `composer require --no-scripts`, then real runs of phpstan, rector, scramble, lang:add, phpunit). Frontend experiments ran
in a scratch copy with the project's `node_modules` cloned (real `npm install --ignore-scripts`, then real vue-tsc, vite build,
vitest, eslint, stylelint, knip, storybook build, playwright). Evidence labels used below:

- RAN = executed in the scratch copy with PHP 8.6.0 / Node 26.14.0 and the output was observed.
- RESOLVED = `composer require --dry-run` / `npm install --dry-run` (or a real install) resolved without conflict; the package was not run.
- DOCS = read from a README, registry metadata or release page; not executed.

Scratch location (not part of the project): a temporary scratch directory outside the repository, with subfolders
(`full/` backend probe, `fe-full/` frontend probe, `run-*/out.txt` composer dry-run logs, `ndry/*/out.txt` npm dry-run logs).

---------------------------------------------------------------------------------------------------

## 0. Headline findings

1. PHP 8.6 on GitHub runners: available. `shivammathur/setup-php` (v2.40.0) lists `8.6` as Stable for GitHub-hosted runners, and the
   rollout issue #1161 (closed 2026-12-08) says stable 8.6.0 builds exist for all supported OS. It is one day old; see section 4.
2. Node 26 on GitHub runners: available. `actions/setup-node` v7.2.0 and the `actions/node-versions` manifest contain 26.14.0
   for linux-x64, darwin-arm64 and win32-x64.
3. Pest cannot be installed next to the project's PHPUnit 13.5.2 (every Pest 5.x release conflicts with PHPUnit above 13.4.7).
   Architecture tests: use plain PHPUnit + `nikic/php-parser` (zero new packages).
4. TypeScript 7.0.2 is `latest` on npm but is unusable here: `vue-tsc` 3.4.1 crashes with it (RAN) and `typescript-eslint` 8.75.0
   peers `typescript <6.1.0`. Use `typescript ~6.0.3`.
5. `@vee-validate/zod` 4.15.1 needs `zod ^3.24`; it fails to install with zod 4 (RAN: ERESOLVE). vee-validate 4.15.1 has no built-in
   Standard Schema support. Verdict: SKIP vee-validate, use zod 4 plus an in-house form composable.
6. `lucide-vue-next` is deprecated on npm ("use @lucide/vue"). All 23 requested icon names exist in `@lucide/vue` 1.89.0.
7. SQLite 3.45.2 with FTS5 and the trigram tokenizer works; trigram cannot match terms under 3 characters (so `C#`, `Go`, `AI`
   need a LIKE fallback) and `remove_diacritics` does not fold `Ł`, `ß`, `Œ`.
8. No PHP coverage driver is enabled by default (pcov and xdebug absent from `php -m`), but `pcov.so` ships with this PHP and loads per process with `-d extension=pcov.so`; a real coverage run worked (section 4.1).

---------------------------------------------------------------------------------------------------

## 1. Decision table: backend (composer)

Verdicts: INSTALL / SKIP / DEFER (DEFER = works, but install only when a named trigger occurs). Dev means `--dev`.

| Package | Version / constraint | Verdict | Reason | Evidence |
|---|---|---|---|---|
| laravel/sanctum | ^4.5 (locked 4.5.0) | KEEP (already installed) | Already the SPA auth layer. | `composer.lock`: v4.5.0 on Laravel 13.46.0 |
| laravel/pint | ^1.32.3 (locked 1.32.3) | KEEP (already installed) | Runs on PHP 8.6. `pint --test app` currently reports style diffs in 10 files (existing code, not a compat problem). | RAN in scratch |
| laravel/scout | 11.11.0 (`^11.11`) | SKIP | Scout's `DatabaseEngine` on SQLite is `LIKE '%q%'` OR-ed over columns (full-text branches are `pgsql` tsvector or `whereFullText`); no FTS5 and no ranking on SQLite; its trigram option is PostgreSQL `pg_trgm` only (`DatabaseEngine` lines 357-402). It adds observers/index sync and still needs the same hand-written SQL for anything better than the existing `BooleanSearch`. A hand-written FTS5 service (virtual table + triggers + `bm25()`) wins. | RESOLVED + source read: `vendor/laravel/scout/src/Engines/DatabaseEngine.php` lines 264-402 (package installed in a scratch copy, not run) |
| spatie/laravel-query-builder | 7.3.10 (`^7.3`) | SKIP | Resolves fine (adds only spatie/laravel-package-tools). Its `filter[x]`/`sort`/`include` conventions would replace the project's own request contract (boolean search, cursor feed, role-specific filters). Own Filter classes plus FormRequests are clearer and need no dependency. | RESOLVED |
| spatie/laravel-data | 4.23.1 (`^4.23`) | SKIP | Adds 9 packages (phpdocumentor reflection stack, php-structure-discoverer) to get DTOs. Readonly PHP 8.6 classes + FormRequest + JsonResource cover it. If TS types are wanted, generate them from OpenAPI (Scramble), not from Data. | RESOLVED |
| spatie/laravel-permission | 8.6.0 (`^8.6`) | SKIP | Creates 5 tables (permissions, roles, model_has_permissions, model_has_roles, role_has_permissions) plus a cache layer for three fixed roles. The app already has `users.role` + `EnsureUserHasRole` middleware. Use a backed PHP enum for role + Policies. | RESOLVED + migration stub read |
| spatie/laravel-translatable | 6.15.0 (`^6.15`) | SKIP | Stores translations in JSON columns per attribute; this fights FTS5 indexing and unique slugs. Job content is single-language user text; UI strings belong in `lang/` + vue-i18n. Reconsider only if one job must be published in several languages. | RESOLVED |
| dedoc/scramble | 0.13.55 (`^0.13.55`), dev | INSTALL | Generates OpenAPI from routes + FormRequests + Resources with no annotations. 2 helper packages (spatie/laravel-package-tools, phpstan/phpdoc-parser). Gives a contract artifact for API tests and optional TS type generation. Docs routes (`/docs/api`, `/docs/api.json`) are open only when `APP_ENV=local`; elsewhere the `viewApiDocs` Gate must allow (`RestrictedDocsAccess` middleware, else 403), and the package is absent in `--no-dev` installs. | RAN: `php artisan scramble:export` on Laravel 13.46 / PHP 8.6 produced OpenAPI 3.1.2 with 24 paths, 30 operations, 13 schemas (10 warnings only because the scratch DB had no migrations: run `migrate` first) |
| larastan/larastan + phpstan/phpstan | larastan 3.16.0, phpstan 2.4.0 (`^3.16`), dev | INSTALL | Static analysis on PHP 8.6 works. First run at level 5 on `app/` found 22 genuine issues (undefined relation methods on `Model`, always-true `instanceof`, wrong closure types). PHPStan comes only through larastan (+ iamcal/sql-parser). | RAN: `phpstan analyse` level 5 in scratch |
| rector/rector + driftingly/rector-laravel | 2.9.4 / 2.7.3 (`^2.9`, `^2.7`), dev | DEFER | Works on PHP 8.6 (RAN: dry-run proposed edits in 19 of 29 files, e.g. validation strings to arrays, `declare(strict_types=1)`, closure return types; a Laravel 13 set `laravel130.php` exists). It is a one-shot refactoring tool, not a gate: some proposals are opinionated (made `scopeActive` protected). Install only when a concrete mechanical migration is queued; always `--dry-run`, review the diff, never in CI. Pulls an abandoned package (`symplify/rule-doc-generator-contracts`, Composer warning). | RAN |
| laravel/telescope | 5.29.0 | SKIP | By default it stores entries in database tables on each request (extra SQLite writes) and is a debug UI. `Model::preventLazyLoading()`, `preventAccessingMissingAttributes()` and `shouldBeStrict()` exist in Laravel 13 (verified) and test-time query counting cover the need. | RESOLVED + `method_exists` check on the installed framework |
| laravel/pulse | 1.12.0 | SKIP | Pulls Livewire 4.4.12 + sql-formatter and creates `pulse_values/pulse_entries/pulse_aggregates`; a second UI stack for a production dashboard nobody asked for. Use in-process measurement. | RESOLVED + migration read |
| laravel-lang/lang (+ laravel-lang/publisher) | 20.1.0 (`^20.1`), dev | INSTALL | Covers all eleven locales for framework `validation`, `auth`, `pagination`, `passwords`; supports Laravel 12 and 13 (`illuminate/* ^12.0 \|\| ^13.0`). `lang:add` copies the files into `lang/`; commit them. See the locale check in section 5.1. | RAN: `php artisan lang:add en lt ru pl lv et uk de fr es it` |
| Architecture tests | `nikic/php-parser ^5.10` (dev; already in the lock via psysh, v5.10.0) | INSTALL | Plain PHPUnit 13 test that walks `app/` with php-parser: zero new packages, runs inside `artisan test`. | RAN: PHPUnit 13.5.2 test failed correctly on `AuthController` importing the `DB` facade; php-parser parsed all 29 app files |
| pestphp/pest (+ pest-plugin-arch) | 5.4.0 | SKIP | Cannot be installed: Pest 4.x requires PHPUnit ^12.5; every Pest 5.x release conflicts with PHPUnit above 13.2.4-13.4.7 while the project requires `^13.5.2`. Using it means downgrading PHPUnit and changing the runner. | RAN: `composer require --dev pestphp/pest` fails (exit 2); `pest-plugin-arch` alone installs but is useless without Pest |
| phpat/phpat | 0.12.5 | DEFER | Declarative rules inside the PHPStan run; costs exactly one package once larastan is installed. RAN with a 2-rule file (one rule fired on `AuthController`). Choose it over hand-written php-parser tests only if rules grow beyond roughly 10. Not both. | RAN |
| deptrac/deptrac | 4.7.3 | SKIP | 15 new packages (symfony 8.2 DI/config/yaml, phpstan). Heaviest option. | RESOLVED |

Install count: the final backend batch adds 17 packages (11 are laravel-lang's tree, 3 larastan/phpstan, 3 scramble); see section 5.1.

## 2. Decision table: frontend (npm)

### 2.1 Core tooling and the original list

| Package | Version / constraint | Verdict | Reason | Evidence |
|---|---|---|---|---|
| typescript | `~6.0.3` (6.0.3), dev | INSTALL | Pin the minor. `latest` is 7.0.2 (native port) and breaks `vue-tsc` and `typescript-eslint`. | RAN: vue-tsc 3.4.1 works with 6.0.3 and prints type errors; with 7.0.2 it throws `ERR_PACKAGE_PATH_NOT_EXPORTED ./lib/tsc`. `typescript-eslint@8.75.0` peer `>=4.8.4 <6.1.0` |
| vue-tsc | `^3.4.1`, dev | INSTALL | Type-checks `.vue` SFCs. Peer `typescript >=5.0.0` (nominal; the real limit is above). | RAN: 0 errors on the probe (3 SFC/TS files importing reka-ui, vue-i18n, vue-query, zod 4, lucide) |
| @vue/tsconfig | `^0.9.1`, dev | INSTALL | Maintained base tsconfig for Vue + Vite (`tsconfig.dom.json`). Peers `typescript >=5.8`, `vue ^3.4`. | RAN (extended in the probe tsconfig) |
| @types/node | `^26`, dev | INSTALL | Needed once `vite.config.ts` or tests import `node:*`. | RAN |
| vue-i18n | `^11.4.27` (11.4.27) | INSTALL | Peer `vue ^3.0.0`; engines node >=22. The runtime message compiler in the bundle contains no `new Function`/`eval` (0 hits in the built output), so no CSP `unsafe-eval` is needed. | RAN: built bundle grep; vitest mount with `createI18n` |
| @intlify/unplugin-vue-i18n | 11.2.9 | DEFER | Only for precompiling messages to drop the 36 kB (rendered) message compiler or for `<i18n>` blocks. Peer includes `vite ^8`. Not needed to start; lazy-load per-locale JSON with `import()`. | RESOLVED |
| @tanstack/vue-query | `^5.108.7` | INSTALL | Server state (cache, retry, dedupe, `useInfiniteQuery` for the cursor feed). Peer `vue ^2.6 \|\| ^3.3`. Rule: Pinia only for client/session state. | RAN: mounted in a vitest test |
| zod | `^4.6.7` (4.6.7) | INSTALL | Runtime schemas for forms and API-response guards; Standard Schema compatible. About 130 kB rendered in the probe: import from `zod` only in code that needs it; `zod/mini` exists if size matters. | RAN |
| vee-validate (+ @vee-validate/zod) | 4.15.1 | SKIP | Last 4.x release was 2025-06; no Standard Schema support (no `~standard` in the dist); `@vee-validate/zod@4.15.1` peers `zod ^3.24.0`. v5 exists only as `5.0.0-beta.0` (not allowed). Use zod 4 `safeParse` plus a small in-house `useForm` composable (state, touched, submit, 422-to-field-errors). | RAN: `npm install vee-validate @vee-validate/zod zod@4` gives ERESOLVE (`peer zod@"^3.24.0" from @vee-validate/zod@4.15.1`) |
| eslint | `^10.16.0`, dev | INSTALL | Flat config. Engines `^20.19 \|\| ^22.13 \|\| >=24`. | RAN |
| @eslint/js, globals | `^10.0.1`, `^17.15.0`, dev | INSTALL | Flat-config building blocks. | RAN |
| eslint-plugin-vue | `^10.13.0`, dev | INSTALL | Peers eslint ^10, vue-eslint-parser ^10.4.2 (auto-installed). | RAN |
| typescript-eslint | `^8.75.0`, dev | INSTALL | Hand-wired in flat config; `@vue/eslint-config-typescript` is not needed (SKIP, one fewer package). | RAN |
| @intlify/eslint-plugin-vue-i18n | `^4.5.1`, dev | INSTALL | `no-raw-text` is the useful rule: the exact config in section 5.2 run over `resources/js` and `tests/js` exited 1 with 284 problems (7 errors: multi-word component names `Profile`/`Footer`, unused variables; 277 warnings, nearly all hard-coded UI text); `no-missing-keys` guards locale files. Peer `eslint ^8 \|\| ^9 \|\| ^10`. Transitive `glob@10.5.0` prints a deprecation warning (dev only). | RAN on the existing `HomeView.vue`/`App.vue` |
| eslint-config-prettier | `^10.2.0`, dev | INSTALL | Last entry of the flat config; switches off stylistic rules that Prettier owns. | RAN |
| prettier | `^3.10.2`, dev | INSTALL | Formats js/ts/vue/css/scss. Do not use the `4.0.0-alpha` tag. `prettier-plugin-tailwindcss` is not requested (SKIP unless class sorting is wanted). | RAN (`prettier --check`) |
| stylelint | `^18.2.0`, dev | INSTALL | Engines `^22.22.2 \|\| ^24.15 \|\| >=26`. | RAN |
| stylelint-config-standard-scss | `^18.0.0`, dev | INSTALL | Covers `.scss` and `.css`. Peer `stylelint ^18`. | RAN |
| stylelint-config-standard-vue + postcss-html | `^2.0.0` + `^2.0.1`, dev | INSTALL | Vue SFC `<style>` blocks via the `/scss` export. npm auto-installs the peers `stylelint-config-html`, `-recommended-vue`, `-standard`, `-recommended-scss`. Tailwind 4 at-rules (`@theme @source @plugin @utility @variant @custom-variant @apply`) must be added to `scss/at-rule-no-unknown.ignoreAtRules` and `at-rule-no-unknown` set to `null`. | RAN: `stylelint "resources/**/*.{css,scss,vue}"` found 1 style issue in `tailwind.css`, no at-rule false positives with the config in section 5 |
| vitest, @vitest/coverage-v8, jsdom, @vue/test-utils | installed (5.1.2 / 5.1.2 / 31.0.1 / 2.6.0) | KEEP | Vitest 5.1.2 peers `vite ^6.4 \|\| ^7 \|\| ^8`, node `^22.12 \|\| ^24 \|\| >=26`. `.ts` tests work once `vitest.config.js` `include` allows `{js,ts}`. | RAN: 17 files / 163 tests passed after the new packages were installed (16 project files plus one probe `.ts` test that mounts a reka-ui + vue-i18n + vue-query component) |
| @playwright/test | `^1.65.2`, dev | INSTALL | E2E in a real browser. Engines node >=20. | RAN: Chromium 159 launched headless (section 4.3) |
| @axe-core/playwright | `^4.14.1`, dev | INSTALL | The accessibility checker that works with real layout/colour. Gotcha: use `browser.newContext()` then `context.newPage()` (`browser.newPage()` throws "Please use browser.newContext()"). `axe-core` comes with it. | RAN: found `button-name`, `image-alt` on a deliberately bad page |
| vitest-axe | 0.1.0 | SKIP | Last published 2025-01; jsdom has no layout, so colour-contrast checks are meaningless there. `@axe-core/playwright` covers it. | RESOLVED + registry date |
| pinia | installed ^4.1.0 | KEEP | Peers `vue ^3.5.11`, `typescript >=5.6`, `@vue/devtools-api ^8.2.1` all satisfied. | npm ls clean |
| @vitejs/plugin-vue | installed ^6.1.1 | KEEP | Peers `vue ^3.2.25 \|\| ^3.6.0-rc.15`, `vite ^5 .. ^8`. Handles `<script setup lang="ts">`. | RAN |
| laravel-vite-plugin | installed ^3.2.1 | KEEP | Peer `vite ^8`. Accepts `.ts` entries and a `vite.config.ts`. | RAN: `vite build -c vite.probe.config.ts` with `input: ['resources/js/probe/probe.ts', 'resources/css/tailwind.css']`: 3061 modules, built in 260 ms, manifest written |

### 2.2 Scope extension (modernization libraries)

| Package | Version / constraint | Verdict | Reason | Evidence |
|---|---|---|---|---|
| reka-ui | `^2.12.0` (2.12.0, MIT) | INSTALL | The single headless primitive set: Dialog, Popover, DropdownMenu, Select, Combobox, Tabs, Tooltip, Checkbox, Progress, Calendar. Peer `vue >= 3.5.22` (project has 3.5.47). Its own deps include `@vueuse/core ^14.1`, `@internationalized/date`, `@tanstack/vue-virtual`, `@floating-ui/vue`. | RAN: type-checked, bundled (about 75 kB rendered for Dialog parts), mounted in vitest |
| @lucide/vue | `^1.89.0` (ISC) | INSTALL | Replaces `@heroicons/vue` (remove after migration). `lucide-vue-next@1.0.0` is deprecated on npm ("Please use @lucide/vue instead"). All 23 requested names are exported; three are aliases in this version: `Building2` (alias of `BuildingComplex`), `TriangleAlert` (alias of `TriangleExclamationPoint`), `CircleHelp` (alias of `CircleQuestionMark`). They resolve today. | RAN: export list of the 1.89.0 `.d.ts` checked name by name |
| class-variance-authority | `^0.7.1` | INSTALL | Variant API for Button/Badge. Zero deps, stable since 2024-11. | RAN |
| clsx | `^2.1.1` | INSTALL | Conditional class strings (the `cn()` helper). | RAN |
| tailwind-merge | `^3.7.3` | INSTALL | Resolves conflicting utilities; the 3.x line is the Tailwind 4 one. About 59 kB rendered (the largest small dependency). | RAN: `cn('p-4','p-2') === 'p-2'` in vitest |
| @vueuse/core | `^14.1.0` (resolves 14.4.0) | INSTALL | `useDebounceFn`, `useIntersectionObserver` (infinite scroll), `useMediaQuery`, `useStorage`; replaces lodash for debounce/throttle. Pinned to major 14 on purpose: reka-ui depends on `@vueuse/core ^14.1.0`, so npm keeps a single copy (RAN: `npm ls` shows one deduped 14.4.0). 15.1.0 is the registry latest; moving to 15 would duplicate it until reka-ui moves. | RAN |
| vue-sonner | `^2.0.9` | INSTALL | The one toast library (accessible live region, stacking, promise toasts). reka-ui's Toast is a primitive that would need the stack UI built by hand. Peers are optional Nuxt only. Last release 2025-10 (stable). | RAN: bundled (about 41 kB rendered) and mounted |
| @fontsource-variable/inter | `^5.3.1` (SIL OFL-1.1) | INSTALL | The app declares `--font-sans: 'Inter'` in `tailwind.css` but loads no font file at all (no `@font-face`, no link in `app.blade.php`), so Inter only renders if installed on the visitor's device. Self-hosting also avoids a third-party font CDN (privacy for EU locales). Ships WOFF2 variable files with `unicode-range` splits: latin (48 kB), latin-ext (85 kB, covers pl/lt/lv/et/de/fr/es/it diacritics), cyrillic (19 kB) and cyrillic-ext (26 kB) for ru/uk, plus greek, greek-ext, vietnamese. Import `@fontsource-variable/inter/wght.css` and set `--font-sans: 'Inter Variable', ...`. | RAN: tarball contents listed; vite build emitted all 7 WOFF2 files with hashes |
| @tanstack/vue-table | 9.3.1 | DEFER | Native `<table>` plus server-side sort/pagination is enough for the current screens (candidate list, applications). Install when a screen needs column visibility, row selection and client-side sorting together. Peer `vue >=3.2`. | RESOLVED (+3 packages) |
| @tanstack/vue-virtual | 3.13.58 | DEFER | Pages are cursor-paginated; virtualise only if a list exceeds hundreds of DOM rows. Already present transitively through reka-ui. | RESOLVED |
| @internationalized/date | 3.12.4 | DEFER | Only for date pickers; reka-ui already depends on it, so Calendar/DatePicker work without a direct dependency. Add it directly only when app code imports it. | RESOLVED |
| libphonenumber-js | 1.13.18 | SKIP | No phone field exists in `resources/js`, `app/` or migrations (searched). | RESOLVED, source searched |
| @tiptap/vue-3 + @tiptap/starter-kit (+ @tiptap/pm) | 3.35.2 | DEFER | Job descriptions are plain `string` today and no template uses `v-html`. Rich text is a product decision; if chosen, load the editor lazily, store sanitized HTML server-side, and add dompurify. +45 packages. | RESOLVED |
| dompurify | 3.5.1 | SKIP (for now) | There is no `v-html` anywhere in `resources/js`. Install together with Tiptap only if rendering stored HTML. | RESOLVED, source searched |
| date-fns | 4.4.0 | SKIP | `Intl.DateTimeFormat` / `Intl.RelativeTimeFormat` / `Intl.PluralRules` cover display needs in all eleven locales with no bundle cost. | RESOLVED |
| embla-carousel-vue | 8.6.0 | SKIP | No carousel in a job board; CSS scroll-snap suffices. Last release 2025-04. | RESOLVED |
| chart.js + vue-chartjs | 4.6.3 + 5.3.7 | DEFER | Only when an employer analytics screen is specified (the icon list hints at one). Single chart library: Chart.js; lazy-load the route and register only the controllers used. +3 packages. | RESOLVED |
| cropperjs | 2.3.1 | DEFER | No cropping requirement; crop/resize server-side first. v2 is web components (+12 packages). | RESOLVED |
| pdfjs-dist | 6.5.438 | DEFER | A resume can open in the browser's native viewer in a new tab at zero cost; DOC/DOCX cannot be previewed anyway. If an in-page preview is required: lazy-load. Verified with Vite 8: `await import('pdfjs-dist')` is split into its own chunk (444 kB, 133.6 kB gzip) and the worker imported with `?url` becomes a separate 1.27 MB asset; the main chunk stays at 342 kB. v6 types require `getDocument({ url })`. Engines node >=22.13. | RAN: vite build |
| @uppy/core, dashboard, xhr-upload, vue | 6.3.2 / 6.0.3 / 6.0.1 / 4.0.1 | SKIP | One resume upload of at most 2 MB (`max:2048` in `ApplicationController`). A native file input plus axios `onUploadProgress` gives progress with no dependency (+25 packages avoided). | RESOLVED |
| nprogress | 0.2.0 | SKIP | Unmaintained since 2015, injects global CSS. A 30-line `RouteProgress` component on `router.beforeEach/afterEach` (or reka-ui `Progress`) does the job. | registry date |
| vite-plugin-pwa | 2.0.0 | SKIP | Peer includes `vite ^8` and a build works (RAN: generateSW, 25 precache entries, 2,020 KiB, with the pdf worker precached), but an installable/offline app is not requested and a service worker adds cache-invalidation risk in a Laravel-served SPA. | RAN |
| storybook + @storybook/vue3-vite + addon-docs + addon-a11y | 11.0.3 | DEFER | Verified compatible with Vite 8.4.2, TS 6.0.3, Node 26: a story with `autodocs` built successfully (`storybook build`). Costs +62 packages. Install after the reka-ui/CVA component kit exists. In Storybook 11 interaction testing is the core `storybook/test` export (there is no separate `addon-interactions` to install); `@storybook/addon-vitest` (peers vitest ^4 \|\| ^5, optional) is only for running stories under Vitest. Playwright + axe stays the accessibility gate. | RAN: `storybook build` exit 0; RESOLVED for peers |
| knip | `^6.54.0`, dev | INSTALL | Finds unused files, exports and dependencies; valuable during a refactor (it already flagged unused packages and an unused export in the probe). Engines `^20.19 \|\| >=22.12`. | RAN |
| web-vitals | 6.2.3 | SKIP | Only useful with a collector endpoint and production traffic. Use Playwright/Lighthouse in the program. | RESOLVED |
| rollup-plugin-visualizer | `^7.3.0`, dev | INSTALL | Works under Vite 8 (rolldown is a listed optional peer). Use `template: 'raw-data'` JSON or the HTML treemap; enable only with `ANALYZE=1`. | RAN: produced `stats-probe.json`; per-package sizes extracted from it |
| vite-bundle-visualizer | 1.2.1 | SKIP | A 2024 wrapper around the same plugin; the plugin above is the maintained path. | RESOLVED, registry date |
| Intl polyfills | none | SKIP | No polyfill expected: with Tailwind 4's browser floor (section 4.4) `Intl.PluralRules`, `RelativeTimeFormat`, `ListFormat`, `DisplayNames`, `Segmenter` and `NumberFormat` are available. Avoid `Intl.DurationFormat` (newer than that floor). This browser-support statement is from general knowledge of MDN/caniuse, not tested here. | not tested |
| Filament | 5.12.5 (2026-12-06) | SKIP | Resolves on Laravel 13 / PHP 8.6 (requires php ^8.2, `illuminate/contracts ^11.28 \|\| ^12 \|\| ^13`, Livewire ^4.4.9) but adds 35 packages and a second UI stack (Livewire + Alpine + Blade, own Tailwind theme build, own auth screens). The owner does not want Vue components duplicated; build admin screens as role-gated routes in the existing Vue SPA with the same reka-ui kit and JSON API (documented by Scramble). | RESOLVED only (`composer require filament/filament --dry-run`), not run |

## 3. One library per job (so a later agent installs exactly one)

| Job | Use | Do not install |
|---|---|---|
| Dialogs, menus, selects, popovers, tabs, tooltips, checkboxes, comboboxes | reka-ui | any second headless/UI kit, Filament, Headless UI |
| Toasts | vue-sonner | reka-ui `Toast`, notyf, etc. |
| Icons | @lucide/vue (remove `@heroicons/vue` after migrating) | lucide-vue-next (deprecated), a second icon set |
| Class composition | clsx + tailwind-merge (`cn`) + class-variance-authority (variants) | tailwind-variants (would overlap with cva) |
| Server state (fetch cache, pagination, infinite feed) | @tanstack/vue-query | server data inside Pinia stores |
| Client/session state | pinia (installed) | a second store |
| Forms and validation | zod 4 + in-house `useForm` composable; Laravel 422 is authoritative | vee-validate, @vee-validate/zod, vuelidate |
| Tables | native `<table>` now; @tanstack/vue-table when needed (DEFER) | ag-grid or other grids |
| Date/number/relative-time formatting | built-in `Intl.*` | date-fns, dayjs, moment |
| Utilities (debounce, media query, intersection observer, storage) | @vueuse/core (and drop lodash once unused) | lodash additions |
| Charts | chart.js + vue-chartjs (DEFER) | a second chart library |
| File upload | native `<input type=file>` + axios `onUploadProgress` | Uppy |
| Route progress | tiny in-house component or reka-ui `Progress` | nprogress |
| PDF preview | browser-native viewer; pdfjs-dist only if in-page (lazy) | pdf.js wrappers |
| Rich text | none now; Tiptap (+ dompurify) if decided | a second editor |
| Fonts | @fontsource-variable/inter | Google Fonts CDN |
| i18n | vue-i18n 11 (+ eslint plugin); unplugin only if precompiling pays off | other i18n libs |
| Bundle analysis | rollup-plugin-visualizer | vite-bundle-visualizer |
| Dead-code detection | knip | ts-prune and similar |
| Unit/component tests | vitest + @vue/test-utils (installed) | jest |
| E2E + accessibility | @playwright/test + @axe-core/playwright | vitest-axe, cypress |
| Component docs | Storybook 11 (DEFER) | Histoire and similar |
| OpenAPI | Scramble (backend); `openapi-typescript` is not yet decided (DEFER; generates TS types from `docs/api.json`) | Spatie Data for TS types |

---------------------------------------------------------------------------------------------------

## 4. Environment facts (observed)

### 4.1 SQLite and FTS5 with the project's PHP 8.6.0 (`pdo_sqlite`, RAN)

- `SELECT sqlite_version()` is `3.45.2`. PHP reports "SQLite Library 3.45.2" for both `pdo_sqlite` and `sqlite3`.
- Compile options include `ENABLE_FTS3`, `ENABLE_FTS4`, `ENABLE_FTS5`, `ENABLE_MATH_FUNCTIONS`; no ICU (`icu_load_collation` does not exist).
  Modules: `fts3, fts4, fts5, fts5vocab, json_each, json_tree, rtree, geopoly`.
- Statements that succeeded: `CREATE VIRTUAL TABLE t USING fts5(a, tokenize='trigram')`; `trigram` with `case_sensitive 0 remove_diacritics 1`
  (this option needs SQLite >= 3.45.0); `unicode61 remove_diacritics 1` and `2`; `porter unicode61`; `detail=none`; contentless and external-content tables
  (`content='src', content_rowid='id'`); `prefix='2 3'`; `contentless_delete=1`; `fts5vocab`.
- Trigram `MATCH` (phrase-quoted terms) on `Laravel Developer`, `C# Developer`, `C++ Engineer`, `Save 100% on tools`, `Go`, `C`, `AI`:

  | Query | Rows returned |
  |---|---|
  | `"aravel"` | Laravel Developer |
  | `"laravel"` (case-insensitive) | Laravel Developer |
  | `"Lar"` (3 chars) | Laravel Developer |
  | `"C++"` (3 chars) | C++ Engineer |
  | `"100%"` | Save 100% on tools |
  | `"C#"` (2 chars) | none |
  | `"Go"`, `"AI"`, `"C"` (1-2 chars) | none |

  Conclusion: trigram cannot match anything under 3 characters. For such terms (and for `C#`, `Go`, `R`, `AI`), fall back to `LIKE`:
  `WHERE a LIKE '%C#%'` on the trigram table's column returned `C# Developer` correctly (full scan for <3 chars, no index help).
  Note that `LIKE` is a substring match: `LIKE '%AI%'` also returned `Šiauliai Žalgiris`.
- Diacritics. Plain trigram does not fold them (`cafe` does not find `Café`, `Krakow` does not find `Kraków`). `trigram remove_diacritics 1` and `unicode61 remove_diacritics 2` both fold the cases tested: `cafe`, `muller`, `Krakow` (Polish ó), `zal`/`azuolynas`/`siauliai` (Lithuanian), `kenins` (Latvian), `oismae` (Estonian), `nandu` (Spanish ñ), `francais` (French ç).
  Not folded by either: `Ł/ł` (`lodz` does not find `Łódź`), `ß` (`strasse` does not find `Straße`), `Œ` (`oeuvre` does not find `Œuvre`), and no cross-script transliteration (`Kyiv` does not find `Київ`; Cyrillic itself matches).
  Plan for app-level normalisation (for example transliteration of both the indexed text and the query) for pl/de/fr.
- `unicode61` treats `#` and `+` as separators: `"C#"` becomes token `c` and returns `C# Developer`, `C++ Engineer` and `C` (false positives).
  With `tokenize="unicode61 remove_diacritics 2 tokenchars '#+.'"` the terms `C#`, `C++`, `.NET`, `node.js` match exactly, but `net` no longer finds `.NET`/`ASP.NET`.
- Laravel 13 `Schema::dropAllTables()` (used by `migrate:fresh`/`db:wipe`) drops an external-content FTS5 table with its triggers and all five shadow tables, and the table can be recreated afterwards (RAN against a scratch SQLite file).
- Version risk for other hosts: FTS5 trigram needs SQLite >= 3.34; `trigram remove_diacritics` needs >= 3.45; `contentless_delete` needs >= 3.43. This PHP build has 3.45.2, but CI runners and production hosts use their own SQLite. Guard the FTS migration (fail loudly if FTS5 or the tokenizer is missing) and add a CI test that prints `sqlite_version()` and asserts the tokenizer works.
- `pcov`: not loaded by default; `xdebug`: not loaded by default. EnvKit's extension catalog for 8.6.0 lists both as available but disabled. Per-process loading works without any global change: `php -d extension=pcov.so -r 'var_dump(extension_loaded("pcov"));'` prints `bool(true)` from the project directory (the EnvKit shim supplies `extension_dir`; from another directory add `-d extension_dir=".../php-8.6.0-darwin-arm64/ext"`). RAN: `php -d extension_dir=... -d extension=pcov.so -d pcov.enabled=1 -d pcov.directory=app vendor/bin/phpunit --coverage-text=cov.txt` passed 133 tests and reported Classes 70.27% (26/37), Methods 85.56% (83/97), Lines 59.81% (463/774) in the scratch copy. Gotcha: `laravel/pao` rewrites PHPUnit's console output to JSON, so `--coverage-text` to stdout prints nothing; write to a file (`--coverage-text=file`, `--coverage-clover=file`). In CI use `coverage: pcov` in setup-php.

### 4.2 CI runners (DOCS plus registry probes; no workflow was executed)

- shivammathur/setup-php: latest release 2.40.0 (2026-10-08). README table: `8.6 | Stable | Active | GitHub-hosted, self-hosted`; `8.7` is Nightly.
  Issue #1161 "PHP 8.6.0 support rollout" (closed 2026-12-08): "We have released Stable PHP 8.6 (8.6.0) builds for all supported OS ... add '8.6' to your CI matrix".
  Build sources checked: Ubuntu: `shivammathur/php-ubuntu` release assets exist for `php_8.6-nts+ubuntu22.04`, `24.04` and `26.04` (x64 and arm64), uploaded 2026-12-03. Windows: `windows.php.net/downloads/releases/releases.json` has series `8.6` = 8.6.0 with `nts-vs18-x64`, `ts-vs18-x64` (and x86). macOS: the tap `shivammathur/homebrew-php` has `php.rb` at 8.6.0 (there is no `php@8.6.rb`; the unversioned formula is the newest version).
  Labels per README: `ubuntu-latest`/`ubuntu-24.04`, `windows-latest`/`windows-2025`, `macos-latest`/`macos-26`.
  Early-adopter issues already reported and fixed: intl built against an RC ABI (fixed 2026-11-20), `pdo_oci` (fixed 2026-11-22). Extensions this project needs (pdo_sqlite, sqlite3, intl, mbstring) are bundled in PHP builds; the README does not discuss them per OS.
  So: PHP 8.6 is available on ubuntu, macos and windows runners right now; the `php: ^8.6` constraint stays. Because the rollout is one day old, pin `shivammathur/setup-php@v2` and expect the first CI run to be the real test.
- actions/setup-node: latest release v7.2.0 (2026-12-02). `node-version: 26` resolves from `actions/node-versions` `versions-manifest.json`, which has 22 Node 26.x entries, newest 26.14.0 (marked stable, LTS "Lithium") with linux-x64/arm64, darwin-x64/arm64 and win32-x64/arm64 files. nodejs.org already has 26.15.0 (2026-12-07); the manifest lags by one release, so `26` resolves to 26.14.0, which matches the local Node.
- Node floor implied by tooling (registry `engines`): jsdom 31 and stylelint 18 need `^22.22.2 || ^24.15.0 || >=26`; vitest 5 `^22.12 || ^24 || >=26`; @vueuse/core and vue-i18n `>=22`. Recommend `engines.node: "^22.22.2 || ^24.15.0 || >=26"` in `package.json` and CI on Node 26.

### 4.3 Playwright (RAN)

- Network works: npm registry, Packagist, GitHub and `cdn.playwright.dev` answered. Browser download is proven: `PLAYWRIGHT_BROWSERS_PATH=<scratch>/pw-dl npx playwright install chromium-headless-shell` downloaded `chromium_headless_shell-1255` and `ffmpeg-1013` (209 MB) from the CDN; ranged GETs (HTTP 206, 1024 bytes after redirect to `storage.googleapis.com/chrome-for-testing-public/159.0.8154.6/...`) also succeeded for the mac-arm64, linux64 and win64 headless-shell zips.
- `npx playwright --version` resolves to `Version 1.65.2` (installed in the scratch copy; not in the project yet).
- Browsers needed by 1.65.2 are already present in `~/Library/Caches/ms-playwright`: `chromium-1255` and `chromium_headless_shell-1255` (Chrome for Testing 159.0.8154.6), `firefox-1572` (159.0), `webkit-2388` (27.2), `ffmpeg-1013`. `playwright install --dry-run chromium` shows those same revisions and install locations, so no download is needed on this machine.
- A headless Chromium launch, `setContent` and an `@axe-core/playwright` scan ran successfully (Chromium 159.0.8154.6).
- CI runners need `npx playwright install --with-deps chromium` (Linux) or `npx playwright install chromium`.

### 4.4 Vite 8 / Vitest 5 / TypeScript toolchain (RAN, peers from the registry)

- Working combination (installed together in the scratch copy, `npm ls` exit 0, no ERESOLVE):
  `vite 8.4.2`, `vitest 5.1.2` (+ coverage-v8 5.1.2), `@vitejs/plugin-vue 6.1.1`, `laravel-vite-plugin 3.2.1`, `@tailwindcss/vite 4.3.5`, `typescript 6.0.3`, `vue-tsc 3.4.1`, `typescript-eslint 8.75.0`, `eslint 10.16.0`, `eslint-plugin-vue 10.13.0`, `storybook 11.0.3`, `vite-plugin-pwa 2.0.0`.
- Peer ranges: vitest `vite ^6.4 || ^7 || ^8`; plugin-vue `vite ^5..^8`; laravel-vite-plugin `vite ^8`; @tailwindcss/vite `vite ^5.2..^8`; @storybook/vue3-vite `vite ^6.3..^8`, `typescript ^5.9 || ^6 || ^7`; vite-plugin-pwa `vite ^3..^8`; vue-tsc `typescript >=5.0.0`; typescript-eslint `typescript >=4.8.4 <6.1.0`; @vue/tsconfig `typescript >=5.8`.
- TypeScript: 6.0.3 is the newest release satisfying every consumer. 7.0.2: `npm install typescript@7` only warns (ERESOLVE overriding peer from typescript-eslint) but `vue-tsc` then crashes (RAN). Revisit when vue-tsc and typescript-eslint declare TS 7 support.
- `@vitejs/plugin-vue` 6 and `laravel-vite-plugin` 3 work with TypeScript: `<script setup lang="ts">`, a `.ts` entry and a TS Vite config built and ran (RAN). Vitest needs `include: ['tests/js/**/*.{test,spec}.{js,ts}']` for `.ts` tests.
- Browser minimums. Tailwind 4 (docs): Chrome 111, Safari 16.4, Firefox 128; the installed `@tailwindcss/node` hard-codes the same lightningcss targets. Vite 8.4.2 default `build.target: 'baseline-widely-available'` = `chrome111, edge111, firefox114, safari16.4, ios16.4` (read from `vite/dist/node/chunks/node.js`). The effective floor is therefore Chrome/Edge 111, Safari/iOS 16.4, Firefox 128 (Tailwind is the stricter one for Firefox). Do not lower `build.target`.

### 4.5 Bundle probe numbers (RAN, rollup-plugin-visualizer raw data, rendered bytes before minification)

Entry chunk 342 kB (111.5 kB gzip) with vue, vue-i18n, vue-query, pinia, reka-ui Dialog, vue-sonner, zod, lucide (2 icons), tailwind-merge. Largest parts: zod 130 kB, `@vue/runtime-core` 110 kB, reka-ui 75 kB, `@tanstack/query-core` 60 kB, tailwind-merge 59 kB, vue-i18n 43 kB, vue-sonner 41 kB, intlify core + compiler about 91 kB. pdfjs-dist stayed out of the entry chunk. These are one probe's numbers, not a budget.

---------------------------------------------------------------------------------------------------

## 5. Install batches (copy-paste, in order)

Run from the project root with the lowercase path so EnvKit selects PHP 8.6:

```bash
cd <project root>   # use the lowercase `envkit` spelling of the path (see the EnvKit shim note)
php -v   # must print PHP 8.6.x; if it prints 8.5 you are in the wrong spelling of the path
node -v  # v26.x
```

### 5.1 Backend batch (composer), 17 new packages, verified to resolve (RAN dry-run and real install in scratch)

```bash
composer require --dev \
  larastan/larastan:^3.16 \
  dedoc/scramble:^0.13.55 \
  laravel-lang/lang:^20.1 \
  nikic/php-parser:^5.10

# framework translations for the eleven locales (writes lang/<locale>/*.php and lang/<locale>.json; commit them)
php artisan lang:add en lt ru pl lv et uk de fr es it

# static analysis config (Larastan 3.16 ships the extension file)
cat > phpstan.neon <<'NEON'
includes:
    - vendor/larastan/larastan/extension.neon
parameters:
    paths:
        - app
    level: 5
NEON
php vendor/bin/phpstan analyse --memory-limit=1G --no-progress

# OpenAPI document (run migrate first or Scramble warns about missing tables)
php artisan scramble:export --path=docs/api.json
```

Notes for the agent running this batch:
- Do not add Pest, Scout, Spatie packages, Telescope, Pulse, Rector, phpat or deptrac (see section 1).
- Regression check (RAN): with larastan, scramble, laravel-lang (all 11 locales including `en`) and php-parser installed in the scratch copy, the existing PHPUnit suite passed: 133 tests, 1,061 assertions, exit 0 (so `WebRoutesTest` and the SPA catch-all are unaffected by Scramble's `/docs/api*` routes). The published `lang/en/*.php` values equal the framework's English values for all 148 strings except the placeholder `custom.attribute-name.rule-name`, so no English-message assertion changes.
- `lang:add` created only locale folders and `.json` files; it did not edit `composer.json` (checked by diff in the scratch copy). The currently untranslated English strings are few: 2-3 per locale in `validation.php` (`array_keys`, `base64`, and for `uk` also `encoding`).
- Locale coverage check (RAN): each of the 11 locales has `auth.php` (3 keys), `pagination.php` (2), `passwords.php` (5), `validation.php` (137 keys); every key of Laravel 13.46's English files is present; the only absent key is the placeholder `custom.attribute-name.rule-name`.
- Architecture tests: write `tests/Unit/ArchitectureTest.php` with `PhpParser\ParserFactory` (`createForNewestSupportedVersion()`) and `NodeFinder`; the scratch version ran under PHPUnit 13.5.2.
- The first PHPStan run reports about 22 errors at level 5; use a baseline or fix them, do not weaken the level silently.

### 5.2 Frontend batch (npm), verified together in the scratch copy: `npm ls` exit 0, no peer conflicts; existing JS suite plus one probe test still green: 17 files / 163 tests

```bash
# runtime dependencies
npm install --ignore-scripts \
  vue-i18n@^11.4.27 \
  @tanstack/vue-query@^5.108.7 \
  zod@^4.6.7 \
  reka-ui@^2.12.0 \
  @lucide/vue@^1.89.0 \
  class-variance-authority@^0.7.1 \
  clsx@^2.1.1 \
  tailwind-merge@^3.7.3 \
  @vueuse/core@^14.1.0 \
  vue-sonner@^2.0.9 \
  @fontsource-variable/inter@^5.3.1

# dev dependencies
npm install --ignore-scripts -D \
  typescript@~6.0.3 \
  vue-tsc@^3.4.1 \
  @vue/tsconfig@^0.9.1 \
  @types/node@^26 \
  eslint@^10.16.0 \
  @eslint/js@^10.0.1 \
  globals@^17.15.0 \
  typescript-eslint@^8.75.0 \
  eslint-plugin-vue@^10.13.0 \
  @intlify/eslint-plugin-vue-i18n@^4.5.1 \
  eslint-config-prettier@^10.2.0 \
  prettier@^3.10.2 \
  stylelint@^18.2.0 \
  stylelint-config-standard-scss@^18.0.0 \
  stylelint-config-standard-vue@^2.0.0 \
  postcss-html@^2.0.1 \
  @playwright/test@^1.65.2 \
  @axe-core/playwright@^4.14.1 \
  knip@^6.54.0 \
  rollup-plugin-visualizer@^7.3.0

# browsers: already cached on this machine for Playwright 1.65.2; if missing:
npx playwright install chromium
```

Use `--ignore-scripts` as the project's `composer setup` does. The scratch run added 289 packages (36 for the runtime command, 253 for the dev command); `node_modules` went from 221 MB to 442 MB.

Config that was verified to work (put the files wherever the owning agent decides; the content is what matters):

```js
// eslint.config.js  (RAN exactly as shown: `eslint -c` over resources/js + tests/js, exit 1 with 7 errors / 277 warnings from the existing app, no config errors)
import js from '@eslint/js'
import globals from 'globals'
import tseslint from 'typescript-eslint'
import pluginVue from 'eslint-plugin-vue'
import vueI18n from '@intlify/eslint-plugin-vue-i18n'
import prettier from 'eslint-config-prettier'

export default tseslint.config(
  { ignores: ['public/**', 'node_modules/**', 'vendor/**', 'storage/**'] },
  js.configs.recommended,
  ...tseslint.configs.recommended,
  ...pluginVue.configs['flat/recommended'],
  ...vueI18n.configs['flat/recommended'],
  { files: ['**/*.vue'], languageOptions: { parserOptions: { parser: tseslint.parser } } },
  {
    files: ['resources/js/**/*.{ts,vue,js}'],
    languageOptions: { globals: { ...globals.browser } },
    settings: { 'vue-i18n': { localeDir: './resources/js/locales/*.json', messageSyntaxVersion: '^11.0.0' } },
  },
  prettier,
)
```

```js
// stylelint.config.js  (RAN)
export default {
  extends: ['stylelint-config-standard-scss', 'stylelint-config-standard-vue/scss'],
  rules: {
    'scss/at-rule-no-unknown': [true, { ignoreAtRules: ['theme', 'source', 'utility', 'variant', 'custom-variant', 'plugin', 'config', 'apply', 'reference', 'tailwind'] }],
    'at-rule-no-unknown': null,
    'import-notation': null,
  },
}
```

```jsonc
// tsconfig.json  (RAN exactly as shown: `vue-tsc --noEmit -p` over the whole resources/js tree, exit 0, 0 errors.
//   Note: existing .vue files use plain-JS <script setup> blocks, which are not type-checked without allowJs/checkJs;
//   checking grows as files move to lang="ts")
{
  "extends": "@vue/tsconfig/tsconfig.dom.json",
  "include": ["resources/js/**/*.ts", "resources/js/**/*.vue", "tests/js/**/*.ts"],
  "compilerOptions": { "noEmit": true, "types": ["vite/client", "node"], "paths": { "@/*": ["./resources/js/*"] } }
}
```

Other config notes: `vitest.config.js` `test.include` must become `['tests/js/**/*.{test,spec}.{js,ts}']` (RAN); a `vite.config.ts` loads with the default config loader (RAN); `knip` needs an `entry` list (`resources/js/app.js`, tests) to avoid false positives; Prettier flags the existing SCSS files, so format in a separate commit.

---------------------------------------------------------------------------------------------------

## 6. Limitations to report to the owner

1. PHP 8.6 on GitHub runners is available (ubuntu, macos, windows) but the stable builds were announced 2026-12-08 and no workflow was run here. The `php: ^8.6` constraint must stay; the first CI run is the real confirmation. If a runner build fails, report it; do not lower the constraint.
2. Pest is not installable with PHPUnit 13.5.2 (Pest 5.4.0 conflicts with PHPUnit > 13.4.7). Architecture tests use plain PHPUnit + php-parser. php-parser 5.10's newest supported grammar is PHP 8.5 (`PhpVersion` id 80500); any PHP 8.6-only syntax added to `app/` could fail to parse. App code parses today (29 files, 0 failures); PHPStan 2.4.0 likewise analysed it.
3. TypeScript 7.0.2 (npm `latest`) is incompatible with vue-tsc 3.4.1 and typescript-eslint 8.75.0, so TypeScript is pinned to `~6.0.3`. A plain `npm install typescript` would pull 7.x and break type-checking.
4. vee-validate is skipped: `@vee-validate/zod` needs zod 3 and vee-validate 4.15.1 has no Standard Schema support; v5 is beta only. Forms use zod 4 plus an in-house composable, which is code the program must write and test.
5. `lucide-vue-next` is deprecated; `@lucide/vue` is used. `Building2`, `TriangleAlert` and `CircleHelp` are aliases of other names in 1.89.0 (they work today).
6. SQLite capabilities depend on the host. Local is 3.45.2 with FTS5 + trigram. Trigram never matches terms under 3 characters (`C#`, `Go`, `AI`, `R`) and neither tokenizer folds `Ł`, `ß`, `Œ`; the search service needs a LIKE fallback and app-level normalisation. CI and production SQLite versions were not observed.
7. No PHP coverage driver is enabled by default (pcov and xdebug absent from `php -m`). `pcov.so` ships with this PHP and works per process (`-d extension=pcov.so`, see 4.1); making it permanent is a global EnvKit change that was not made. `laravel/pao` swallows `--coverage-text` on stdout, so write coverage to a file. JS coverage works through `@vitest/coverage-v8`.
8. Node floor: jsdom 31 and stylelint 18 require Node `^22.22.2 || ^24.15.0 || >=26`. setup-node will give 26.14.0 (the manifest is one release behind nodejs.org 26.15.0).
9. Pint currently fails `--test` on 10 existing files (style only); running Pint with write access will touch application code.
10. Transitive warnings: `rector-laravel` depends on an abandoned package (`symplify/rule-doc-generator-contracts`); `@intlify/eslint-plugin-vue-i18n` pulls deprecated `glob@10.5.0`; `vite-plugin-pwa` pulls deprecated `glob@11.1.0`. All dev-only.
11. Resolved or installed in scratch but never executed: spatie/laravel-query-builder, spatie/laravel-data, spatie/laravel-translatable (resolved only); laravel/scout, spatie/laravel-permission, laravel/telescope, laravel/pulse (installed in a scratch copy, source and migrations read, not run); pestphp/pest (resolution fails); deptrac, filament/filament, vue-i18n unplugin, vitest-axe, vite-bundle-visualizer, TypeScript 7 peers (resolved only); @tiptap/*, chart.js/vue-chartjs, @tanstack/vue-table, @tanstack/vue-virtual, @uppy/*, cropperjs, date-fns, dompurify, libphonenumber-js, embla, nprogress, web-vitals (resolved only; not imported in any build). The setup-php and setup-node findings are documentation and registry facts, not a workflow run. Browser-support statements about `Intl` features come from general knowledge, not from this session.
12. Several verdicts are judgement calls that depend on product decisions: rich text (Tiptap/dompurify), analytics (Chart.js), in-page PDF preview (pdfjs-dist), admin UI (Filament vs SPA routes), installable PWA. They are marked DEFER or SKIP with the trigger that would change them.
