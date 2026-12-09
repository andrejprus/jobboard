import { expect, fn, within } from 'storybook/test';
import { ref } from 'vue';
import { UiButton, UiConfirmDialog } from '@/components/ui';
import { mobileViewport } from './storyExamples';

export default {
    title: 'UI/Confirm Dialog',
    component: UiConfirmDialog,
    args: {
        title: 'Delete draft vacancy?',
        description: 'This will remove the draft and its screening questions.',
        confirmLabel: 'Delete draft',
        onConfirm: fn(),
        onCancel: fn(),
    },
    render: (args) => ({
        components: { UiButton, UiConfirmDialog },
        setup() { return { args, open: ref(false) }; },
        template: `
            <UiButton variant="danger" @click="open = true">Delete vacancy</UiButton>
            <UiConfirmDialog v-bind="args" v-model:open="open" />
        `,
    }),
};

export const Default = {};
export const ConfirmAndCancel = {
    play: async ({ args, canvas, canvasElement, userEvent }) => {
        const trigger = canvas.getByRole('button', { name: 'Delete vacancy' });
        const body = within(canvasElement.ownerDocument.body);
        await userEvent.click(trigger);
        const first = await body.findByRole('alertdialog', { name: 'Delete draft vacancy?' });
        const cancel = within(first).getByRole('button', { name: 'Cancel' });
        await expect(cancel).toHaveFocus();
        await userEvent.keyboard('{Enter}');
        await expect(args.onCancel).toHaveBeenCalledWith('button');
        await expect(trigger).toHaveFocus();
        await userEvent.click(trigger);
        const second = await body.findByRole('alertdialog', { name: 'Delete draft vacancy?' });
        await userEvent.click(within(second).getByRole('button', { name: 'Delete draft' }));
        await expect(args.onConfirm).toHaveBeenCalledOnce();
        await expect(second).not.toBeInTheDocument();
    },
};
export const Loading = { args: { loading: true } };
export const Disabled = { args: { disabled: true } };
export const LocalizedMobile = {
    args: { title: 'Entwurf der Stellenausschreibung löschen?', description: 'Der Entwurf und alle dazugehörigen Fragen werden gelöscht.', confirmLabel: 'Entwurf löschen', cancelLabel: 'Abbrechen' },
    globals: mobileViewport,
    play: async ({ canvas, userEvent }) => {
        await userEvent.click(canvas.getByRole('button', { name: 'Delete vacancy' }));
    },
};
