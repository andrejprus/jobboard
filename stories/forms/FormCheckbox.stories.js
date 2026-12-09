import { expect, userEvent, within } from 'storybook/test';
import FormCheckbox from '@/components/forms/FormCheckbox.vue';
import { fieldStates, mobile, renderControl } from './examples';

export default {
    title: 'Forms/FormCheckbox',
    component: FormCheckbox,
    render: renderControl,
    args: { fieldLabel: 'Email preferences', label: 'Send a weekly summary of saved vacancies', modelValue: false },
};

export const Default = {};

export const KeyboardToggle = {
    async play({ canvasElement }) {
        const input = within(canvasElement).getByRole('checkbox');
        input.focus();
        await userEvent.keyboard(' ');
        await expect(input).toBeChecked();
    },
};

export const Indeterminate = { args: { fieldLabel: 'Selected notifications', label: 'Select all notification channels', indeterminate: true } };
export const States = { render: fieldStates({ error: 'Confirm that you want to receive these emails.' }) };
export const LocalizedMobile = {
    globals: mobile,
    args: {
        fieldLabel: 'Настройки уведомлений',
        label: 'Присылать еженедельную подборку вакансий по всем моим сохранённым поискам',
    },
};
