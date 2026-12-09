import { expect, within } from 'storybook/test';
import { h } from 'vue';
import { UiModal, UiText } from '@/components/ui';
import { dialogStory } from './dialogStory';
import { mobileViewport } from './storyExamples';

export default {
    title: 'UI/Modal',
    component: UiModal,
    args: { title: 'Interview details', description: 'System design with the backend team.' },
    render: dialogStory(UiModal, {
        trigger: 'View interview details',
        body: () => h(UiText, null, () => 'Wednesday at 10:30 in Europe/Vilnius.'),
    }),
};

export const Default = {};
export const Open = {
    play: async ({ canvas, userEvent }) => {
        await userEvent.click(canvas.getByRole('button', { name: 'View interview details' }));
    },
};
export const Keyboard = {
    play: async ({ canvas, canvasElement, userEvent }) => {
        const open = canvas.getByRole('button', { name: 'View interview details' });
        await userEvent.click(open);
        const dialog = await within(canvasElement.ownerDocument.body).findByRole('dialog', { name: 'Interview details' });
        const content = within(dialog);
        await expect(content.getByRole('button', { name: 'Done' })).toHaveFocus();
        await userEvent.tab();
        await expect(content.getByRole('button', { name: 'Close dialog' })).toHaveFocus();
        await userEvent.keyboard('{Escape}');
        await expect(dialog).not.toBeInTheDocument();
        await expect(open).toHaveFocus();
    },
};
export const Busy = { args: { busy: true, description: 'Updating the invitation.' } };
export const LocalizedMobile = {
    args: { title: 'Bestätigung des geänderten Vorstellungsgesprächstermins', size: 'sm' },
    globals: mobileViewport,
};
