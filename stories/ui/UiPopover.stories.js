import { expect } from 'storybook/test';
import { UiButton, UiPopover, UiStack, UiText } from '@/components/ui';
import { slotStory } from './storyExamples';

export default {
    title: 'UI/Popover',
    component: UiPopover,
    args: { label: 'Salary details' },
    render: slotStory({ UiButton, UiPopover, UiStack, UiText }, `
        <UiPopover v-bind="args">
            <template #default="{ close }">
                <UiStack gap="3" align="flex-start">
                    <UiText>Gross salary, before taxes and pension contributions.</UiText>
                    <UiButton variant="ghost" size="sm" @click="close">Got it</UiButton>
                </UiStack>
            </template>
        </UiPopover>
    `),
};

export const Default = {};
export const Open = {
    play: async ({ canvas, userEvent }) => {
        await userEvent.click(canvas.getByRole('button', { name: 'Salary details' }));
    },
};
export const Keyboard = {
    play: async ({ canvas, userEvent }) => {
        const trigger = canvas.getByRole('button', { name: 'Salary details' });
        trigger.focus();
        await userEvent.keyboard('{Enter}');
        await expect(trigger).toHaveAttribute('aria-expanded', 'true');
        await userEvent.tab();
        await expect(canvas.getByRole('button', { name: 'Got it' })).toHaveFocus();
        await userEvent.keyboard('{Escape}');
        await expect(trigger).toHaveAttribute('aria-expanded', 'false');
        await expect(trigger).toHaveFocus();
    },
};
export const Disabled = { args: { disabled: true } };
