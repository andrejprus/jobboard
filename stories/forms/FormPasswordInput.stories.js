import { expect, userEvent, within } from 'storybook/test';
import FormPasswordInput from '@/components/forms/FormPasswordInput.vue';
import { fieldStates, mobile, renderControl } from './examples';

export default {
    title: 'Forms/FormPasswordInput',
    component: FormPasswordInput,
    render: renderControl,
    args: { fieldLabel: 'New password', autocomplete: 'new-password', description: 'Use at least eight characters.', minlength: 8, required: true },
};

export const Default = {};
export const VisibilityToggle = {
    args: { modelValue: 'fixture-passphrase' },
    async play({ canvasElement }) {
        const canvas = within(canvasElement);
        const input = canvas.getByLabelText(/New password/);
        await expect(input).toHaveAttribute('type', 'password');
        await userEvent.click(canvas.getByRole('button', { name: 'Show password' }));
        await expect(input).toHaveAttribute('type', 'text');
        await userEvent.click(canvas.getByRole('button', { name: 'Hide password' }));
        await expect(input).toHaveAttribute('type', 'password');
    },
};
export const States = { render: fieldStates({ error: 'Use eight characters or more.' }) };
export const LocalizedMobile = {
    globals: mobile,
    args: { fieldLabel: 'Новый пароль для доступа к личному кабинету', showLabel: 'Показать пароль', hideLabel: 'Скрыть пароль' },
};
