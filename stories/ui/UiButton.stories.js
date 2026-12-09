import { expect, fn } from 'storybook/test';
import { UiButton, UiIcon, UiStack } from '@/components/ui';
import { longInterviewLabel, slotStory, narrowViewport } from './storyExamples';

export default {
    title: 'UI/Button',
    component: UiButton,
    args: { label: 'Save vacancy', onClick: fn() },
    argTypes: {
        label: { control: 'text' },
        variant: { control: 'select', options: ['primary', 'secondary', 'ghost', 'danger'] },
        size: { control: 'select', options: ['sm', 'md', 'lg'] },
    },
    render: slotStory({ UiButton }, '<UiButton v-bind="args">{{ args.label }}</UiButton>'),
};

export const Default = {
    play: async ({ args, canvas, userEvent }) => {
        await userEvent.click(canvas.getByRole('button', { name: 'Save vacancy' }));
        await expect(args.onClick).toHaveBeenCalledOnce();
    },
};

export const Variants = {
    render: slotStory({ UiButton, UiIcon, UiStack }, `
        <UiStack direction="row" align="center" wrap>
            <UiButton size="sm">Save</UiButton>
            <UiButton variant="secondary">Preview</UiButton>
            <UiButton variant="ghost" size="lg">Cancel</UiButton>
            <UiButton variant="danger"><template #leading><UiIcon name="delete" size="button" /></template>Delete draft</UiButton>
        </UiStack>
    `),
};

export const LoadingAndDisabled = {
    render: slotStory({ UiButton, UiStack }, `
        <UiStack direction="row" wrap>
            <UiButton loading loading-label="Saving vacancy">Saving vacancy</UiButton>
            <UiButton disabled variant="secondary">Publish vacancy</UiButton>
            <UiButton readonly variant="ghost">Closing date fixed</UiButton>
        </UiStack>
    `),
    play: async ({ canvas }) => {
        const saving = canvas.getByRole('button', { name: /saving vacancy/i });
        await expect(saving).toHaveAttribute('aria-busy', 'true');
        await expect(saving).toBeDisabled();
        await expect(canvas.getByRole('button', { name: 'Publish vacancy' })).toBeDisabled();
    },
};

export const LongLabel = { args: { label: longInterviewLabel }, globals: narrowViewport };
