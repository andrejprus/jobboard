import { expect, userEvent, within } from 'storybook/test';
import { h } from 'vue';
import FormLabel from '@/components/forms/FormLabel.vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import { mobile } from './examples';

function renderLabel(args) {
    return {
        setup: () => () => h('div', { class: 'w-full max-w-xl' }, [
            h(FormField, { required: args.required, disabled: args.disabled }, {
                default: ({ id }) => [
                    h(FormLabel, { for: id }, { default: () => args.text }),
                    h(FormInput, { placeholder: args.placeholder }),
                ],
            }),
        ]),
    };
}

export default {
    title: 'Forms/FormLabel',
    component: FormLabel,
    render: renderLabel,
    args: { text: 'Company name', placeholder: 'Enter the registered name' },
};

export const Default = {
    async play({ canvasElement }) {
        const canvas = within(canvasElement);
        await userEvent.click(canvas.getByText('Company name'));
        await expect(canvas.getByRole('textbox', { name: 'Company name' })).toHaveFocus();
    },
};

export const Required = { args: { required: true } };
export const Disabled = { args: { disabled: true } };
export const LocalizedMobile = {
    globals: mobile,
    args: { required: true, text: 'Pilnas juridinis įmonės arba organizacijos pavadinimas pagal registracijos dokumentus', placeholder: 'Įveskite pavadinimą' },
};
