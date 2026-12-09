import { expect, userEvent, within } from 'storybook/test';
import { h, ref } from 'vue';
import FormStepper from '@/components/forms/FormStepper.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import { mobile, smallMobile } from './examples';

const steps = [
    { value: 'details', label: 'Vacancy details' },
    { value: 'budget', label: 'Salary and benefits', disabled: true },
    { value: 'review', label: 'Review vacancy' },
];

function renderStepper(args) {
    return {
        setup() {
            const step = ref(args.modelValue);
            const title = ref('');
            const submitted = ref(false);

            function validate() {
                if (!title.value.trim()) throw new Error(args.error);
                return true;
            }

            return () => h('div', { class: 'w-full max-w-xl' }, [
                h(FormStepper, {
                    ...args,
                    modelValue: step.value,
                    'onUpdate:modelValue': (value) => { step.value = value; },
                    beforeChange: (_, previous) => previous !== 'details' || validate(),
                    beforeFinish: validate,
                    onFinish: () => { submitted.value = true; },
                }, {
                    default: ({ step }) => step.value === 'details'
                        ? h(FormField, { label: args.titleLabel, required: true, loading: args.loading, disabled: args.disabled }, {
                            default: () => h(FormInput, { modelValue: title.value, 'onUpdate:modelValue': (value) => { title.value = value; } }),
                        })
                        : h('p', { class: 'wrap-anywhere' }, title.value || args.reviewPlaceholder),
                }),
                submitted.value ? h('p', { role: 'status' }, args.finishedMessage) : null,
            ]);
        },
    };
}

export default {
    title: 'Forms/FormStepper',
    component: FormStepper,
    render: renderStepper,
    args: {
        modelValue: 'details', steps, label: 'Vacancy editor progress', titleLabel: 'Vacancy title',
        error: 'Enter a vacancy title before continuing.', finishLabel: 'Finish',
        finishedMessage: 'Vacancy form complete.', reviewPlaceholder: 'No vacancy title was entered.',
    },
};

export const Default = {};
export const KeyboardAndValidation = {
    async play({ canvasElement }) {
        const canvas = within(canvasElement);
        await userEvent.click(canvas.getByRole('button', { name: 'Next' }));
        await expect(canvas.getByRole('alert')).toHaveTextContent('Enter a vacancy title before continuing.');
        await userEvent.type(canvas.getByRole('textbox', { name: /Vacancy title/ }), 'Accessibility engineer');
        canvas.getByRole('button', { name: 'Vacancy details' }).focus();
        await userEvent.keyboard('{ArrowRight}');
        const review = canvas.getByRole('button', { name: 'Review vacancy' });
        await expect(review).toHaveFocus();
        await userEvent.keyboard('{Enter}');
        await expect(review).toHaveAttribute('aria-current', 'step');
        await userEvent.click(canvas.getByRole('button', { name: 'Finish' }));
        await expect(canvas.getByRole('status')).toHaveTextContent('Vacancy form complete.');
    },
};
export const Loading = { globals: smallMobile, args: { loading: true } };
export const Disabled = { args: { disabled: true } };
export const LocalizedMobile = {
    globals: mobile,
    args: {
        label: 'Этапы создания и публикации вакансии',
        titleLabel: 'Полное название профессиональной должности',
        steps: [
            { value: 'details', label: 'Основная информация о предлагаемой работе' },
            { value: 'budget', label: 'Заработная плата и дополнительные льготы', disabled: true },
            { value: 'review', label: 'Предварительный просмотр перед публикацией' },
        ],
        nextLabel: 'Продолжить', previousLabel: 'Назад', finishLabel: 'Завершить',
        error: 'Укажите название вакансии, чтобы перейти дальше.',
        finishedMessage: 'Форма вакансии заполнена.', reviewPlaceholder: 'Название вакансии отсутствует.',
    },
};
