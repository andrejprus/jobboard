import { fetchGeography, geographyDetail } from '@/modules/geography/api';

export type Place = {
    id: number;
    kind: 'country' | 'region' | 'city';
    name: string;
    code?: string;
    country?: { code: string; name: string };
    region?: { id: number; name: string } | null;
};

export function searchHomePlaces(q: string, locale: string, signal: AbortSignal): Promise<{ data: Place[] }> {
    return fetchGeography<{ data: Place[] }>('public', '/locations/search', { params: { q, locale, per_page: 8 }, signal });
}

export async function localizedHomePlace(place: Place, locale: string, signal: AbortSignal): Promise<Place | undefined> {
    const kinds = { country: 'countries', region: 'regions', city: 'cities' };
    const path = geographyDetail(kinds[place.kind], place.kind === 'country' ? place.code : place.id);
    if (!path) return undefined;
    const { data } = await fetchGeography<{ data?: Partial<Place> }>('public', path, { params: { locale }, signal }) ?? {};
    if (typeof data?.name !== 'string') return undefined;
    return { ...place, ...data, name: data.name };
}
