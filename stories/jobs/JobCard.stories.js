import { setup } from '@storybook/vue3-vite';
import { expect } from 'storybook/test';
import { h, ref } from 'vue';
import { createMemoryHistory, createRouter } from 'vue-router';
import JobCard from '@/modules/jobs/components/JobCard.vue';
import { narrowViewport } from '../ui/storyExamples';

const Destination = { render: () => null };
setup((app) => app.use(createRouter({
    history: createMemoryHistory(),
    routes: [
        { path: '/', component: Destination },
        { path: '/jobs/:slug', name: 'job-details', component: Destination },
    ],
})));

const job = {
    id: 1,
    title: 'Platform engineer',
    slug: 'platform-engineer',
    company: { name: 'Example Studio', verified: true, logo: null },
    location: 'Vilnius',
    type: 'Full-time',
    posted_at: new Date(Date.now() - 3 * 60 * 60 * 1000).toISOString(),
    card: {
        work_format: 'hybrid',
        experience: { code: 'senior', label: 'Senior' },
        salary: { min: '2500.01', max: '3200.00', currency: 'EUR', period: 'monthly', basis: 'gross' },
        summary: 'Improve the tools used to publish accessible content.',
        is_new: true,
        primary_skills: [{ id: 1, name: 'Laravel' }, { id: 2, name: 'TypeScript' }],
    },
};

export default {
    title: 'Вакансии/Карточка',
    id: 'jobs-job-card',
    component: JobCard,
    args: { job, showApply: true, favorite: false },
    render: (args) => ({
        setup() {
            const favorite = ref(args.favorite);
            return () => h('div', { class: 'w-full max-w-2xl' }, [
                h(JobCard, { ...args, favorite: favorite.value, onFavorite: () => { favorite.value = !favorite.value; } }),
            ]);
        },
    }),
};

export const Default = {
    name: 'Открытая вакансия',
    play: async ({ canvas, userEvent }) => {
        const favorite = canvas.getByRole('button', { name: /save to favorites/i });
        favorite.focus();
        await userEvent.keyboard('{Enter}');
        await expect(favorite).toHaveAttribute('aria-pressed', 'true');
        await expect(canvas.getByRole('link', { name: 'Apply' })).toHaveAttribute('href', '/jobs/platform-engineer#apply');
    },
};

export const Applied = {
    name: 'Отправленный отклик',
    args: { favorite: true, application: { id: 2, status: 'interview' } },
    play: async ({ canvas }) => {
        await expect(canvas.getByText('Application: Interview')).toBeVisible();
        await expect(canvas.getByRole('link', { name: 'View application' })).toBeVisible();
    },
};

export const Compact = {
    name: 'Длинное название на телефоне',
    globals: narrowViewport,
    args: { job: { ...job, title: 'Инженер платформы для многоязычных распределённых приложений' }, favoriteDisabled: true },
};

export const Legacy = {
    name: 'Вакансия без указанной оплаты',
    args: { job: { ...job, company: { name: 'Example Studio', verified: false }, card: undefined } },
};
