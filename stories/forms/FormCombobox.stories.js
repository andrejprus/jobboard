import { expect, userEvent, within } from 'storybook/test';
import FormCombobox from '@/components/forms/FormCombobox.vue';
import { fieldStates, mobile, positions, renderControl } from './examples';

export default {
    title: 'Forms/FormCombobox',
    component: FormCombobox,
    render: renderControl,
    args: {
        fieldLabel: 'Desired position', clearable: true, placeholder: 'Search positions', options: positions,
        description: 'Type to filter. Use the arrow keys to browse options and Enter to select.',
    },
};

export const Default = {};

export const KeyboardSelection = {
    async play({ canvasElement }) {
        const input = within(canvasElement).getByRole('combobox', { name: /Desired position/ });
        await userEvent.click(input);
        await userEvent.type(input, 'Backend');
        await userEvent.keyboard('{ArrowDown}{Enter}');
        await expect(input).toHaveValue('Backend developer');
        await expect(input).toHaveAttribute('aria-expanded', 'false');
    },
};

export const States = { render: fieldStates({ error: 'Choose a position from the results.' }), args: { modelValue: 'backend' } };
export const EmptyMobile = { globals: mobile, args: { options: [], emptyMessage: 'No positions match that search.' } };
