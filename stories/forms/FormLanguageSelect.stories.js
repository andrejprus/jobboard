import FormLanguageSelect from '@/components/forms/FormLanguageSelect.vue';
import { fieldStates, mobile, renderControl } from './examples';

const languages = [
    { code: 'en', name: 'English' },
    { code: 'lt', name: 'Lietuvių kalba' },
    { code: 'ru', name: 'Русский язык' },
    { code: 'el', name: 'Ελληνικά' },
    { code: 'vi', name: 'Tiếng Việt' },
];

export default {
    title: 'Forms/FormLanguageSelect',
    component: FormLanguageSelect,
    render: renderControl,
    args: { fieldLabel: 'Résumé language', options: languages, modelValue: 'en' },
};

export const Default = {};
export const States = { render: fieldStates({ error: 'Select a language for the résumé.' }), args: { required: true } };
export const EmptyCatalog = { args: { options: [], modelValue: null, description: 'There are no active languages available for this form.' } };
export const LocalizedMobile = {
    globals: mobile,
    args: {
        fieldLabel: 'Kalba, kuria pageidaujate gauti darbo pasiūlymus ir informacinius pranešimus',
        modelValue: 'lt',
        placeholder: 'Pasirinkite kalbą',
    },
};
