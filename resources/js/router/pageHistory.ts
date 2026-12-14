import { createRouter, parseQuery, type RouterHistory, type RouterOptions, type RouteLocationNormalizedLoaded, type RouteLocationRaw } from 'vue-router';
import { fromPageUrl, toPageUrl } from './pageAddress';

/** Keep Vue's path, fullPath, query and scroll state internal. Only browser entries and links are transformed. */
function pageHistory(browser: RouterHistory): RouterHistory {
    function canonicalize(current: string) {
        const url = toPageUrl(current);
        if (url !== current) browser.replace(url);
        return fromPageUrl(url);
    }

    canonicalize(browser.location);
    return {
        base: browser.base,
        get state() { return browser.state; },
        get location() { return fromPageUrl(browser.location); },
        createHref: path => browser.createHref(toPageUrl(path)),
        push: (path, data) => browser.push(toPageUrl(path), data),
        replace: (path, data) => browser.replace(toPageUrl(path), data),
        go: (delta, notify) => browser.go(delta, notify),
        destroy: () => browser.destroy(),
        listen: callback => browser.listen((to, from, info) => callback(canonicalize(to), fromPageUrl(from), info)),
    };
}

function pageTarget(target: RouteLocationRaw): RouteLocationRaw {
    if (typeof target === 'string') return fromPageUrl(target);
    if (!target.path) return target;
    const address = fromPageUrl(target.path);
    if (address === target.path) return target;
    const mark = address.indexOf('?');
    const fragment = address.indexOf('#');
    const query = parseQuery(address.slice(mark, fragment === -1 ? undefined : fragment));
    return {
        ...target, path: address.slice(0, mark), query: { ...query, ...target.query },
        hash: target.hash ?? (fragment === -1 ? '' : address.slice(fragment)),
    };
}

/** A previously generated href can itself be passed to RouterLink, resolve, push or replace. */
export function createPageRouter(options: RouterOptions) {
    const router = createRouter({ ...options, history: pageHistory(options.history) });
    const { resolve, push, replace } = router;
    router.resolve = (to: RouteLocationRaw, current?: RouteLocationNormalizedLoaded) => resolve(pageTarget(to), current);
    router.push = to => push(pageTarget(to));
    router.replace = to => replace(pageTarget(to));
    return router;
}
