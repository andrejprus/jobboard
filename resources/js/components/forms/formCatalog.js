import api from '@/services/api';

export async function fetchReferenceOptions(kind, { locale, parentId, valueKey = 'id', signal } = {}) {
    const choices = [];
    let page = 1;
    let lastPage = 1;

    do {
        const response = await api.get(`/v1/public/references/${kind}`, {
            params: { page, per_page: 50, locale, parent_id: parentId }, signal,
        });
        const rows = response.data.data ?? [];
        choices.push(...rows.filter((row) => parentId == null || String(row.parent_id) === String(parentId)).map((row) => ({
            id: row.id,
            value: row[valueKey],
            label: row.name,
            parent_id: row.parent_id,
        })));
        lastPage = response.data.meta?.last_page ?? 1;
        page += 1;
    } while (page <= lastPage && !signal?.aborted);

    return choices;
}
