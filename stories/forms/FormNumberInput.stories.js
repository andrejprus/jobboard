import FormNumberInput from '@/components/forms/FormNumberInput.vue';
import { fieldStates, renderControl, withSlots } from './examples';

export default {
    title: 'Forms/FormNumberInput',
    component: FormNumberInput,
    render: renderControl,
    args: { fieldLabel: 'Open positions', modelValue: 3, min: 1, max: 100, step: 1, required: true },
};

export const Default = {};
export const WithUnit = {
    render: withSlots({ suffix: () => 'years' }),
    args: { fieldLabel: 'Professional experience', modelValue: 2.5, min: 0, max: 60, step: 0.5 },
};
export const States = { render: fieldStates({ error: 'Enter a whole number from 1 to 100.' }) };
