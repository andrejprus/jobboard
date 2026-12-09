import { expect, fn } from 'storybook/test';
import { UiErrorState } from '@/components/ui';
import { narrowViewport } from './storyExamples';

export default {
    title: 'UI/Error State',
    component: UiErrorState,
    args: { title: 'Could not load applications', message: 'Check your connection and try again.', onRetry: fn() },
};

export const Default = {
    play: async ({ args, canvas, userEvent }) => {
        await expect(canvas.getByRole('alert')).toHaveTextContent('Could not load applications');
        await userEvent.click(canvas.getByRole('button', { name: 'Try again' }));
        await expect(args.onRetry).toHaveBeenCalledOnce();
    },
};
export const Localized = {
    args: { title: 'Bewerbungsunterlagen konnten nicht geladen werden', actionLabel: 'Erneut versuchen' },
    globals: narrowViewport,
};
