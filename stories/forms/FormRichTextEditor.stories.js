import { expect, userEvent, within } from 'storybook/test';
import FormRichTextEditor from '@/components/forms/FormRichTextEditor.vue';
import { fieldStates, mobile, renderControl, smallMobile } from './examples';

export default {
    title: 'Forms/FormRichTextEditor',
    component: FormRichTextEditor,
    render: renderControl,
    args: {
        fieldLabel: 'Vacancy description', name: 'description', required: true,
        description: 'Describe the work and required skills. Format headings, lists and links using the toolbar.',
        placeholder: 'Describe the role', format: 'html',
    },
};

export const Default = {
    args: {
        modelValue: '<h2>Responsibilities</h2><ul><li>Improve accessible job search.</li><li>Support the Vue component library.</li></ul>',
    },
};

export const FormattingKeyboard = {
    async play({ canvasElement }) {
        const canvas = within(canvasElement);
        const editor = await canvas.findByRole('textbox', { name: /Vacancy description/ });
        await userEvent.click(canvas.getByText('Vacancy description', { exact: false, selector: 'label' }));
        await expect(editor).toHaveFocus();
        const bold = canvas.getByRole('button', { name: 'Bold' });
        bold.focus();
        await userEvent.keyboard('{Enter}');
        await expect(bold).toHaveAttribute('aria-pressed', 'true');
        await userEvent.type(editor, 'Accessible interfaces');
        await expect(editor.querySelector('strong')).toHaveTextContent('Accessible interfaces');
    },
};

export const LinkValidation = {
    args: { modelValue: '<p>Visit the company website to learn more.</p>' },
    async play({ canvasElement }) {
        const canvas = within(canvasElement);
        await canvas.findByRole('textbox', { name: /Vacancy description/ });
        await userEvent.click(canvas.getByRole('button', { name: 'Add link' }));
        const link = canvas.getByRole('textbox', { name: 'Link address' });
        await expect(link).toHaveFocus();
        await userEvent.type(link, 'example');
        await userEvent.keyboard('{Enter}');
        await expect(canvas.getByRole('alert')).toHaveTextContent('Enter a valid HTTP or HTTPS address.');
    },
};

export const JsonDocument = {
    globals: mobile,
    args: {
        format: 'json',
        modelValue: {
            type: 'doc',
            content: [
                { type: 'heading', attrs: { level: 2 }, content: [{ type: 'text', text: 'Apie darbą' }] },
                { type: 'paragraph', content: [{ type: 'text', text: 'Kursite prieinamus darbo paieškos įrankius.' }] },
            ],
        },
        fieldLabel: 'Išsamus pareigų, darbo sąlygų ir profesinių galimybių aprašymas',
        toolbarLabel: 'Teksto formatavimas',
        placeholder: 'Aprašykite darbo vietą',
    },
};
export const States = {
    globals: smallMobile,
    render: fieldStates({ error: 'Add a description before publishing this vacancy.' }),
    args: { modelValue: '<p>Maintain the shared design system.</p>' },
};
