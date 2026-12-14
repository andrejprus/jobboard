import type { FilterLabels } from './searchFilters';

type Group = { value: string; label?: string; ids: string[] };

// The picker expands a translated title into the original IDs. Regroup those IDs
// on reload and on language changes, when their translations may differ again.
export function professionGroups(ids: Iterable<string>, name: (id: string) => string | undefined) {
    const groups = new Map<string, Group>();
    for (const id of ids) {
        const label = name(id)?.trim().replace(/\s+/gu, ' ');
        const key = label ? 'label:' + label.normalize().toLowerCase() : 'id:' + id;
        const group = groups.get(key);
        if (!group) {
            groups.set(key, { value: id, label, ids: [id] });
        } else {
            group.ids.push(id);
            if (label && /^\p{Lu}/u.test(label) && !/^\p{Lu}/u.test(group.label ?? '')) {
                group.value = id;
                group.label = label;
            }
        }
    }
    return [...groups.values()];
}

export function professionFilters(ids: string[] = [], labels: FilterLabels) {
    return professionGroups(ids, id => labels[`profession_ids:${id}`]);
}
