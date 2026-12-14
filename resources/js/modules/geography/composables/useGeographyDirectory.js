import { computed, ref, shallowRef } from 'vue';
import { useBreadcrumbs } from '@/components/navigation/pageBreadcrumbs';
import { geographicName, useGeographyLabels } from '../labels';

export function useGeographyDirectory() {
    const { text } = useGeographyLabels();
    const query = ref('');
    const kind = ref('');
    const status = ref('');
    const picked = shallowRef(null);
    const trail = shallowRef([]);
    const revision = ref(0);
    const resetVersion = ref(0);
    const matches = shallowRef({ options: [], pending: true, failed: false, total: 0 });
    const editor = shallowRef(null);
    const savedName = ref('');
    const term = computed(() => query.value.trim());
    const filtered = computed(() => Boolean(term.value || kind.value || status.value !== ''));
    const filters = computed(() => ({
        ...(kind.value && { kind: kind.value }),
        ...(status.value !== '' && { is_active: status.value }),
    }));
    const currentCountry = computed(() => trail.value[0]);

    useBreadcrumbs(items => ({
        label: text('breadcrumb'),
        items: [...items, ...trail.value.map((row, index) => ({
            label: geographicName(row), icon: 'location', country: index === 0 ? row.code : undefined,
        }))],
    }));

    function choose(option) {
        picked.value = option ?? null;
        trail.value = option?.trail ?? [];
    }

    function change(next) {
        choose(null);
        savedName.value = '';
        query.value = next.query ?? query.value;
        kind.value = next.kind ?? kind.value;
        status.value = next.status ?? status.value;
    }

    function reset() {
        change({ query: '', kind: '', status: '' });
        resetVersion.value++;
    }

    function updateMatches(result) {
        matches.value = result;
        if (!picked.value || result.pending || result.failed) return;
        const matching = result.options.find(item => item.value === picked.value.value);
        if (!matching) choose(null);
        else picked.value = matching;
    }

    // A branch may move after editing its name, status or display order.
    function reconcile({ trail: parents, entries }) {
        const path = trail.value;
        if (path.length <= parents.length || parents.some((row, i) => row.id !== path[i].id)) return;
        const current = entries.find(({ trail: chain }) =>
            chain.length <= path.length && chain.every((row, i) => row.id === path[i].id));
        if (!current) trail.value = parents;
        else trail.value = [...current.trail, ...path.slice(current.trail.length)];
    }

    function edit(entry) {
        editor.value = entry;
    }

    function saved(record) {
        editor.value = null;
        savedName.value = geographicName(record);
        revision.value++;
    }

    return {
        query, kind, status, picked, matches, trail, currentCountry, filtered, filters, term,
        editor, revision, resetVersion, savedName, edit, saved, choose, change, reset, updateMatches, reconcile,
    };
}
