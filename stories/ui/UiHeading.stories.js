import { expect } from 'storybook/test';
import { UiHeading, UiStack } from '@/components/ui';
import { longJobTitle, slotStory, narrowViewport } from './storyExamples';

export default {
    title: 'UI/Heading',
    component: UiHeading,
    args: { text: 'Company dashboard', as: 'h1', size: 'lg' },
    render: slotStory({ UiHeading }, '<UiHeading v-bind="args">{{ args.text }}</UiHeading>'),
};

export const Default = {
    play: async ({ canvas }) => {
        await expect(canvas.getByRole('heading', { level: 1, name: 'Company dashboard' })).toBeVisible();
    },
};
export const Hierarchy = {
    render: slotStory({ UiHeading, UiStack }, `
        <UiStack gap="3">
            <UiHeading as="h1" size="xl">Your career workspace</UiHeading>
            <UiHeading as="h2" size="lg">Applications</UiHeading>
            <UiHeading as="h3" size="md" tone="secondary">Awaiting a reply</UiHeading>
            <UiHeading as="h4" size="sm">Application history</UiHeading>
        </UiStack>
    `),
};
export const LongLocalizedTitle = { args: { text: longJobTitle }, globals: narrowViewport };
