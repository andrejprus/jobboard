import { expect, userEvent, within } from 'storybook/test';
import FormImageUpload from '@/components/forms/FormImageUpload.vue';
import { fieldStates, mobile, renderControl } from './examples';

export default {
    title: 'Forms/FormImageUpload',
    component: FormImageUpload,
    render: renderControl,
    args: {
        fieldLabel: 'Profile photo', description: 'Choose a PNG, JPEG or WebP image up to 5 MB.',
        accept: 'image/png,image/jpeg,image/webp', maxSize: 5 * 1024 * 1024, previewLabel: 'Profile photo preview',
    },
};

export const Default = {};

export const ImagePreview = {
    globals: mobile,
    async play({ canvasElement }) {
        const canvas = within(canvasElement);
        const image = document.createElement('canvas');
        image.width = 32;
        image.height = 32;
        const drawing = image.getContext('2d');
        drawing.fillStyle = '#2240a3';
        drawing.fillRect(0, 0, 32, 32);
        const blob = await new Promise((resolve) => image.toBlob(resolve, 'image/png'));
        await userEvent.upload(canvas.getByLabelText('Profile photo'), new File([blob], 'profile-photo.png', { type: 'image/png' }));
        const dialog = await within(canvasElement.ownerDocument.body).findByRole('dialog', { name: 'Edit selected image' });
        const apply = await within(dialog).findByRole('button', { name: 'Use edited image' });
        await within(dialog).findByRole('button', { name: 'Rotate clockwise' });
        await userEvent.click(apply);
        await expect(await canvas.findByRole('img', { name: 'Profile photo preview: profile-photo.png' })).toBeVisible();
    },
};

export const States = { render: fieldStates({ error: 'Choose a supported image format.' }) };
