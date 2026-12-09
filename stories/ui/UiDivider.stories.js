import { expect } from 'storybook/test';
import { UiDivider, UiStack, UiText } from '@/components/ui';
import { slotStory } from './storyExamples';

export default { title: 'UI/Divider', component: UiDivider };

export const Default = {
    render: slotStory({ UiDivider, UiStack, UiText }, `
        <UiStack><UiText>Application details</UiText><UiDivider /><UiText>Activity history</UiText></UiStack>
    `),
};
export const Vertical = {
    render: slotStory({ UiDivider, UiStack, UiText }, `
        <UiStack direction="row"><UiText>Hybrid</UiText><UiDivider orientation="vertical" /><UiText>Full time</UiText></UiStack>
    `),
    play: async ({ canvas }) => {
        await expect(canvas.getByRole('separator')).toHaveAttribute('aria-orientation', 'vertical');
    },
};
export const Decorative = {
    render: slotStory({ UiDivider, UiStack, UiText }, `
        <UiStack><UiText>Personal details</UiText><UiDivider decorative /><UiText>Country and city</UiText></UiStack>
    `),
};
