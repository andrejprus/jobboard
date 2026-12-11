import { readFileSync } from 'node:fs';

// Knip распознаёт директивы Tailwind только в CSS. Sass сохраняет эти импорты для PostCSS.
const integration = readFileSync(new URL('./resources/scss/_tailwind.scss', import.meta.url), 'utf8');
const styleDependencies = [...integration.matchAll(/^@(?:import|plugin) ['"]([^'"]+)['"]/gm)].map(([, name]) => name);

export default {
    // Генератор клиентских маршрутов использует установленный интерпретатор PHP.
    ignoreBinaries: ['php'],
    // Laravel вызывает пакет из команды artisan dev через диспетчер npm.
    ignoreDependencies: ['concurrently', ...styleDependencies],
};
