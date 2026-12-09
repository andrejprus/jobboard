import { expect, userEvent, within } from 'storybook/test';
import FormMultiSelect from '@/components/forms/FormMultiSelect.vue';
import { fieldStates, mobile, renderControl, workplaces } from './examples';

export default {
    title: 'Forms/FormMultiSelect',
    component: FormMultiSelect,
    render: renderControl,
    args: {
        fieldLabel: 'Acceptable work formats', options: workplaces, modelValue: ['remote'], size: 4,
        description: 'Choose every format that works for you. On desktop, use Ctrl or Command to add selections.',
    },
};

export const Default = {
    async play({ canvasElement }) {
        const input = within(canvasElement).getByRole('listbox', { name: 'Acceptable work formats' });
        await userEvent.selectOptions(input, ['remote', 'hybrid']);
        await expect(input).toHaveValue(['remote', 'hybrid']);
    },
};
export const Compact = { globals: mobile, args: { size: 3 } };
export const States = { render: fieldStates({ error: 'Choose at least one work format.' }), args: { required: true } };
