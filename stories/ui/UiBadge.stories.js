import { UiBadge, UiStack } from '@/components/ui';
import { slotStory, narrowViewport } from './storyExamples';

export default {
    title: 'UI/Badge',
    component: UiBadge,
    args: { label: 'Remote' },
    render: slotStory({ UiBadge }, '<UiBadge v-bind="args">{{ args.label }}</UiBadge>'),
};

export const Default = {};
export const TonesAndSizes = {
    render: slotStory({ UiBadge, UiStack }, `
        <UiStack direction="row" align="center" wrap>
            <UiBadge size="sm">Part time</UiBadge>
            <UiBadge variant="info">Hybrid</UiBadge>
            <UiBadge variant="success" dot>Verified</UiBadge>
            <UiBadge variant="warning" size="lg" dot>Needs review</UiBadge>
            <UiBadge variant="danger">Expired</UiBadge>
        </UiStack>
    `),
};
export const LongLabel = { args: { label: 'Unbefristetes Beschäftigungsverhältnis', variant: 'info' }, globals: narrowViewport };
