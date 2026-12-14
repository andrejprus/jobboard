// Read the browser's path independently of the router. Requests to the API still
// use ordinary URL.searchParams and should never pass through this helper.
export function pageAddress(input, base) {
    const url = new URL(input, base);
    if (url.href.split('#')[0].includes('?') || url.pathname.includes('=')) {
        throw new Error('Expected a page address without a query string');
    }

    const marker = url.pathname.indexOf('/_/');
    if (marker === -1) return url;

    const parts = url.pathname.slice(marker + 3).split('/');
    if (parts.length % 2 || parts.includes('')) throw new Error('Incomplete page parameter');
    url.pathname = url.pathname.slice(0, marker) || '/';
    const decode = part => part === '~' ? '' : decodeURIComponent(part.replaceAll('~', '%'));
    for (let i = 0; i < parts.length; i += 2) {
        url.searchParams.append(decode(parts[i]), decode(parts[i + 1]));
    }
    return url;
}

// Playwright may observe a legacy entry URL before Vue replaces it.
export function matchesPage(predicate) {
    return url => !url.search && predicate(pageAddress(url));
}
