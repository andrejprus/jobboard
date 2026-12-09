import { expect, userEvent, within } from 'storybook/test';
import FormInput from '@/components/forms/FormInput.vue';
import { fieldStates, mobile, renderControl, withSlots } from './examples';

export default {
    title: 'Forms/FormInput',
    component: FormInput,
    render: renderControl,
    args: { fieldLabel: 'Professional title', placeholder: 'e.g. Backend developer', required: true, maxlength: 150 },
};

export const Default = {};

export const KeyboardEditing = {
    async play({ canvasElement }) {
        const input = within(canvasElement).getByRole('textbox', { name: /Professional title/ });
        await userEvent.click(input);
        await userEvent.type(input, 'Backend developer');
        await expect(input).toHaveValue('Backend developer');
        await expect(input).toHaveFocus();
    },
};

export const States = { render: fieldStates({ error: 'Enter a professional title.' }), args: { modelValue: 'Platform engineer' } };

export const WithAffixes = {
    render: withSlots({ prefix: () => 'https://', suffix: () => '.example.com' }),
    args: { fieldLabel: 'Company career site subdomain', modelValue: 'careers' },
};

export const LongLocalizedLabel = {
    globals: mobile,
    args: {
        fieldLabel: 'Nurodykite pagrindines profesines pareigas, kurias norėtumėte eiti kitame darbe',
        description: 'Šis pavadinimas bus rodomas jūsų profesiniame profilyje.',
    },
};
