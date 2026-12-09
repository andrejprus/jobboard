import { UiCard, UiSkeleton, UiStack } from '@/components/ui';
import { slotStory, narrowViewport } from './storyExamples';

export default {
    title: 'UI/Skeleton',
    component: UiSkeleton,
    args: { width: '12rem', height: '1em' },
};

export const Default = {};
export const LoadingCard = {
    globals: narrowViewport,
    render: slotStory({ UiCard, UiSkeleton, UiStack }, `
        <UiCard loading aria-label="Loading candidate profile">
            <UiStack direction="row" align="center">
                <UiSkeleton shape="circle" width="3rem" height="3rem" />
                <UiStack gap="2" style="flex: 1"><UiSkeleton width="70%" /><UiSkeleton width="45%" /></UiStack>
            </UiStack>
            <UiSkeleton shape="card" width="100%" height="4rem" class="mt-4" />
        </UiCard>
    `),
};
