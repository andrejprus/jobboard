import { expect, userEvent, within } from 'storybook/test';
import FormSelect from '@/components/forms/FormSelect.vue';
import { fieldStates, mobile, renderControl, workplaces } from './examples';

export default {
    title: 'Forms/FormSelect',
    component: FormSelect,
    render: renderControl,
    args: { fieldLabel: 'Work format', placeholder: 'Select a work format', options: workplaces, modelValue: null, required: true },
};

export const Default = {};

export const SelectOption = {
    async play({ canvasElement }) {
        const input = within(canvasElement).getByRole('combobox', { name: /Work format/ });
        await userEvent.selectOptions(input, 'hybrid');
        await expect(input).toHaveValue('hybrid');
    },
};

export const States = { render: fieldStates({ error: 'Choose a work format.' }), args: { modelValue: 'hybrid' } };
export const Empty = { args: { options: [], description: 'There are no work formats available for this vacancy.' } };
export const LocalizedMobile = {
    globals: mobile,
    args: {
        fieldLabel: 'Darbo organizavimo forma, kuri tinkamiausia jūsų komandos nariams',
        placeholder: 'Pasirinkite darbo formą',
        options: [{ value: 'remote', label: 'Nuotolinis darbas' }, { value: 'hybrid', label: 'Mišrus darbo būdas' }],
    },
};
