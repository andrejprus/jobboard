import FormPhoneInput from '@/components/forms/FormPhoneInput.vue';
import { fieldStates, mobile, renderControl } from './examples';

export default {
    title: 'Forms/FormPhoneInput',
    component: FormPhoneInput,
    render: renderControl,
    args: { fieldLabel: 'Recruiter phone', placeholder: '+370 600 00000', description: 'Start with the international calling code.', name: 'phone', maxlength: 30 },
};

export const Default = {};
export const States = { render: fieldStates({ error: 'Include the country calling code beginning with +.' }), args: { modelValue: '+37060000000' } };
export const InternationalMobile = {
    globals: mobile,
    args: {
        fieldLabel: 'Kontaktinio asmens telefono numeris su tarptautiniu šalies kodu',
        modelValue: '+37060000000',
        description: 'Įveskite šalies kodą ir telefono numerį.',
    },
};
