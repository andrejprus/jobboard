import { expect } from 'storybook/test';
import backdrop from '../assets/workspace-preview.jpg';
import { UiImage, UiText } from '@/components/ui';
import { slotStory, narrowViewport } from './storyExamples';

export default {
    title: 'UI/Image',
    component: UiImage,
    args: { src: backdrop, alt: 'Illustrated JobBoard workspace', width: 640, height: 360, aspectRatio: '16 / 9' },
};

export const Default = {};
export const Contained = {
    args: { fit: 'contain', radius: 'lg', aspectRatio: '4 / 3' },
    globals: narrowViewport,
};
export const UnavailableImage = {
    args: { src: 'data:image/png;base64,invalid' },
    render: slotStory({ UiImage, UiText }, `
        <UiImage v-bind="args"><template #fallback><UiText>Company cover unavailable</UiText></template></UiImage>
    `),
    play: async ({ canvas }) => {
        await expect(await canvas.findByText('Company cover unavailable')).toBeVisible();
        await expect(canvas.getByRole('img', { name: 'Illustrated JobBoard workspace' })).toBeVisible();
    },
};
