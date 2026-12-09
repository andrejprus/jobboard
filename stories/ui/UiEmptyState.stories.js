import { expect, fn } from 'storybook/test';
import { UiEmptyState } from '@/components/ui';
import { narrowViewport } from './storyExamples';

export default {
    title: 'UI/Empty State',
    component: UiEmptyState,
    args: { title: 'No favorites yet', message: 'Save a vacancy to compare it with other opportunities.' },
};

export const Default = {};
export const WithAction = {
    args: { actionLabel: 'Find vacancies', onAction: fn() },
    play: async ({ args, canvas, userEvent }) => {
        await userEvent.click(canvas.getByRole('button', { name: 'Find vacancies' }));
        await expect(args.onAction).toHaveBeenCalledOnce();
    },
};
export const Localized = {
    args: { title: 'Kol kas nėra suplanuotų darbo pokalbių', message: 'Nauji darbo pokalbių kvietimai bus rodomi čia.' },
    globals: narrowViewport,
};
