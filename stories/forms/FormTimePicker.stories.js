import FormTimePicker from '@/components/forms/FormTimePicker.vue';
import { fieldStates, mobile, renderControl } from './examples';

export default {
    title: 'Forms/FormTimePicker',
    component: FormTimePicker,
    render: renderControl,
    args: { fieldLabel: 'Interview start', modelValue: '09:30', min: '09:00', max: '17:00', step: 900, description: 'Time in Europe/Vilnius. Choose a 15-minute interval.' },
};

export const Default = {};
export const States = { render: fieldStates({ error: 'Choose an interview time between 09:00 and 17:00.' }) };
export const EmptyMobile = { globals: mobile, args: { modelValue: '', required: true } };
