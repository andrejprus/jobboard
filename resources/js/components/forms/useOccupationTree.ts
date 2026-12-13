import { computed, ref, shallowRef } from 'vue';
import type { Level } from './occupationSelection';

type Selection = Record<Level, Set<string>>;
type Children = (child: string, all: boolean) => Promise<{ keys: string[]; total: number }>;

// Only explicitly selected children narrow a category. With no children in the
// query a category means the whole branch, including pages not yet displayed.
export function useOccupationTree(selected: Selection, parentOf: (key: string) => string | undefined, children: Children) {
    const groups = computed(() => {
        const byParent = new Map<string, string[]>();
        for (const id of selected.subcategories) {
            const parent = parentOf(id);
            if (!parent) continue;
            const group = byParent.get(parent) ?? [];
            group.push(id);
            byParent.set(parent, group);
        }
        return byParent;
    });
    const whole = (id: string) => selected.categories.has(id) && !groups.value.has(id);
    const pending = ref(false);
    const removing = ref('');
    const retry = shallowRef<() => void>();
    let revision = 0;

    function reset() {
        revision++;
        pending.value = false;
        retry.value = undefined;
        removing.value = '';
    }

    function checked(kind: Level, key: string) {
        if (kind === 'categories') return whole(key);
        return removing.value !== key && (selected.subcategories.has(key) || whole(parentOf(key) ?? ''));
    }

    function includeParents() {
        // With at least one root in the URL every selected child needs its own parent.
        if (selected.categories.size) for (const parent of groups.value.keys()) selected.categories.add(parent);
    }

    function category(key: string, select: boolean) {
        for (const child of groups.value.get(key) ?? []) selected.subcategories.delete(child);
        if (select) selected.categories.add(key);
        else selected.categories.delete(key);
        includeParents();
    }

    function remove(kind: Level, key: string) {
        if (pending.value) return;
        retry.value = undefined;
        if (kind === 'categories') return category(key, false);
        const parent = parentOf(key);
        selected.subcategories.delete(key);
        if (parent && !groups.value.has(parent)) selected.categories.delete(parent);
    }

    // Only the first page is needed to tell whether all children were ticked
    // individually. To exclude one from a whole root, fetch *every* page before
    // changing the draft, so a failed request never silently drops a sibling.
    async function reconcile(exclude?: string) {
        if (pending.value) return;
        const request = ++revision;
        pending.value = true;
        retry.value = undefined;
        removing.value = exclude ?? '';
        try {
            if (exclude) {
                const parent = parentOf(exclude);
                const { keys, total } = await children(exclude, true);
                if (request !== revision) return;
                if (!parent || !keys.includes(exclude) || keys.length !== total) throw new Error();
                if (total === 1) selected.categories.delete(parent);
                for (const id of keys) if (id !== exclude) selected.subcategories.add(id);
            } else {
                for (const [parent, ids] of groups.value) {
                    const { total } = await children(ids[0], false);
                    if (request !== revision) return;
                    if (ids.length === total) category(parent, true);
                }
            }
        } catch {
            if (request === revision) retry.value = () => void reconcile(exclude);
        } finally {
            if (request === revision) {
                pending.value = false;
                removing.value = '';
            }
        }
    }

    function toggle(kind: Level, key: string) {
        if (pending.value) return;
        retry.value = undefined;
        if (kind === 'categories') return category(key, !whole(key));
        if (selected.subcategories.has(key)) return remove(kind, key);
        if (checked(kind, key)) return void reconcile(key);
        selected.subcategories.add(key);
        includeParents();
        void reconcile();
    }

    return { checked, mixed: (key: string) => groups.value.has(key), toggle, remove, reconcile, reset, pending, retry };
}
