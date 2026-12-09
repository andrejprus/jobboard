import { expect } from 'storybook/test';
import { ref } from 'vue';
import { UiButton, UiStack, UiToast } from '@/components/ui';
import { mobileViewport } from './storyExamples';

export default {
    title: 'UI/Toast',
    component: UiToast,
    args: { title: 'Vacancy saved', message: 'You can find it in your favorites.', variant: 'success' },
    render: (args) => ({
        components: { UiButton, UiStack, UiToast },
        setup() { return { args, open: ref(false) }; },
        template: `
            <UiStack align="flex-start">
                <UiButton @click="open = true">Save vacancy</UiButton>
                <UiToast v-bind="args" v-model:open="open" />
            </UiStack>
        `,
    }),
};

export const Default = {
    play: async ({ canvas, userEvent }) => {
        const save = canvas.getByRole('button', { name: 'Save vacancy' });
        await userEvent.click(save);
        await expect(canvas.getByRole('status')).toHaveTextContent('Vacancy saved');
        await userEvent.click(canvas.getByRole('button', { name: 'Dismiss' }));
        await expect(canvas.queryByRole('status')).not.toBeInTheDocument();
    },
};
export const Timed = { args: { duration: 5000 } };
export const Error = {
    args: { title: 'Favoriten konnten nicht gespeichert werden', message: 'Versuchen Sie es erneut.', variant: 'danger' },
    globals: mobileViewport,
};
