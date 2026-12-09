import { expect } from 'storybook/test';
import { UiButton, UiTooltip } from '@/components/ui';
import { slotStory, mobileViewport } from './storyExamples';

export default {
    title: 'UI/Tooltip',
    component: UiTooltip,
    args: { text: 'Only authorized members can see recruiter notes.', label: 'About recruiter notes' },
};

export const Default = {};
export const Keyboard = {
    play: async ({ canvas, userEvent }) => {
        const trigger = canvas.getByRole('button', { name: 'About recruiter notes' });
        trigger.focus();
        const tooltip = await canvas.findByRole('tooltip');
        await expect(tooltip).toBeVisible();
        await expect(trigger).toHaveAttribute('aria-describedby', tooltip.id);
        await userEvent.keyboard('{Escape}');
        await expect(tooltip).not.toBeVisible();
        await expect(trigger).toHaveFocus();
    },
};
export const CustomTrigger = {
    args: { placement: 'bottom', text: 'Zugriff auf vertrauliche Bewerbungsunterlagen' },
    globals: mobileViewport,
    render: slotStory({ UiButton, UiTooltip }, `
        <UiTooltip v-bind="args"><template #default="{ attrs }"><UiButton v-bind="attrs" variant="secondary">Access details</UiButton></template></UiTooltip>
    `),
    play: async ({ canvas, userEvent }) => {
        await userEvent.hover(canvas.getByRole('button', { name: 'Access details' }));
        await expect(await canvas.findByRole('tooltip')).toBeVisible();
    },
};
export const Disabled = { args: { disabled: true } };
