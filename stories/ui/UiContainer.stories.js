import { UiCard, UiContainer, UiText } from '@/components/ui';
import { longJobTitle, slotStory, narrowViewport } from './storyExamples';

export default {
    title: 'UI/Container',
    component: UiContainer,
    args: { size: 'md', padded: true, title: 'Open vacancies' },
    render: slotStory({ UiCard, UiContainer, UiText }, `
        <UiContainer :size="args.size" :padded="args.padded">
            <UiCard :title="args.title"><UiText>Choose a vacancy to review its hiring progress.</UiText></UiCard>
        </UiContainer>
    `),
    parameters: { layout: 'fullscreen' },
};

export const Default = {};
export const FullWidth = { args: { size: 'full', padded: false } };
export const NarrowMobile = { args: { size: 'sm', title: longJobTitle }, globals: narrowViewport };
