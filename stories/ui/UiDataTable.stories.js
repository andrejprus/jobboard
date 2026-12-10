import { expect, fn, within } from 'storybook/test';
import { computed, ref } from 'vue';
import { UiDataTable, UiStatusBadge } from '@/components/ui';
import { longJobTitle, mobileViewport } from './storyExamples';

const columns = [
    { key: 'title', label: 'Vacancy', sortable: true },
    { key: 'status', label: 'Status' },
    { key: 'applications', label: 'Applications', align: 'right', sortable: true },
];

const rows = [
    { id: 1, title: 'Backend developer', status: 'active', applications: 11 },
    { id: 2, title: 'Product designer', status: 'pending', applications: 4 },
    { id: 3, title: 'QA engineer', status: 'archived', applications: 6 },
];

export default {
    title: 'UI/Data Table',
    component: UiDataTable,
    args: { caption: 'Company vacancies', columns, rows, emptyTitle: 'No vacancies', emptyMessage: 'Publish a vacancy to receive applications.' },
    render: (args) => ({
        components: { UiDataTable, UiStatusBadge },
        setup() {
            const sort = ref({ key: null, dir: 'asc' });
            const page = ref(1);
            const selectedIds = ref([]);
            const visibleRows = computed(() => {
                const { key, dir } = sort.value;
                const entries = key ? args.rows.toSorted((a, b) => {
                    const order = typeof a[key] === 'number' ? a[key] - b[key] : a[key].localeCompare(b[key]);
                    return dir === 'asc' ? order : -order;
                }) : args.rows;
                return args.lastPage > 1 ? entries.slice((page.value - 1) * 2, page.value * 2) : entries;
            });
            return { args, sort, visibleRows, page, selectedIds };
        },
        template: `
            <UiDataTable v-bind="args" :rows="visibleRows" :sort="sort" v-model:page="page" v-model:selected-ids="selectedIds" @sort="sort = $event">
                <template #cell-status="{ value }"><UiStatusBadge :status="value" /></template>
            </UiDataTable>
        `,
    }),
};

export const Default = {};
export const Sorting = {
    play: async ({ canvas, userEvent }) => {
        const sort = canvas.getByRole('button', { name: 'Applications' });
        sort.focus();
        await userEvent.keyboard('{Enter}');
        await expect(canvas.getByRole('columnheader', { name: /applications/i })).toHaveAttribute('aria-sort', 'ascending');
        await expect(canvas.getAllByRole('row')[1]).toHaveTextContent('Product designer');
        await userEvent.keyboard('{Enter}');
        await expect(canvas.getAllByRole('row')[1]).toHaveTextContent('Backend developer');
    },
};
export const Paginated = {
    args: { lastPage: 2, total: 3 },
    play: async ({ canvas, userEvent }) => {
        await userEvent.click(canvas.getByRole('button', { name: 'Next' }));
        await expect(canvas.getByText('QA engineer')).toBeVisible();
        await expect(canvas.queryByText('Backend developer')).not.toBeInTheDocument();
    },
};
export const Empty = { args: { rows: [] } };
export const PageSelection = {
    args: { selectable: true, bulkActions: [{ key: 'archive', label: 'Archive vacancies' }], onBulkAction: fn() },
    play: async ({ args, canvas, canvasElement, userEvent }) => {
        await userEvent.click(canvas.getByRole('checkbox', { name: 'Select Product designer' }));
        await userEvent.click(canvas.getByRole('button', { name: 'Archive vacancies' }));
        const dialog = within(canvasElement.ownerDocument.body).getByRole('alertdialog');
        await expect(dialog).toHaveTextContent('Records selected: 1');
        await expect(args.onBulkAction).not.toHaveBeenCalled();
        await userEvent.click(within(dialog).getByRole('button', { name: 'Archive vacancies' }));
        await expect(args.onBulkAction).toHaveBeenCalledWith({ key: 'archive', ids: [2] });
    },
};
export const Loading = { args: { loading: true } };
export const InteractionDisabled = {
    args: { disabled: true, lastPage: 2, total: 3 },
    play: async ({ canvas }) => {
        await expect(canvas.getByRole('button', { name: 'Applications' })).toBeDisabled();
        await expect(canvas.getByRole('button', { name: 'Next' })).toBeDisabled();
        await expect(canvas.getByText('Backend developer')).toBeVisible();
    },
};
export const Error = {
    args: { error: 'Could not load vacancies. Check your connection and try again.', onRetry: fn() },
    play: async ({ args, canvas, userEvent }) => {
        await expect(canvas.getByRole('alert')).toHaveTextContent('Could not load vacancies');
        await userEvent.click(canvas.getByRole('button', { name: 'Try again' }));
        await expect(args.onRetry).toHaveBeenCalledOnce();
    },
};
export const LocalizedMobile = {
    args: {
        caption: 'Stellenausschreibungen des Unternehmens',
        columns: columns.map((column, i) => ({ ...column, label: ['Stellenausschreibung', 'Veröffentlichungsstatus', 'Bewerbungen'][i] })),
        rows: [{ id: 1, title: longJobTitle, status: 'active', applications: 11 }],
    },
    globals: mobileViewport,
};
