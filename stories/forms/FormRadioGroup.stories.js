import FormRadioGroup from '@/components/forms/FormRadioGroup.vue';
import { fieldStates, mobile, renderControl, workplaces } from './examples';

export default {
    title: 'Forms/FormRadioGroup',
    component: FormRadioGroup,
    render: renderControl,
    args: { fieldLabel: 'Preferred work format', name: 'work-mode', options: workplaces, modelValue: 'hybrid', required: true },
};

export const Default = {};
export const States = { render: fieldStates({ error: 'Choose one preferred work format.' }) };
export const LocalizedMobile = {
    globals: mobile,
    args: {
        fieldLabel: 'Какой формат работы соответствует вашим профессиональным предпочтениям?',
        modelValue: 'hybrid',
        options: [
            { value: 'remote', label: 'Работа полностью удалённо из страны проживания' },
            { value: 'hybrid', label: 'Гибридная работа с согласованным графиком посещения офиса' },
            { value: 'onsite', label: 'Работа в офисе' },
        ],
    },
};
