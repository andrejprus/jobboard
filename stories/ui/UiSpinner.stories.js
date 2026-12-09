import { expect } from 'storybook/test';
import { UiSpinner, UiStack } from '@/components/ui';
import { slotStory } from './storyExamples';

export default {
    title: 'UI/Spinner',
    component: UiSpinner,
    args: { label: 'Loading applications' },
};

export const Default = {
    play: async ({ canvas }) => {
        await expect(canvas.getByRole('status', { name: 'Loading applications' })).toBeVisible();
    },
};
export const Sizes = {
    render: slotStory({ UiSpinner, UiStack }, `
        <UiStack direction="row" align="center">
            <UiSpinner size="sm" label="Saving" />
            <UiSpinner label="Checking availability" />
            <UiSpinner size="lg" label="Loading report" />
        </UiStack>
    `),
};
