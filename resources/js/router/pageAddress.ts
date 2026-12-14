import { stringifyQuery } from 'vue-router';

// The web server and Vue share these segment rules. Files, APIs and remote links
// must retain their native URL and, where applicable, their signature.
const services = /^\/(?:api|sanctum|storage|build|pwa|mobile-app\/download|seo\/social|sitemaps|up)(?:\/|$)/iu;
const asset = /\.(?:avif|css|gif|ico|jpe?g|js|json|map|mjs|png|svg|txt|webmanifest|webp|woff2?|xml|apk|pdf)$/iu;
const identity = /^(\/(?:email\/verify|email\/verified|login|register(?:\/candidate|\/employer)?|forgot-password))(?:\/(next|redirect)(\/.+))?$/u;
const separator = '/_/';

function isPage(path: string) {
    try {
        const decoded = decodeURIComponent(path);
        return !services.test(decoded) && !asset.test(decoded);
    } catch {
        return false;
    }
}

function simpleTarget(value: string) {
    return /^(?:\/[A-Za-z0-9_-]+)+$/u.test(value) && !value.split('/').includes('_');
}

function parts(address: string) {
    const match = /^(https?:\/\/[^/?#]+)?(\/[^?#]*)?(?:\?([^#]*))?(#.*)?$/iu.exec(address);
    if (!match) return;
    const [, origin = '', path = '', query = '', fragment = ''] = match;
    if (origin && origin !== globalThis.location?.origin) return;
    if ((!origin && !path) || path.includes('//') || path.includes('\\')) return;
    return { origin, path: path || '/', query, fragment };
}

function segment(value: string) {
    if (!value) return '~';
    if (value === '.' || value === '..') return '~2E'.repeat(value.length);
    return encodeURIComponent(value)
        .replace(/[!'()*]/gu, char => '%' + char.charCodeAt(0).toString(16).toUpperCase())
        .replaceAll('~', '~7E').replaceAll('%2F', '~2F').replaceAll('%5C', '~5C');
}

function readSegment(value: string) {
    if (value === '~') return '';
    if (/^(?:~2E){1,2}$/iu.test(value)) return '.'.repeat(value.length / 3);
    if (!value || value === '.' || value === '..' || /[^a-z0-9._%~\x80-\u{10ffff}-]|~(?!2F|5C|7E)|%2F|%5C/iu.test(value)) return null;
    try {
        return decodeURIComponent(value.replaceAll('~', '%'));
    } catch {
        return null;
    }
}

function validPair(key: string, value: string) {
    return key !== '' && key !== 'prototype' && !Object.hasOwn(Object.prototype, key)
        && !/\p{Cc}/u.test(key + value);
}

/** Restore the normal Vue fullPath, preserving duplicate keys in their original order. */
export function fromPageUrl(address: string): string {
    if (!address.includes(separator) && !address.includes('/next/') && !address.includes('/redirect/')) return address;
    const page = parts(address);
    if (!page) return address;
    const { origin, path, query, fragment } = page;
    const index = path.indexOf(separator);
    const output: string[] = [];
    let base: string;
    if (index === -1) {
        const match = identity.exec(path);
        if (!match?.[3] || !simpleTarget(match[3])) return address;
        base = match[1];
        output.push(stringifyQuery({ [match[2]]: match[3] }));
    } else {
        base = path.slice(0, index) || '/';
        if (!isPage(base)) return address;
        const values = path.slice(index + separator.length).split('/');
        if (values.length % 2 !== 0) return address;
        for (let i = 0; i < values.length; i += 2) {
            const key = readSegment(values[i]);
            const value = readSegment(values[i + 1]);
            if (key === null || value === null || !validPair(key, value)) return address;
            output.push(stringifyQuery({ [key]: value }));
        }
    }
    if (query) output.push(query);
    return origin + base + '?' + output.join('&') + fragment;
}

/** Publish a local page link. Appending a query to a shared path never adds a second separator. */
export function toPageUrl(address: string): string {
    if (!address.includes('?')) return address;
    const page = parts(fromPageUrl(address));
    if (!page) return address;
    const { origin, path, query, fragment } = page;
    if (!isPage(path) || path.includes(separator)) return address;
    const params = new URLSearchParams('?' + query);
    const output: string[] = [];
    for (const [key, value] of params) {
        if (!validPair(key, value)) return address;
        if (params.size === 1 && (key === 'next' || key === 'redirect')
            && identity.exec(path)?.[1] === path && simpleTarget(value)) {
            return origin + path + '/' + key + value + fragment;
        }
        output.push(segment(key), segment(value));
    }
    if (!output.length) return origin + path + fragment;
    return origin + path.replace(/\/$/u, '') + separator + output.join('/') + fragment;
}
