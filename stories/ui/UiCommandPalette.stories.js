import { expect, fn, within } from 'storybook/test';
import { ref } from 'vue';
import { UiButton, UiCommandPalette, UiStack, UiText } from '@/components/ui';
import { mobileViewport } from './storyExamples';

const items = [
    { id: 'list', label: 'View applications', description: 'Open your hiring pipeline' },
    { id: 'calendar', label: 'Interview calendar', keywords: ['schedule'], description: 'See upcoming interviews' },
    { id: 'archive', label: 'Archive vacancy', disabled: true },
];

export default {
    title: 'UI/Command Palette',
    component: UiCommandPalette,
    args: { items, title: 'Find a workspace command', onSelect: fn() },
    render: (args) => ({
        components: { UiButton, UiCommandPalette, UiStack, UiText },
        setup() { return { args, open: ref(false), selected: ref('') }; },
        template: `
            <UiStack align="flex-start">
                <UiButton @click="open = true">Search workspace</UiButton>
                <UiText v-if="selected" role="status">Selected {{ selected }}</UiText>
                <UiCommandPalette v-bind="args" v-model:open="open" @select="selected = $event.label" />
            </UiStack>
        `,
    }),
};

export const Default = {};
export const Keyboard = {
    play: async ({ args, canvas, canvasElement, userEvent }) => {
        const trigger = canvas.getByRole('button', { name: 'Search workspace' });
        await userEvent.click(trigger);
        const dialog = await within(canvasElement.ownerDocument.body).findByRole('dialog', { name: 'Find a workspace command' });
        const content = within(dialog);
        const search = content.getByRole('combobox', { name: 'Search commands' });
        await expect(search).toHaveFocus();
        await userEvent.keyboard('{ArrowDown}');
        await expect(content.getByRole('option', { name: /interview calendar/i })).toHaveAttribute('aria-selected', 'true');
        await userEvent.type(search, 'schedule');
        await expect(content.getAllByRole('option')).toHaveLength(1);
        await userEvent.keyboard('{Enter}');
        await expect(args.onSelect).toHaveBeenCalledWith(items[1]);
        await expect(canvas.getByRole('status')).toHaveTextContent('Interview calendar');
        await expect(trigger).toHaveFocus();
    },
};
export const Empty = { args: { items: [], emptyText: 'No commands are available for this workspace.' } };
export const Loading = { args: { items: [], loading: true } };
export const LocalizedMobile = {
    args: { title: 'Befehle für den Arbeitsbereich', placeholder: 'Nach einem Arbeitsbereichsbefehl suchen' },
    globals: mobileViewport,
    play: async ({ canvas, userEvent }) => {
        await userEvent.click(canvas.getByRole('button', { name: 'Search workspace' }));
    },
};
