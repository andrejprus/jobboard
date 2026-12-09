import { UiStack, UiText } from '@/components/ui';
import { longJobTitle, slotStory, narrowViewport } from './storyExamples';

export default {
    title: 'UI/Text',
    component: UiText,
    args: { text: 'Your application was sent to the hiring team.' },
    render: slotStory({ UiText }, '<UiText v-bind="args">{{ args.text }}</UiText>'),
};

export const Default = {};
export const ScalesAndTones = {
    render: slotStory({ UiStack, UiText }, `
        <UiStack gap="2">
            <UiText size="lg" weight="semibold">Next interview</UiText>
            <UiText>System design with the backend team</UiText>
            <UiText size="sm" tone="secondary">Please join via the calendar invitation.</UiText>
            <UiText as="small" size="xs" tone="muted">09:00 Europe/Vilnius</UiText>
        </UiStack>
    `),
};
export const TruncatedTitle = {
    args: { text: longJobTitle, truncate: true },
    globals: narrowViewport,
    render: slotStory({ UiText }, '<div style="max-inline-size: 15rem"><UiText :title="args.text" truncate>{{ args.text }}</UiText></div>'),
};
