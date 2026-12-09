import { expect, within } from 'storybook/test';
import { h, useId } from 'vue';
import FormError from '@/components/forms/FormError.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import { mobile } from './examples';

function renderError(args) {
    return {
        setup() {
            const errorId = useId();
            return () => {
                const hasError = Boolean(args.messages?.length);
                return h('div', { class: 'w-full max-w-xl' }, [
                    h(FormField, { label: args.label, invalid: hasError }, {
                        default: () => [
                            h(FormInput, {
                                modelValue: args.value,
                                'aria-describedby': hasError ? errorId : undefined,
                                'aria-errormessage': hasError ? errorId : undefined,
                            }),
                            h(FormError, { id: errorId, messages: args.messages }),
                        ],
                    }),
                ]);
            };
        },
    };
}

export default {
    title: 'Forms/FormError',
    component: FormError,
    render: renderError,
    args: { label: 'Job title', value: '', messages: 'Enter a job title.' },
};

export const Single = {
    async play({ canvasElement }) {
        const canvas = within(canvasElement);
        await expect(canvas.getByRole('alert')).toHaveTextContent('Enter a job title.');
        await expect(canvas.getByRole('textbox', { name: 'Job title' })).toHaveAccessibleDescription('Enter a job title.');
    },
};

export const MultipleLocalized = {
    globals: mobile,
    args: {
        label: 'Название вакансии',
        value: 'R&D',
        messages: [
            'Укажите полное название должности без внутренних сокращений организации.',
            'Используйте название, по которому соискатели смогут найти вакансию.',
        ],
    },
};

export const Empty = { args: { value: 'Research engineer', messages: [] } };
