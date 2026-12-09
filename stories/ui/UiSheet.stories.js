import { expect, within } from 'storybook/test';
import { h } from 'vue';
import { UiSheet, UiStack, UiText } from '@/components/ui';
import { dialogStory } from './dialogStory';
import { mobileViewport } from './storyExamples';

export default {
    title: 'UI/Sheet',
    component: UiSheet,
    args: { title: 'Interview invitation', description: 'Wednesday at 10:30, Europe/Vilnius.' },
    globals: mobileViewport,
    render: dialogStory(UiSheet, {
        trigger: 'View interview invitation',
        body: () => h(UiStack, { gap: 2 }, () => [
            h(UiText, { weight: 'medium' }, () => 'Backend system design'),
            h(UiText, null, () => 'Remote interview with the hiring team'),
        ]),
        primary: 'Close invitation',
    }),
};

export const Default = {};
export const LongDescription = {
    args: {
        title: 'Darbo pokalbio kvietimas',
        description: 'Prisijunkite prie nuotolinio darbo pokalbio su darbuotojų atrankos ir programinės įrangos kūrimo komandomis.',
    },
    play: async ({ canvas, userEvent }) => {
        await userEvent.click(canvas.getByRole('button', { name: 'View interview invitation' }));
    },
};
export const Keyboard = {
    play: async ({ canvas, canvasElement, userEvent }) => {
        const trigger = canvas.getByRole('button', { name: 'View interview invitation' });
        await userEvent.click(trigger);
        const sheet = await within(canvasElement.ownerDocument.body).findByRole('dialog', { name: 'Interview invitation' });
        await expect(sheet).toHaveAttribute('data-placement', 'bottom');
        const dismiss = within(sheet).getByRole('button', { name: 'Close invitation' });
        await expect(dismiss).toHaveFocus();
        await userEvent.keyboard('{Enter}');
        await expect(sheet).not.toBeInTheDocument();
        await expect(trigger).toHaveFocus();
    },
};
