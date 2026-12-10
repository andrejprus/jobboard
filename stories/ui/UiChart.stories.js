import { expect } from 'storybook/test';
import { UiChart } from '@/components/ui';
import { mobileViewport, slotStory } from './storyExamples';

const data = [
    { label: 'Mon', value: 12 }, { label: 'Tue', value: 8 }, { label: 'Wed', value: 18 },
    { label: 'Thu', value: 15 }, { label: 'Fri', value: 5 },
];

export default {
    title: 'UI/Chart',
    component: UiChart,
    args: { title: 'Applications received', description: 'Direct applications received this week.', data, valueLabel: 'Applications', labelLabel: 'Weekday' },
};

export const Default = {};
export const AccessibleData = {
    args: { showTable: true },
    play: async ({ canvas }) => {
        await expect(canvas.getByRole('img', { name: 'Applications received' })).toBeVisible();
        await expect(canvas.getByRole('table', { name: 'Applications received: data table' })).toBeVisible();
        await expect(canvas.getByRole('cell', { name: '18' })).toBeVisible();
    },
};
export const Empty = { args: { data: [], emptyText: 'No applications were recorded in this period.' } };
export const Loading = { args: { loading: true } };
export const CustomEmpty = {
    args: { data: [] },
    render: slotStory({ UiChart }, `
        <UiChart v-bind="args">
            <template #empty><p>Choose a reporting period to see applications.</p></template>
        </UiChart>
    `),
};
export const ZeroValuesOnMobile = {
    args: { data: data.map((item) => ({ ...item, value: 0 })), title: 'Bewerbungen in diesem Berichtszeitraum' },
    globals: mobileViewport,
};
