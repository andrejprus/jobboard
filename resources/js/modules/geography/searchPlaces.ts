import type { LocationKind } from '@/generated/enums';
import * as apiRoutes from '@/generated/apiRoutes';
import { fetchGeography, geographyDetail } from '@/modules/geography/api';

export type Place = {
    id: number;
    kind: LocationKind;
    name: string;
    code?: string;
    country?: { code: string; name: string };
    region?: { id: number; name: string } | null;
};

export type CityScope = { country: { code: string; name: string }; region?: { id: number; name: string } };

type PlacePage<T> = { data: T[]; meta?: { last_page: number } };
type PlaceName = Pick<Place, 'id' | 'name'> & { label?: string };

export async function searchPlaces(q: string, locale: string, signal: AbortSignal, scope?: CityScope, page = 1) {
    const params = { q: q || undefined, locale, page, per_page: 20 };
    if (scope) {
        const path = scope.region
            ? apiRoutes.geographyRegionCities(scope.region.id)
            : apiRoutes.geographyCountryCities(scope.country.code);
        const { data, meta } = await fetchGeography<PlacePage<PlaceName>>(path, { params, signal });
        const items = data.map<Place>(({ id, name, label }) => ({ id, kind: 'city', name: label || name, ...scope }));
        return { items, last: meta?.last_page };
    }
    if (!q) {
        const { data, meta } = await fetchGeography<PlacePage<PlaceName & { code: string }>>(apiRoutes.geographyCountries(), { params, signal });
        const items = data.map<Place>(({ id, name, label, code }) => ({ id, kind: 'country', name: label || name, code }));
        return { items, last: meta?.last_page };
    }
    const { data, meta } = await fetchGeography<PlacePage<Place>>(apiRoutes.geographySearch(), { params, signal });
    return { items: data, last: meta?.last_page };
}

export async function localizedPlace(place: Place, locale: string, signal: AbortSignal): Promise<Place | undefined> {
    const kinds = { country: 'countries', region: 'regions', city: 'cities' };
    const path = geographyDetail(kinds[place.kind], place.kind === 'country' ? place.code : place.id);
    if (!path) return undefined;
    const { data } = await fetchGeography<{ data?: Partial<Place> }>(path, { params: { locale }, signal }) ?? {};
    if (typeof data?.name !== 'string') return undefined;
    return { ...place, ...data, name: data.name };
}
