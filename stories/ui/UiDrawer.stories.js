import { expect, within } from 'storybook/test';
import { h } from 'vue';
import { UiDrawer, UiStack, UiText } from '@/components/ui';
import { dialogStory } from './dialogStory';
import { mobileViewport } from './storyExamples';

export default {
    title: 'UI/Drawer',
    component: UiDrawer,
    args: { title: 'Candidate details', side: 'right', size: 'sm' },
    render: dialogStory(UiDrawer, {
        trigger: 'Open candidate details',
        body: () => h(UiStack, { gap: 2 }, () => [
            h(UiText, { weight: 'semibold' }, () => 'Ingrida Žukauskaitė'),
            h(UiText, null, () => 'Backend engineer · Vilnius · Hybrid'),
        ]),
    }),
};

export const Default = {};
export const LeftDrawer = {
    args: { side: 'left', title: 'Bewerbungsprofil und berufliche Qualifikationen' },
    globals: mobileViewport,
    play: async ({ canvas, userEvent }) => {
        await userEvent.click(canvas.getByRole('button', { name: 'Open candidate details' }));
    },
};
export const Keyboard = {
    play: async ({ canvas, canvasElement, userEvent }) => {
        const trigger = canvas.getByRole('button', { name: 'Open candidate details' });
        await userEvent.click(trigger);
        const drawer = await within(canvasElement.ownerDocument.body).findByRole('dialog', { name: 'Candidate details' });
        await expect(drawer).toHaveAttribute('data-placement', 'right');
        await userEvent.keyboard('{Escape}');
        await expect(drawer).not.toBeInTheDocument();
        await expect(trigger).toHaveFocus();
    },
};
