type ProfessionChoice = {
    name: string;
    categoryId?: string;
    categoryName?: string;
};

type ProfessionCategory<T> = { id: string; name: string; items: T[] };

export function professionLabel(name: string, locale: string): string {
    return name.trim().replace(/\p{L}\p{M}*/u, letter => letter.toLocaleUpperCase(locale));
}

export function professionCategories<T extends ProfessionChoice>(
    rows: readonly T[], locale: string, other: string,
): ProfessionCategory<T>[] {
    const groups = new Map<string, ProfessionCategory<T>>();
    for (const row of rows) {
        const title = row.categoryName?.trim();
        const id = row.categoryId || (title ? `name:${title}` : 'other');
        let group = groups.get(id);
        if (!group) {
            group = { id, name: '', items: [] };
            groups.set(id, group);
        }
        if (!group.name && title) group.name = professionLabel(title, locale);
        group.items.push({ ...row, name: professionLabel(row.name, locale) });
    }

    const collator = new Intl.Collator(locale);
    const byName = (a: { name: string }, b: { name: string }) => collator.compare(a.name, b.name);
    for (const group of groups.values()) {
        group.name ||= other;
        group.items.sort(byName);
    }
    return [...groups.values()].sort(byName);
}
