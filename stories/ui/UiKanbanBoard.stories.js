import { expect, within } from 'storybook/test';
import { ref } from 'vue';
import { UiBadge, UiKanbanBoard, UiStack, UiText } from '@/components/ui';
import { mobileViewport } from './storyExamples';

const columns = [
    { key: 'review', name: 'Review', applications: [{ id: 1, name: 'Ingrida Žukauskaitė', role: 'Backend developer' }, { id: 2, name: 'Tomás García', role: 'Product designer' }] },
    { key: 'interview', name: 'Interview', applications: [{ id: 3, name: 'Asta Vilkaitė', role: 'QA engineer' }] },
    { key: 'offer', name: 'Offer', applications: [] },
];

export default {
    title: 'UI/Kanban Board',
    component: UiKanbanBoard,
    args: { columns },
    render: (args) => ({
        components: { UiBadge, UiKanbanBoard, UiStack, UiText },
        setup() {
            const stages = ref(args.columns);
            const announcement = ref('');
            function move({ item, from, to }) {
                stages.value = stages.value.map((column) => {
                    if (column.key === from) return { ...column, applications: column.applications.filter((application) => application.id !== item.id) };
                    if (column.key === to) return { ...column, applications: [...column.applications, item] };
                    return column;
                });
                announcement.value = item.name + ' moved to ' + stages.value.find((column) => column.key === to).name;
            }
            return { args, stages, announcement, move };
        },
        template: `
            <UiStack>
                <UiKanbanBoard v-bind="args" :columns="stages" @move="move">
                    <template #card="{ item }"><UiText weight="semibold">{{ item.name }}</UiText><UiBadge size="sm">{{ item.role }}</UiBadge></template>
                </UiKanbanBoard>
                <UiText v-if="announcement" role="status">{{ announcement }}</UiText>
            </UiStack>
        `,
    }),
};

export const Default = {};
export const MoveCandidate = {
    play: async ({ canvas, userEvent }) => {
        const move = canvas.getByRole('combobox', { name: 'Move to stage: Ingrida Žukauskaitė' });
        await userEvent.selectOptions(move, 'interview');
        await expect(canvas.getByRole('status')).toHaveTextContent('Ingrida Žukauskaitė moved to Interview');
        const interview = canvas.getByRole('heading', { name: 'Interview' }).closest('section');
        await expect(within(interview).getByText('Ingrida Žukauskaitė')).toBeVisible();
    },
};
export const ReadOnly = { args: { readonly: true } };
export const Loading = { args: { columns: columns.map((column) => ({ ...column, applications: [] })), loading: true, emptyText: 'Loading candidates…' } };
export const LocalizedMobile = {
    args: {
        columns: columns.map((column, i) => ({ ...column, name: ['Bewerbungen in Bearbeitung', 'Geplante Vorstellungsgespräche', 'Ausstehende Stellenangebote'][i] })),
        label: 'Einstellungsphasen', moveLabel: 'In eine andere Phase verschieben', emptyText: 'In dieser Phase gibt es keine Bewerbungen',
    },
    globals: mobileViewport,
};
