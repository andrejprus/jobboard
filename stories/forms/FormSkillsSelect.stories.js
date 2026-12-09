import { expect, userEvent, within } from 'storybook/test';
import FormSkillsSelect from '@/components/forms/FormSkillsSelect.vue';
import { fieldStates, localizedSkills, mobile, renderControl } from './examples';

export default {
    title: 'Forms/FormSkillsSelect',
    component: FormSkillsSelect,
    render: renderControl,
    args: {
        fieldLabel: 'Professional skills', options: localizedSkills, modelValue: [localizedSkills[0]], maxSkills: 4,
        description: 'Add technologies and professional skills from the catalog.',
    },
};

export const Default = {};
export const SelectAndRemove = {
    async play({ canvasElement }) {
        const canvas = within(canvasElement);
        const input = canvas.getByRole('combobox', { name: 'Professional skills' });
        await userEvent.type(input, 'JavaScript');
        await userEvent.keyboard('{ArrowDown}{Enter}');
        await expect(canvas.getByRole('button', { name: 'Remove JavaScript' })).toBeVisible();
        await userEvent.click(canvas.getByRole('button', { name: 'Remove Laravel' }));
        await expect(canvas.queryByRole('button', { name: 'Remove Laravel' })).not.toBeInTheDocument();
    },
};
export const States = { render: fieldStates({ error: 'Select at least one skill.' }), args: { required: true } };
export const LimitReachedMobile = {
    globals: mobile,
    args: {
        fieldLabel: 'Профессиональные навыки, которые подтверждает портфолио',
        maxSkills: 2,
        modelValue: [localizedSkills[1], localizedSkills[2]],
    },
};
