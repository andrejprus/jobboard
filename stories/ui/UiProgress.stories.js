import { expect } from 'storybook/test';
import { UiProgress, UiStack } from '@/components/ui';
import { slotStory, narrowViewport } from './storyExamples';

export default {
    title: 'UI/Progress',
    component: UiProgress,
    args: { label: 'Profile completion', value: 75, showValue: true },
};

export const Default = {
    play: async ({ canvas }) => {
        await expect(canvas.getByRole('progressbar', { name: 'Profile completion' })).toHaveAttribute('value', '75');
    },
};
export const Indeterminate = { args: { label: 'Uploading résumé', value: null, showValue: false } };
export const SizesAndTones = {
    globals: narrowViewport,
    render: slotStory({ UiProgress, UiStack }, `
        <UiStack>
            <UiProgress label="Erfahrung und Qualifikationen" :value="31" size="sm" variant="warning" show-value />
            <UiProgress label="Profilio užpildymas" :value="78" show-value />
            <UiProgress label="Kontaktinformationen" :value="100" size="lg" variant="success" show-value />
        </UiStack>
    `),
};
