import { expect } from 'storybook/test';
import { UiBreadcrumbs } from '@/components/ui';
import { longJobTitle, narrowViewport } from './storyExamples';

const items = [
    { label: 'Employer workspace', href: '#workspace' },
    { label: 'Vacancies', href: '#vacancies' },
    { label: 'Backend developer' },
];

export default {
    title: 'UI/Breadcrumbs',
    component: UiBreadcrumbs,
    args: { items, label: 'Your location' },
};

export const Default = {
    play: async ({ canvas }) => {
        await expect(canvas.getByRole('navigation', { name: 'Your location' })).toBeVisible();
        await expect(canvas.getByText('Backend developer')).toHaveAttribute('aria-current', 'page');
    },
};
export const LongCurrentPage = {
    args: { items: [...items.slice(0, -1), { label: longJobTitle }], label: 'Aktueller Navigationspfad' },
    globals: narrowViewport,
};
