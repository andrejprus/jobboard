import FormEmailInput from '@/components/forms/FormEmailInput.vue';
import { fieldStates, mobile, renderControl } from './examples';

export default {
    title: 'Forms/FormEmailInput',
    component: FormEmailInput,
    render: renderControl,
    args: { fieldLabel: 'Work email', placeholder: 'name@example.com', name: 'email', maxlength: 255, required: true },
};

export const Default = {};
export const States = { render: fieldStates({ error: 'Enter an email address in the format name@example.com.' }), args: { modelValue: 'recruitment@example.test' } };
export const WideAddressOnMobile = {
    globals: mobile,
    args: {
        fieldLabel: 'Корпоративный адрес электронной почты для связи по вопросам найма',
        modelValue: 'recruitment.technology.platform.europe@example.test',
        description: 'Укажите адрес, который проверяет команда подбора персонала.',
    },
};
