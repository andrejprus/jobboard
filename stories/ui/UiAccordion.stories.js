import { expect } from 'storybook/test';
import { UiAccordion } from '@/components/ui';
import { narrowViewport } from './storyExamples';

const items = [
    { id: 'notice', label: 'How will I be notified?', content: 'New interview invitations are sent to your inbox.' },
    { id: 'schedule', label: 'How can I change the interview time?', content: 'Open the invitation and suggest a different time.' },
    { id: 'feedback', label: 'Interview feedback', content: 'Feedback is available after the interview.', disabled: true },
];

export default {
    title: 'UI/Accordion',
    component: UiAccordion,
    args: { items },
};

export const Default = { args: { modelValue: 'notice' } };
export const Keyboard = {
    play: async ({ canvas, userEvent }) => {
        canvas.getByRole('button', { name: items[0].label }).focus();
        await userEvent.keyboard('{ArrowDown}');
        const schedule = canvas.getByRole('button', { name: items[1].label });
        await expect(schedule).toHaveFocus();
        await userEvent.keyboard('{Enter}');
        await expect(schedule).toHaveAttribute('aria-expanded', 'true');
        await expect(canvas.getByRole('region', { name: items[1].label })).toBeVisible();
        await userEvent.keyboard('{ArrowDown}');
        await expect(canvas.getByRole('button', { name: items[0].label })).toHaveFocus();
    },
};
export const MultipleOpen = { args: { multiple: true, modelValue: ['notice', 'schedule'] }, globals: narrowViewport };
export const Disabled = { args: { disabled: true } };
