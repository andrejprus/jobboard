import { readFileSync } from 'node:fs';

// Knip распознаёт директивы Tailwind только в CSS. Sass сохраняет эти импорты для PostCSS.
const integration = readFileSync(new URL('./resources/scss/_tailwind.scss', import.meta.url), 'utf8');
const styleDependencies = [...integration.matchAll(/^@(?:import|plugin) ['"]([^'"]+)['"]/gm)].map(([, name]) => name);

export default {
    // Точки входа вне графа Vue вызываются из Artisan, HTML, скриптов контроля и автономного клиента.
    entry: [
        'playwright.route-audit.config.js',
        'resources/views/**/*.vue',
        'resources/scss/documents/{base,mail,report,resume,docx-preview}.scss',
        'tools/deployment/prepare-preview.mjs',
        'public/pwa/offline.js', 'public/service-worker.js',
        'tests/visual/fixture/mount.js', 'tests/visual/screenshot.scss', 'tests/visual-routes/*.spec.js',
        'tools/execution/{check-docs,navigation,protocol,tasks}.mjs', 'tools/execution/*.test.mjs',
        'tools/perf/http.mjs', 'tools/pwa/icons.mjs', 'tools/testing/{testing,fixture.test}.mjs',
    ],
    // Генератор клиентских маршрутов использует установленный интерпретатор PHP.
    ignoreBinaries: ['php'],
    // Laravel вызывает пакет из команды artisan dev через диспетчер npm.
    ignoreDependencies: ['concurrently', ...styleDependencies],
};
