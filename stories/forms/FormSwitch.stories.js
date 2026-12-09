import { expect, userEvent, within } from 'storybook/test';
import FormSwitch from '@/components/forms/FormSwitch.vue';
import { fieldStates, mobile, renderControl, withSlots } from './examples';

export default {
    title: 'Forms/FormSwitch',
    component: FormSwitch,
    render: renderControl,
    args: { fieldLabel: 'Job recommendations', label: 'Show personalized recommendations', modelValue: true },
};

export const Default = {};

export const TogglePreference = {
    async play({ canvasElement }) {
        const control = within(canvasElement).getByRole('switch');
        await userEvent.click(control);
        await expect(control).not.toBeChecked();
    },
};

export const States = { render: fieldStates({ error: 'The current preference could not be saved.' }) };
export const SlotLabel = {
    globals: mobile,
    render: withSlots({ default: () => 'Gauti asmeninius darbo pasiūlymus pagal profesinę patirtį ir paieškos nuostatas' }),
    args: { fieldLabel: 'Darbo rekomendacijos', label: undefined },
};
