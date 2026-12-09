import { expect, userEvent, within } from 'storybook/test';
import FormTagInput from '@/components/forms/FormTagInput.vue';
import { fieldStates, mobile, renderControl } from './examples';

export default {
    title: 'Forms/FormTagInput',
    component: FormTagInput,
    render: renderControl,
    args: { fieldLabel: 'Portfolio topics', placeholder: 'Add a topic', modelValue: ['Accessibility'], maxTags: 5, maxLength: 80 },
};

export const Default = {};
export const KeyboardAndDuplicate = {
    async play({ canvasElement }) {
        const canvas = within(canvasElement);
        const input = canvas.getByRole('textbox', { name: 'Portfolio topics' });
        await userEvent.type(input, 'Usability{Enter}');
        await expect(canvas.getByRole('button', { name: 'Remove Usability' })).toBeVisible();
        await userEvent.type(input, 'accessibility{Enter}');
        await expect(canvas.getByRole('alert')).toHaveTextContent('This tag is already added.');
    },
};
export const States = { render: fieldStates({ error: 'Add at least one relevant topic.' }), args: { required: true } };
export const LocalizedMobile = {
    globals: mobile,
    args: {
        fieldLabel: 'Технологии и профессиональные направления, отражённые в портфолио',
        addLabel: 'Добавить направление',
        modelValue: ['Оптимизация производительности интерфейсов', 'Prieinamos naudotojo sąsajos'],
    },
};
