import { expect, within } from 'storybook/test';
import { h, ref } from 'vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import { fieldStates, mobile } from './examples';

function renderField(args) {
    return {
        setup() {
            const value = ref('');
            return () => h('div', { class: 'w-full max-w-xl' }, [
                h(FormField, args, {
                    default: ({ controlProps }) => h(FormInput, {
                        ...controlProps,
                        modelValue: value.value,
                        'onUpdate:modelValue': (next) => { value.value = next; },
                    }),
                }),
            ]);
        },
    };
}

export default {
    title: 'Forms/FormField',
    component: FormField,
    render: renderField,
    args: { label: 'Professional title', description: 'This title appears next to your name in your profile.', required: true },
};

export const Default = {};

export const WithError = {
    args: { error: 'Enter the title used in your professional profile.' },
    async play({ canvasElement }) {
        const canvas = within(canvasElement);
        const input = canvas.getByRole('textbox', { name: /Professional title/ });
        await expect(input).toBeRequired();
        await expect(input).toHaveAttribute('aria-invalid', 'true');
        await expect(input).toHaveAccessibleDescription(/This title appears.*Enter the title/);
        await expect(canvas.getByRole('alert')).toHaveTextContent('Enter the title');
    },
};

export const States = {
    render: (args) => fieldStates()(
        { fieldLabel: args.label, description: args.description, required: args.required, modelValue: 'Platform engineer' },
        { component: FormInput },
    ),
};

export const LocalizedMobile = {
    globals: mobile,
    args: {
        label: 'Профессиональная должность, которую увидят работодатели при просмотре вашего профиля',
        description: 'Укажите должность, которая точно отражает ваш опыт и специализацию.',
        error: 'Укажите название основной профессиональной должности.',
    },
};
