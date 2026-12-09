import { expect, userEvent, within } from 'storybook/test';
import { h } from 'vue';
import FormFileUpload from '@/components/forms/FormFileUpload.vue';
import { fieldStates, mobile, renderControl, withSlots } from './examples';

function examplePdf() {
    const objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 300 200] /Contents 4 0 R >>',
        '<< /Length 4 >>\nstream\nq Q\nendstream',
    ];
    let document = '%PDF-1.4\n';
    const entries = objects.map((object, index) => {
        const offset = String(document.length).padStart(10, '0');
        document += `${index + 1} 0 obj\n${object}\nendobj\n`;
        return `${offset} 00000 n \n`;
    });
    const xref = document.length;
    return document + `xref\n0 5\n0000000000 65535 f \n${entries.join('')}trailer\n<< /Size 5 /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF\n`;
}

export default {
    title: 'Forms/FormFileUpload',
    component: FormFileUpload,
    render: renderControl,
    args: {
        fieldLabel: 'Supporting documents', description: 'Upload up to two PDF documents, 10 MB per file.',
        accept: '.pdf,application/pdf', multiple: true, maxFiles: 2, maxSize: 10 * 1024 * 1024,
    },
};

export const Default = {};
export const SlotFileMetadata = {
    globals: mobile,
    render: withSlots({ file: ({ file }) => h('span', `${file.name} · ${file.size} bytes`) }),
    async play({ canvasElement }) {
        const canvas = within(canvasElement);
        const input = canvas.getByLabelText('Supporting documents');
        const fixture = new File([examplePdf()], 'Supporting-portfolio-attachment-for-a-frontend-engineering-application.pdf', { type: 'application/pdf' });
        await userEvent.upload(input, fixture);
        await expect(canvas.getByText(`${fixture.name} · ${fixture.size} bytes`)).toBeVisible();
    },
};
export const States = { render: fieldStates({ error: 'This document could not be uploaded. Choose a PDF and try again.' }) };
