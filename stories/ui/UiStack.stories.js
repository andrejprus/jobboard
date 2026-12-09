import { UiBadge, UiStack } from '@/components/ui';
import { slotStory, narrowViewport } from './storyExamples';

export default {
    title: 'UI/Stack',
    component: UiStack,
    args: { direction: 'column', align: 'flex-start', gap: 3 },
    render: slotStory({ UiBadge, UiStack }, `
        <UiStack v-bind="args">
            <UiBadge>Laravel</UiBadge>
            <UiBadge>SQLite</UiBadge>
            <UiBadge>Barrierefreie Webentwicklung</UiBadge>
            <UiBadge>Techninė dokumentacija</UiBadge>
        </UiStack>
    `),
};

export const Default = {};
export const WrappingRow = { args: { direction: 'row', wrap: true }, globals: narrowViewport };
