import { expect } from 'storybook/test';
import { ref } from 'vue';
import { UiPagination } from '@/components/ui';
import { mobileViewport } from './storyExamples';

export default {
    title: 'UI/Pagination',
    component: UiPagination,
    args: { page: 1, lastPage: 12 },
    render: (args) => ({
        components: { UiPagination },
        setup() { return { args, page: ref(args.page) }; },
        template: '<UiPagination v-bind="args" v-model:page="page" />',
    }),
};

export const Default = {
    play: async ({ canvas, userEvent }) => {
        await expect(canvas.getByRole('button', { name: 'Previous' })).toBeDisabled();
        await userEvent.click(canvas.getByRole('button', { name: 'Next' }));
        await expect(canvas.getByRole('button', { name: 'Page 2' })).toHaveAttribute('aria-current', 'page');
        await expect(canvas.getByRole('button', { name: 'Previous' })).toBeEnabled();
    },
};
export const LastPage = { args: { page: 12 } };
export const Loading = { args: { loading: true, page: 4 } };
export const SinglePage = { args: { lastPage: 1 } };
export const LocalizedMobile = {
    args: { label: 'Puslapiai', previousLabel: 'Atgal', nextLabel: 'Pirmyn', lastPage: 4 },
    globals: mobileViewport,
};
