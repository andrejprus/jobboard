import FormCurrencyInput from '@/components/forms/FormCurrencyInput.vue';
import { fieldStates, mobile, renderControl, withSlots } from './examples';

export default {
    title: 'Forms/FormCurrencyInput',
    component: FormCurrencyInput,
    render: renderControl,
    args: { fieldLabel: 'Monthly salary', currency: 'EUR', min: 0, modelValue: 4250, description: 'Gross amount before taxes.' },
};

export const Default = {};
export const CurrencySlot = {
    globals: mobile,
    render: withSlots({ currency: () => 'GBP per hour' }),
    args: { fieldLabel: 'Hourly rate', currency: 'GBP', modelValue: 28.5 },
};
export const States = { render: fieldStates({ error: 'Enter an amount of zero or greater.' }) };
