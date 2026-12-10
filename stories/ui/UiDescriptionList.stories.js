import { UiDescriptionList } from '@/components/ui';
import { expect } from 'storybook/test';
import { narrowViewport } from './storyExamples';

const items = [
    { key: 'work-mode', label: 'Work mode', value: 'Hybrid' },
    { key: 'hours', label: 'Weekly hours', value: '40' },
];

export default {
    title: 'UI/Description List',
    component: UiDescriptionList,
    args: { items },
};

export const Default = {
    play: async ({ canvas }) => {
        await expect(canvas.getByText('Work mode', { selector: 'dt' })).toBeVisible();
        await expect(canvas.getByText('Hybrid', { selector: 'dd' })).toBeVisible();
    },
};

export const Narrow = {
    args: {
        items: [
            { key: 'locations', label: 'Mögliche Arbeitsorte', value: 'Berlin, Potsdam und ausgewählte weitere Standorte' },
        ],
    },
    globals: narrowViewport,
};
