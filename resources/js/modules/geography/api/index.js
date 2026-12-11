import api from '@/api/client';

const prefix = (scope) => scope === 'admin' ? '/v1/admin/geography' : '/v1';
const countryPath = (code) => `/countries/${encodeURIComponent(code)}`;
const regionPath = (id) => `/regions/${encodeURIComponent(id)}`;

export function geographyPath(kind, { country, region } = {}) {
    if (kind === 'countries') return '/countries';
    if (kind === 'regions') return country ? `${countryPath(country)}/regions` : null;
    if (kind === 'cities') {
        if (region) return `${regionPath(region)}/cities`;
        return country ? `${countryPath(country)}/cities` : null;
    }
    return '/locations/search';
}

export function geographyDetail(kind, key) {
    return key ? `/${kind}/${encodeURIComponent(key)}` : null;
}

/**
 * @template T
 * @param {string} scope
 * @param {string} path
 * @param {import('@/api/client').RequestOptions} [config]
 * @returns {Promise<T>}
 */
export async function fetchGeography(scope, path, config) {
    const { data } = await api.get(`${prefix(scope)}${path}`, config);
    return /** @type {T} */ (data);
}

export function saveGeography(kind, id, fields) {
    const path = `${prefix('admin')}/${kind}`;
    return id ? api.patch(`${path}/${id}`, fields) : api.post(path, fields);
}

export async function exportGeography(country) {
    const result = await api.get(`${prefix('admin')}/export`, { params: { country }, responseType: 'blob' });
    return result.data;
}
