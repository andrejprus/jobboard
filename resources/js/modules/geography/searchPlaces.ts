import * as apiRoutes from '@/generated/apiRoutes';
import { fetchGeography, geographyDetail } from '@/modules/geography/api';

export type Place = {
    id: number;
    kind: 'country' | 'region' | 'city';
    name: string;
    code?: string;
    country?: { code: string; name: string };
    region?: { id: number; name: string } | null;
};

export function searchPlaces(q: string, locale: string, signal: AbortSignal): Promise<{ data: Place[] }> {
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
