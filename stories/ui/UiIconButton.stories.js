import { expect, fn } from 'storybook/test';
import { UiIcon, UiIconButton, UiStack } from '@/components/ui';
import { slotStory } from './storyExamples';

export default {
    title: 'UI/Icon Button',
    component: UiIconButton,
    args: { label: 'Edit vacancy', icon: 'edit', onClick: fn() },
    render: slotStory({ UiIcon, UiIconButton }, `
        <UiIconButton v-bind="args"><UiIcon :name="args.icon" size="button" /></UiIconButton>
    `),
};

export const Default = {
    play: async ({ args, canvas, userEvent }) => {
        const button = canvas.getByRole('button', { name: 'Edit vacancy' });
        button.focus();
        await userEvent.keyboard('{Enter}');
        await expect(args.onClick).toHaveBeenCalledOnce();
    },
};
export const SizesAndStates = {
    render: slotStory({ UiIcon, UiIconButton, UiStack }, `
        <UiStack direction="row" align="center" wrap>
            <UiIconButton label="Search" size="sm"><UiIcon name="search" size="button" /></UiIconButton>
            <UiIconButton label="Save to favorites" variant="secondary"><UiIcon name="favorites" size="button" /></UiIconButton>
            <UiIconButton label="Archive vacancy" size="lg" variant="danger"><UiIcon name="archive" size="primary" /></UiIconButton>
            <UiIconButton label="Remove from favorites" disabled><UiIcon name="delete" size="button" /></UiIconButton>
        </UiStack>
    `),
};
