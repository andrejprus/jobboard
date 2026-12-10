import { expect } from 'storybook/test';
import { UiAvatar, UiStack } from '@/components/ui';
import { slotStory } from './storyExamples';

export default {
    title: 'UI/Avatar',
    component: UiAvatar,
    args: { name: 'Ingrida Žukauskaitė' },
};

export const Default = {};
export const Sizes = {
    render: slotStory({ UiAvatar, UiStack }, `
        <UiStack direction="row" align="center" wrap>
            <UiAvatar name="Asta Vilkaitė" size="sm" />
            <UiAvatar name="Tomás García" />
            <UiAvatar name="Ольга Соколова" size="lg" />
            <UiAvatar name="合同会社東京" size="xl" initials="東" />
            <UiAvatar name="Rūta Žemaitė" size="2xl" />
        </UiStack>
    `),
};
export const UnavailableImage = {
    args: { src: 'data:image/png;base64,invalid', name: 'Ingrida Žukauskaitė' },
    play: async ({ canvas }) => {
        await expect(await canvas.findByText('IŽ')).toBeVisible();
        await expect(canvas.getByRole('img', { name: 'Ingrida Žukauskaitė' })).toBeVisible();
    },
};
