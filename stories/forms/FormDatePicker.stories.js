import FormDatePicker from '@/components/forms/FormDatePicker.vue';
import { fieldStates, mobile, renderControl } from './examples';

export default {
    title: 'Forms/FormDatePicker',
    component: FormDatePicker,
    render: renderControl,
    args: { fieldLabel: 'Available from', modelValue: '2027-01-18', min: '2027-01-01', max: '2027-12-31', required: true },
};

export const Default = {};
export const States = { render: fieldStates({ error: 'Choose a date in 2027.' }) };
export const EmptyMobile = { globals: mobile, args: { modelValue: '', description: 'Leave blank if your starting date is flexible.', required: false } };
