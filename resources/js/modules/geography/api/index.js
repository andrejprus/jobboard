import * as apiRoutes from '@/generated/apiRoutes';
import api from '@/api/client';

const routes = {
    public: {
        countries: apiRoutes.geographyCountries,
        regions: apiRoutes.geographyRegions,
        regionCities: apiRoutes.geographyRegionCities,
        countryCities: apiRoutes.geographyCountryCities,
        search: apiRoutes.geographySearch,
        country: apiRoutes.geographyCountry,
        region: apiRoutes.geographyRegion,
        city: apiRoutes.geographyCity,
    },
    admin: {
        countries: apiRoutes.audienceAdminGeographyCountries,
        regions: apiRoutes.audienceAdminGeographyRegions,
        regionCities: apiRoutes.audienceAdminGeographyRegionCities,
        countryCities: apiRoutes.audienceAdminGeographyCountryCities,
        search: apiRoutes.audienceAdminGeographySearch,
        country: apiRoutes.audienceAdminGeographyCountry,
        region: apiRoutes.audienceAdminGeographyRegion,
        city: apiRoutes.audienceAdminGeographyCity,
    },
};

export function geographyPath(kind, { country, region } = {}, scope = 'public') {
    const route = routes[scope];
    if (kind === 'countries') return route.countries();
    if (kind === 'regions') return country ? route.regions(country) : null;
    if (kind === 'cities') {
        if (region) return route.regionCities(region);
        return country ? route.countryCities(country) : null;
    }
    return route.search();
}

export function geographyDetail(kind, key, scope = 'public') {
    const route = routes[scope];
    const detail = { countries: route.country, regions: route.region, cities: route.city };
    return key ? detail[kind](key) : null;
}

/**
 * @template T
 * @param {string} path
 * @param {import('@/api/client').RequestOptions} [config]
 * @returns {Promise<T>}
 */
export async function fetchGeography(path, config) {
    const { data } = await api.get(path, config);
    return /** @type {T} */ (data);
}

export function saveGeography(kind, id, fields) {
    return id ? api.patch(apiRoutes.audienceAdminGeographyUpdate(kind, id), fields) : api.post(apiRoutes.audienceAdminGeographyStore(kind), fields);
}

export async function exportGeography(country) {
    const result = await api.get(apiRoutes.audienceAdminGeographyExport(), { params: { country }, responseType: 'blob' });
    return result.data;
}
