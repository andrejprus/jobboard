import { expect, userEvent, within } from 'storybook/test';
import { h, reactive, useId } from 'vue';
import FormErrorSummary from '@/components/forms/FormErrorSummary.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import { mobile } from './examples';

function renderSummary(args) {
    return {
        setup() {
            const fieldIds = { title: useId(), email: useId() };
            const fields = reactive({ title: '', email: '' });
            return () => h('div', { class: 'grid w-full max-w-xl gap-4' }, [
                h(FormErrorSummary, { errors: args.errors, title: args.title, fieldIds, focusOnError: args.focusOnError }),
                ...['title', 'email'].map((name) => {
                    const error = Array.isArray(args.errors) ? args.errors.filter((entry) => entry.field === name).map((entry) => entry.message) : args.errors?.[name];
                    return h(FormField, { id: fieldIds[name], name, label: args.labels[name], error }, {
                        default: () => h(FormInput, {
                            type: name === 'email' ? 'email' : 'text',
                            modelValue: fields[name],
                            'onUpdate:modelValue': (value) => { fields[name] = value; },
                        }),
                    });
                }),
            ]);
        },
    };
}

export default {
    title: 'Forms/FormErrorSummary',
    component: FormErrorSummary,
    render: renderSummary,
    args: {
        title: 'Review the vacancy form',
        labels: { title: 'Vacancy title', email: 'Recruiter email' },
        errors: { title: ['Enter a vacancy title.'], email: ['Enter the recruiter’s work email address.'] },
    },
};

export const Default = {};

export const FocusAndJump = {
    args: { focusOnError: true },
    async play({ canvasElement }) {
        const canvas = within(canvasElement);
        await expect(canvas.getByRole('textbox', { name: 'Vacancy title' })).toHaveFocus();
        const fieldError = canvas.getByRole('button', { name: 'Enter the recruiter’s work email address.' });
        fieldError.focus();
        await userEvent.keyboard('{Enter}');
        await expect(canvas.getByRole('textbox', { name: 'Recruiter email' })).toHaveFocus();
    },
};

export const Empty = { args: { errors: [] } };
export const LocalizedMobile = {
    globals: mobile,
    args: {
        title: 'Проверьте данные вакансии перед отправкой на модерацию',
        labels: { title: 'Название вакансии', email: 'Рабочий email специалиста по подбору персонала' },
        errors: [
            { field: 'title', message: 'Укажите полное название вакансии, чтобы соискатели могли найти подходящую должность.' },
            { field: 'email', message: 'Укажите действующий корпоративный адрес электронной почты.' },
        ],
    },
};
