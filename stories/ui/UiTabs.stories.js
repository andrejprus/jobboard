import { expect } from 'storybook/test';
import { UiTabs } from '@/components/ui';
import { mobileViewport } from './storyExamples';

const items = [
    { id: 'overview', label: 'Overview', content: 'Three applications are awaiting a first review.' },
    { id: 'applications', label: 'Applications', content: 'Review recent applications and schedule interviews.' },
    { id: 'report', label: 'Report', content: 'Reports are available for completed vacancies.', disabled: true },
];

export default {
    title: 'UI/Tabs',
    component: UiTabs,
    args: { items, label: 'Vacancy sections' },
};

export const Default = {};
export const Keyboard = {
    args: { activation: 'manual' },
    play: async ({ canvas, userEvent }) => {
        const overview = canvas.getByRole('tab', { name: 'Overview' });
        const applications = canvas.getByRole('tab', { name: 'Applications' });
        overview.focus();
        await userEvent.keyboard('{ArrowRight}');
        await expect(applications).toHaveFocus();
        await expect(overview).toHaveAttribute('aria-selected', 'true');
        await userEvent.keyboard('{Enter}');
        await expect(applications).toHaveAttribute('aria-selected', 'true');
        await expect(canvas.getByRole('tabpanel', { name: 'Applications' })).toHaveTextContent(items[1].content);
    },
};
export const Vertical = {
    args: { orientation: 'vertical', items: items.map((item, index) => ({ ...item, label: ['Übersicht', 'Eingegangene Bewerbungen', 'Auswertungen und Berichte'][index] })) },
    globals: mobileViewport,
};
export const Disabled = { args: { disabled: true } };
