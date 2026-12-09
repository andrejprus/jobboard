import FormSalaryRange from '@/components/forms/FormSalaryRange.vue';
import { fieldStates, mobile, renderControl } from './examples';

export default {
    title: 'Forms/FormSalaryRange',
    component: FormSalaryRange,
    render: renderControl,
    args: {
        fieldLabel: 'Expected monthly salary', currency: 'EUR', lowerLabel: 'Minimum gross pay', upperLabel: 'Target gross pay',
        description: 'Enter a range before taxes, in euros per month.', modelValue: { min: 3500, max: 4500 }, max: 50000,
    },
};

export const Default = {};
export const States = { render: fieldStates({ error: 'Target pay must be at least the minimum pay.' }) };
export const LocalizedMobile = {
    globals: mobile,
    args: {
        fieldLabel: 'Pageidaujamas mėnesinis darbo užmokestis neatskaičius mokesčių',
        lowerLabel: 'Mažiausias priimtinas darbo užmokestis',
        upperLabel: 'Pageidaujamas darbo užmokestis',
        description: 'Nurodykite sumą eurais per mėnesį.',
    },
};
