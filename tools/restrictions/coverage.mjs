import { readFileSync } from 'node:fs';

// Compare the generated inventories to current sources. This is linkage evidence,
// not a substitute for requests, permission tests or browser verification.
export function coverage(paths, metrics, report) {
    const read = file => readFileSync(file, 'utf8');
    const apiFile = 'tools/execution/inventories/api.json';
    const vueFile = 'tools/execution/inventories/routes.json';
    const api = read(apiFile);
    const routes = read(vueFile);
    const sources = new Set(paths);
    const handlers = new Map();
    const entries = JSON.parse(api);
    const pages = JSON.parse(routes).frontend.filter(route => !route.redirect);
    if (!entries.length || !pages.length) throw new Error('В реестре отсутствуют страницы или операции API.');
    const line = (source, key) => source.slice(0, Math.max(0, source.indexOf(JSON.stringify(key)))).split('\n').length;
    metrics.endpoints = entries.length;
    metrics.linkedEndpoints = 0;
    metrics.writes = 0;
    for (const { handler, methods } of entries) {
        const [owner, method = '__invoke'] = handler.split('@');
        const file = owner.replace(/^App\\/u, 'app/').replaceAll('\\', '/') + '.php';
        if (methods.some(method => ['POST', 'PATCH', 'PUT', 'DELETE'].includes(method))) metrics.writes++;
        if (sources.has(file) && !handlers.has(file)) {
            handlers.set(file, new Set([...read(file).matchAll(/\bfunction\s+(\w+)\s*\(/gu)].map(match => match[1])));
        }
        if (handlers.get(file)?.has(method)) metrics.linkedEndpoints++;
        else report(apiFile)(line(api, handler), 'route.handler', 'Восстановите обработчик ' + handler + ' или обновите реестр API.');
    }
    metrics.pages = pages.length;
    metrics.linkedPages = 0;
    for (const { component, name } of pages) {
        if (sources.has(component)) metrics.linkedPages++;
        else report(vueFile)(line(routes, name), 'route.component', 'Восстановите страницу ' + name + ' или обновите реестр маршрутов.');
    }
}
