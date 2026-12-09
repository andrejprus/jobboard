import { UiButton, UiCard, UiHeading, UiSkeleton, UiStack, UiText } from '@/components/ui';
import { longJobTitle, slotStory, narrowViewport } from './storyExamples';

export default {
    title: 'UI/Card',
    component: UiCard,
    args: { title: 'Interview details', body: 'System design with the backend team, Wednesday at 10:30.' },
    render: slotStory({ UiCard, UiText }, '<UiCard v-bind="args"><UiText>{{ args.body }}</UiText></UiCard>'),
};

export const Default = {};
export const HeaderAndFooter = {
    args: { title: longJobTitle, variant: 'elevated', padding: 'lg' },
    globals: narrowViewport,
    render: slotStory({ UiButton, UiCard, UiHeading, UiText }, `
        <UiCard v-bind="args" as="article">
            <template #header><UiHeading>{{ args.title }}</UiHeading></template>
            <UiText>Vilnius · Hybrid · Full time</UiText>
            <template #footer><UiButton variant="secondary" size="sm">View vacancy</UiButton></template>
        </UiCard>
    `),
};
export const Loading = {
    render: slotStory({ UiCard, UiSkeleton, UiStack }, `
        <UiCard variant="muted" loading aria-label="Loading interview details">
            <UiStack gap="3"><UiSkeleton width="40%" /><UiSkeleton width="85%" /></UiStack>
        </UiCard>
    `),
};
