import { expect } from 'storybook/test';
import { UiIcon, UiStack } from '@/components/ui';
import { slotStory } from './storyExamples';

export default {
    title: 'UI/Icon',
    component: UiIcon,
    args: { name: 'calendar', label: 'Interview calendar', size: 'primary' },
};

export const Default = {
    play: async ({ canvas }) => {
        await expect(canvas.getByRole('img', { name: 'Interview calendar' })).toBeVisible();
    },
};
export const WorkplaceAndKeyboard = {
    render: slotStory({ UiIcon, UiStack }, `
        <UiStack direction="row" gap="5" align="center" wrap>
            <UiIcon name="work-from-home" label="Work from home" />
            <UiIcon name="remote" label="Remote work" />
            <UiIcon name="keyboard-help" label="Keyboard shortcuts" />
        </UiStack>
    `),
    play: async ({ canvas }) => {
        await expect(canvas.getByRole('img', { name: 'Work from home' })).toHaveClass('lucide-house');
        await expect(canvas.getByRole('img', { name: 'Remote work' })).toHaveClass('lucide-laptop');
        await expect(canvas.getByRole('img', { name: 'Keyboard shortcuts' })).toHaveClass('lucide-keyboard');
    },
};

export const DecorativeAndSizes = {
    render: slotStory({ UiIcon, UiStack }, `
        <UiStack direction="row" gap="5" align="center" wrap>
            <span><UiIcon name="location" size="inline" /> Vilnius</span>
            <span><UiIcon name="favorites" size="button" /> Saved</span>
            <span><UiIcon name="ats" size="navigation" /> Hiring pipeline</span>
            <UiIcon name="success" size="primary" label="Verification complete" />
        </UiStack>
    `),
    play: async ({ canvas }) => {
        await expect(canvas.getAllByRole('img')).toHaveLength(1);
    },
};
