import FormTextarea from '@/components/forms/FormTextarea.vue';
import { fieldStates, mobile, renderControl } from './examples';

export default {
    title: 'Forms/FormTextarea',
    component: FormTextarea,
    render: renderControl,
    args: { fieldLabel: 'Professional summary', rows: 4, maxlength: 5000, description: 'Describe your professional experience and goals.' },
};

export const Default = {};
export const Short = { args: { fieldLabel: 'Message to the recruiter', rows: 2, maxlength: 1000 } };
export const States = { render: fieldStates({ error: 'Keep your summary under 5,000 characters.' }), args: { modelValue: 'I build accessible web applications and support their operation.' } };
export const LocalizedMobile = {
    globals: mobile,
    args: {
        fieldLabel: 'Расскажите о профессиональном опыте, достижениях и задачах, которыми хотите заниматься',
        modelValue: 'Разрабатываю интерфейсы и помогаю командам обеспечивать доступность продуктов.',
    },
};
