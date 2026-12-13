import { functionalUpdate } from '@tanstack/vue-table';
import { computed, ref, watch } from 'vue';
import { useAuthStore } from '@/stores/auth';
import {
    columnWidths, defaultTableDensity, readTablePreferences, tableDensities, tablePreferenceKey,
    tableViewLimit, tableViewName, writeTablePreferences,
} from './tableViewPreferences';

const utilityColumns = ['actions', 'detail', 'details', 'select'];

// Keep saved presentation separate from server queries, row selection and permissions.
export function useTablePresentation(props, { locked, canPin, label }) {
    const auth = useAuthStore();
    const order = ref([]);
    const visibility = ref({});
    const columnSizes = ref({});
    const pinnedColumn = ref('');
    const editedColumn = ref('');
    const density = ref(defaultTableDensity);
    const views = ref([]);
    const activeView = ref('');
    const viewName = ref('');
    const viewNameIssue = computed(() => {
        const name = tableViewName(viewName.value);
        if (!name) return 'components.table.viewNameInvalid';
        if (views.value.some((view) => view.name.toLowerCase() === name.toLowerCase())) return 'components.table.viewNameUsed';
        return views.value.length >= tableViewLimit ? 'components.table.viewLimit' : '';
    });
    const viewMessage = ref('');
    const storageAvailable = ref(true);

    const storageKey = computed(() => tablePreferenceKey(auth.user?.id, props.tableKey));
    const contextKey = computed(() => storageKey.value || props.tableKey || auth.user?.id || '');
    const layoutEnabled = computed(() => Boolean(storageKey.value) && props.manageColumns !== false);
    const primary = computed(() => props.columns.find(({ key }) => !utilityColumns.includes(key)));
    const columnDefs = computed(() => props.columns.map((column) => ({
        id: column.key,
        accessorFn: (row) => row[column.key],
        meta: column,
        enableSorting: Boolean(column.sortable),
        sortDescFirst: false,
        enableHiding: column !== primary.value && !utilityColumns.includes(column.key)
            && column.hideable !== false && column.required !== true,
        enablePinning: layoutEnabled.value && !utilityColumns.includes(column.key),
    })));
    const columnOptions = computed(() => columnDefs.value.filter(({ id, enablePinning }) => enablePinning && visibility.value[id] !== false)
        .map(({ id, meta }) => ({ value: id, label: label(meta) })));
    const currentColumn = computed(() => columnOptions.value.some(({ value }) => value === editedColumn.value)
        ? editedColumn.value : columnOptions.value[0]?.value);
    const activePin = computed(() => canPin.value && columnOptions.value.some(({ value }) => value === pinnedColumn.value)
        ? pinnedColumn.value : '');
    const showColumnOptions = computed(() => props.manageColumns ?? (Boolean(props.tableKey) && props.columns.length > 1
        || props.columns.length > 4 && columnDefs.value.some((column) => column.enableHiding)));

    const columnVisibility = computed(() => Object.fromEntries(columnDefs.value
        .filter(({ id, enableHiding }) => enableHiding && visibility.value[id] === false)
        .map(({ id }) => [id, false])));
    const columnState = computed(() => ({
        columnOrder: order.value,
        columnPinning: { start: activePin.value ? [activePin.value] : [], end: [] },
        columnVisibility: columnVisibility.value,
    }));

    function onColumnOrderChange(update) {
        if (locked.value) return;
        order.value = functionalUpdate(update, order.value);
        layoutChanged();
    }

    function onColumnVisibilityChange(update) {
        if (locked.value) return;
        visibility.value = functionalUpdate(update, columnVisibility.value);
        if (visibility.value[pinnedColumn.value] === false) pinnedColumn.value = '';
        layoutChanged();
    }

    function applyPresentation(presentation) {
        order.value = presentation.order;
        visibility.value = Object.fromEntries(presentation.hidden.map((key) => [key, false]));
        columnSizes.value = { ...presentation.sizes };
        pinnedColumn.value = presentation.pinned ?? '';
        density.value = presentation.density;
    }

    function readPreferences() {
        const saved = readTablePreferences(storageKey.value, columnDefs.value);
        applyPresentation(saved);
        views.value = saved.views;
        activeView.value = saved.active;
        viewMessage.value = '';
        storageAvailable.value = true;
    }

    // Permissions can change after mount. Translated labels alone should leave drafts intact.
    const columnSchema = computed(() => storageKey.value && JSON.stringify(columnDefs.value.map(
        ({ id, enableHiding, enablePinning }) => [id, enableHiding, enablePinning],
    )));
    watch([contextKey, columnSchema], () => {
        viewName.value = '';
        editedColumn.value = '';
        readPreferences();
    }, { immediate: true });

    function otherTabChangedPreferences(event) {
        if (storageKey.value && (event.key === storageKey.value || event.key === null)) readPreferences();
    }

    watch(storageKey, (key, _, onCleanup) => {
        if (!key || typeof window === 'undefined') return;
        window.addEventListener('storage', otherTabChangedPreferences);
        onCleanup(() => window.removeEventListener('storage', otherTabChangedPreferences));
    }, { immediate: true });

    function currentPresentation() {
        return {
            order: [...order.value],
            hidden: Object.keys(columnVisibility.value),
            density: density.value,
            sizes: { ...columnSizes.value },
            pinned: pinnedColumn.value,
        };
    }

    function savePreferences() {
        if (storageKey.value) storageAvailable.value = writeTablePreferences(storageKey.value, {
            ...currentPresentation(), views: views.value, active: activeView.value,
        }, columnDefs.value);
    }

    function layoutChanged() {
        activeView.value = '';
        viewMessage.value = '';
        savePreferences();
    }

    function selectView(name) {
        if (locked.value) return;
        const view = views.value.find((candidate) => candidate.name === name);
        if (view) applyPresentation(view);
        activeView.value = view?.name ?? '';
        viewMessage.value = '';
        savePreferences();
    }

    function selectDensity(value) {
        if (locked.value || !tableDensities.includes(value) || density.value === value) return;
        density.value = value;
        layoutChanged();
    }

    function changeWidth(value) {
        const id = currentColumn.value;
        if (locked.value || !id || (value !== 'auto' && !columnWidths.includes(value))) return;
        const next = { ...columnSizes.value };
        if (value === 'auto') delete next[id];
        else next[id] = value;
        columnSizes.value = next;
        layoutChanged();
    }

    function pinColumn(checked) {
        if (locked.value || !currentColumn.value) return;
        pinnedColumn.value = checked ? currentColumn.value : '';
        layoutChanged();
    }

    function saveView() {
        if (locked.value || viewNameIssue.value) return;
        const name = tableViewName(viewName.value);
        views.value = [...views.value, { name, ...currentPresentation() }];
        viewName.value = '';
        activeView.value = name;
        savePreferences();
        if (storageAvailable.value) viewMessage.value = 'components.table.viewSaved';
    }

    function removeView() {
        if (locked.value || !activeView.value) return;
        views.value = views.value.filter((view) => view.name !== activeView.value);
        activeView.value = '';
        savePreferences();
        viewMessage.value = storageAvailable.value ? 'components.table.viewRemoved' : '';
    }

    function resetView() {
        if (locked.value) return;
        applyPresentation({ order: [], hidden: [], density: defaultTableDensity });
        layoutChanged();
        viewMessage.value = storageAvailable.value ? 'components.table.viewReset' : '';
    }

    return {
        contextKey, columnDefs, columnState, primary, density, layoutEnabled, showColumnOptions,
        activePin, columnSizes, onColumnOrderChange, onColumnVisibilityChange,
        columnOptions, currentColumn, editedColumn, changeWidth, pinColumn,
        activeView, views, viewName, viewNameIssue, viewMessage, storageAvailable,
        selectView, selectDensity, saveView, removeView, resetView,
    };
}
