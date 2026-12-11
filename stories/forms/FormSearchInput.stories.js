import { expect, userEvent, within } from 'storybook/test';
import FormSearchInput from '@/components/forms/FormSearchInput.vue';
import { fieldStates, mobile, renderControl } from './examples';

export default {
    title: 'Forms/FormSearchInput',
    component: FormSearchInput,
    render: renderControl,
    args: { fieldLabel: 'Search vacancies', placeholder: 'Job title or keyword' },
};

export const Default = {};

export const ClearWithKeyboard = {
    globals: mobile,
    args: { modelValue: 'Platform engineer' },
    async play({ canvasElement }) {
        const canvas = within(canvasElement);
        const clear = await canvas.findByRole('button', { name: 'Clear field' });
        clear.focus();
        await userEvent.keyboard('{Enter}');
        await expect(canvas.getByRole('searchbox')).toHaveValue('');
        await expect(canvas.getByRole('searchbox')).toHaveFocus();
    },
};

export const Loading = { args: { pending: true, modelValue: 'Platform engineer' } };
export const States = { render: fieldStates({ error: 'Use fewer characters.' }), args: { modelValue: 'Platform engineer' } };
