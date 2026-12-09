import { expect, within } from 'storybook/test';
import FormDateRangePicker from '@/components/forms/FormDateRangePicker.vue';
import { fieldStates, mobile, renderControl } from './examples';

export default {
    title: 'Forms/FormDateRangePicker',
    component: FormDateRangePicker,
    render: renderControl,
    args: {
        fieldLabel: 'Employment dates', startLabel: 'Employment started', endLabel: 'Employment ended',
        modelValue: { start: '2022-09-01', end: '2026-03-31' }, min: '1980-01-01', max: '2027-01-01',
    },
};

export const Default = {
    async play({ canvasElement }) {
        const canvas = within(canvasElement);
        await expect(canvas.getByLabelText('Employment ended')).toHaveAttribute('min', '2022-09-01');
        await expect(canvas.getByLabelText('Employment started')).toHaveAttribute('max', '2026-03-31');
    },
};

export const States = { render: fieldStates({ error: 'The end date must be on or after the start date.' }) };
export const LocalizedMobile = {
    globals: mobile,
    args: {
        fieldLabel: 'Период работы в организации с указанием дат приёма и увольнения',
        startLabel: 'Дата начала работы в организации',
        endLabel: 'Дата окончания работы в организации',
    },
};
