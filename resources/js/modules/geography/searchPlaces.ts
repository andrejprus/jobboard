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

export async function searchPlaces(q: string, locale: string, signal: AbortSignal, scope?: CityScope): Promise<{ data: Place[] }> {
    if (scope) {
        const path = scope.region
            ? apiRoutes.geographyRegionCities(scope.region.id)
            : apiRoutes.geographyCountryCities(scope.country.code);
        const { data } = await fetchGeography<{ data: Array<Pick<Place, 'id' | 'name'> & { label?: string }> }>(
            path, { params: { q, locale, per_page: 10 }, signal },
        );
        return { data: data.map(({ id, name, label }) => ({ id, kind: 'city', name: label || name, ...scope })) };
    }
    return fetchGeography<{ data: Place[] }>(apiRoutes.geographySearch(), { params: { q, locale, per_page: 8 }, signal });
}

export async function localizedPlace(place: Place, locale: string, signal: AbortSignal): Promise<Place | undefined> {
    const kinds = { country: 'countries', region: 'regions', city: 'cities' };
    const path = geographyDetail(kinds[place.kind], place.kind === 'country' ? place.code : place.id);
    if (!path) return undefined;
    const { data } = await fetchGeography<{ data?: Partial<Place> }>(path, { params: { locale }, signal }) ?? {};
    if (typeof data?.name !== 'string') return undefined;
    return { ...place, ...data, name: data.name };
}
