import { expect, fn } from 'storybook/test';
import { UiAlert, UiIcon, UiStack } from '@/components/ui';
import { slotStory, narrowViewport } from './storyExamples';

export default {
    title: 'UI/Alert',
    component: UiAlert,
    args: { title: 'Interview invitation', message: 'Please respond by Wednesday.' },
};

export const Default = {};
export const Tones = {
    render: slotStory({ UiAlert, UiIcon, UiStack }, `
        <UiStack gap="2">
            <UiAlert variant="info" title="Update available" message="A recruiter sent you a message."><template #icon><UiIcon name="info" /></template></UiAlert>
            <UiAlert variant="success" title="Application sent" message="The hiring team received your application." />
            <UiAlert variant="warning" title="Complete your profile" message="Add your preferred work location." />
            <UiAlert variant="danger" announce title="Changes could not be saved" message="Check your connection and try again." />
        </UiStack>
    `),
};

export const Dismissible = {
    args: { dismissible: true, onDismiss: fn(), title: 'Bestätigung des geänderten Vorstellungsgesprächstermins' },
    globals: narrowViewport,
    play: async ({ args, canvas, userEvent }) => {
        await userEvent.click(canvas.getByRole('button', { name: 'Dismiss' }));
        await expect(args.onDismiss).toHaveBeenCalledOnce();
    },
};
