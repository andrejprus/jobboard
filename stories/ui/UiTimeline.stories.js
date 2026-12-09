import { expect } from 'storybook/test';
import { UiTimeline } from '@/components/ui';
import { narrowViewport } from './storyExamples';

const items = [
    { id: 'received', title: 'Application received', date: '2026-04-14', dateLabel: '14 April 2026', description: 'Submitted by the candidate.' },
    { id: 'review', title: 'Hiring team reviewed the application', date: '2026-04-16', dateLabel: '16 April 2026', variant: 'warning' },
    { id: 'interview', title: 'Interview scheduled', date: '2026-04-22', dateLabel: '22 April 2026', variant: 'success' },
];

export default {
    title: 'UI/Timeline',
    component: UiTimeline,
    args: { label: 'Application history', items },
};

export const Default = {
    play: async ({ canvas }) => {
        await expect(canvas.getByRole('list', { name: 'Application history' })).toBeVisible();
        await expect(canvas.getByText('22 April 2026')).toHaveAttribute('datetime', '2026-04-22');
    },
};
export const LocalizedCompact = {
    args: {
        size: 'sm',
        label: 'Bewerbungsverlauf',
        items: [
            { title: 'Bewerbungsunterlagen wurden erfolgreich eingereicht', date: '2026-04-14', dateLabel: '14. April 2026' },
            { title: 'Vorstellungsgespräch mit dem bereichsübergreifenden Entwicklungsteam', date: '2026-04-22', dateLabel: '22. April 2026', variant: 'success' },
        ],
    },
    globals: narrowViewport,
};
