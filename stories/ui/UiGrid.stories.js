import { UiCard, UiGrid, UiText } from '@/components/ui';
import { slotStory, narrowViewport } from './storyExamples';

export default {
    title: 'UI/Grid',
    component: UiGrid,
    args: { columns: 3, minWidth: '14rem', gap: 4 },
    render: slotStory({ UiCard, UiGrid, UiText }, `
        <UiGrid v-bind="args">
            <UiCard title="Applications"><UiText>12 received this week</UiText></UiCard>
            <UiCard title="Interviews"><UiText>4 scheduled</UiText></UiCard>
            <UiCard title="Offers"><UiText>2 awaiting replies</UiText></UiCard>
        </UiGrid>
    `),
};

export const Default = {};
export const TwoColumns = { args: { columns: 2, gap: 2 } };
export const ResponsiveMobile = { globals: narrowViewport };
