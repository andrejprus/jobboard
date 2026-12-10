import { loadReferencePage } from '@/api/references';

export async function searchSkills(query: string, locale: string, signal: AbortSignal) {
    const { data } = await loadReferencePage('skills', {
        params: { q: query || undefined, locale, per_page: 20 }, signal,
    });
    return data.data.map(({ id, name }) => ({ id, name }));
}
