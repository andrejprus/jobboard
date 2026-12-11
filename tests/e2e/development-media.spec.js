import { expect, test } from '@playwright/test';
import { fileURLToPath } from 'node:url';
import { horizontalOverflow, signIn } from './helpers';

async function loaded(image) {
    await image.scrollIntoViewIfNeeded();
    await expect.poll(() => image.evaluate((element) => element.complete && element.naturalWidth > 0)).toBe(true);
}

test('displays seeded workplace imagery and opens the company gallery with focus restored', async ({ page }, testInfo) => {
    await page.goto('/jobs/tech-corp-demo-position-1?lang=en');
    const gallery = page.getByTestId('media-gallery');
    const jobPhoto = gallery.locator('img').first();
    await expect(gallery.getByRole('button').first()).toHaveAccessibleName(/\S/u);
    const application = page.getByTestId('apply-panel');
    expect(await application.evaluate((panel) => panel.getBoundingClientRect().top))
        .toBeLessThan(await gallery.evaluate((section) => section.getBoundingClientRect().top));
    await loaded(jobPhoto);
    await expect(gallery).toContainText('Synthetic demonstration image');
    expect(await horizontalOverflow(page)).toBe(0);
    await gallery.screenshot({ path: testInfo.outputPath('job-media.png') });

    await page.goto('/companies/tech-corp?lang=en');
    const header = page.getByTestId('company-brand-header');
    await expect(header.locator('img')).toHaveCount(2);
    for (const image of await header.locator('img').all()) {
        await loaded(image);
        const source = await image.evaluate((element) => new URL(element.currentSrc).pathname);
        expect(source).toMatch(/^\/api\/v1\/public\/company-media\//u);
    }
    await page.getByRole('tab', { name: 'About', exact: true }).click();
    const companyGallery = page.getByTestId('media-gallery');
    await loaded(companyGallery.locator('img').first());
    await companyGallery.screenshot({ path: testInfo.outputPath('company-media.png') });
    const first = companyGallery.getByRole('button').first();
    await first.click();
    const dialog = page.getByRole('dialog');
    await expect(dialog).toBeVisible();
    await loaded(dialog.getByRole('img'));
    await page.keyboard.press('Escape');
    await expect(dialog).toHaveCount(0);
    await expect(first).toBeFocused();
    expect(await horizontalOverflow(page)).toBe(0);
});

test('renders category imagery and exposes the public library only after admin sign-in', async ({ page }) => {
    await page.goto('/job-categories?lang=en');
    await loaded(page.locator('main img[src*="/media/images/"]').first());

    await signIn(page, 'admin', '/admin/avatar-media');
    await page.getByRole('tab', { name: 'Public images', exact: true }).click();
    const library = page.getByRole('tabpanel', { name: 'Public images' });
    const sample = library.getByRole('listitem').filter({ hasText: 'onboarding.webp' });
    await loaded(sample.locator('img'));
    await sample.getByRole('button', { name: 'Edit', exact: true }).click();
    const editor = page.getByRole('dialog');
    await editor.getByRole('textbox', { name: 'Alternative text', exact: true }).fill('Demonstration image for the media catalogue');
    await editor.getByRole('button', { name: 'Save changes', exact: true }).click();
    await expect(library.getByText('Image saved.', { exact: true })).toBeVisible();
    await expect(sample.locator('img')).toHaveAttribute('alt', 'Demonstration image for the media catalogue');
});

test('cancels a local logo choice and confirms deletion only after uploading it', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 390, height: 900 });
    await signIn(page, 'employer', '/employer/company');
    const images = page.locator('#company-media-uploads');
    const input = images.locator('#company-upload-logo');
    const upload = images.getByRole('button', { name: 'Upload a file', exact: true }).first();
    const file = fileURLToPath(new URL('../../public/pwa/jobboard-share.png', import.meta.url));
    const mediaPath = '/api/v1/employer/company/media';
    const mutations = [];
    page.on('request', (request) => {
        if (new URL(request.url()).pathname.startsWith(mediaPath)) mutations.push(request.method());
    });

    await input.setInputFiles(file);
    await images.getByRole('button', { name: 'Clear selected file' }).click();
    expect(mutations).toEqual([]);
    await expect(input).toBeFocused();
    await input.setInputFiles(file);
    const edit = images.getByRole('button', { name: 'Edit selected image' });
    await edit.press('Enter');
    const imageEditor = page.getByRole('dialog', { name: 'Edit selected image' });
    const preview = imageEditor.getByRole('img');
    const ratio = () => preview.evaluate((canvas) => canvas.width / canvas.height);
    await expect.poll(ratio).toBeGreaterThan(1);
    await imageEditor.getByRole('button', { name: 'Rotate clockwise' }).press('Enter');
    await expect.poll(ratio).toBeLessThan(1);
    await imageEditor.getByRole('checkbox', { name: 'Square crop' }).check();
    await expect.poll(ratio).toBe(1);
    await imageEditor.screenshot({ path: testInfo.outputPath('image-crop-390.png') });
    await imageEditor.getByRole('button', { name: 'Use edited image' }).click();
    await expect(imageEditor).toHaveCount(0);
    await expect(edit).toBeFocused();
    const dimensions = await input.evaluate(async (element) => {
        const bitmap = await createImageBitmap(element.files[0]);
        const size = [bitmap.width, bitmap.height];
        bitmap.close();
        return size;
    });
    expect(dimensions).toEqual([630, 630]);
    expect(mutations).toEqual([]);
    const saved = page.waitForResponse((response) =>
        new URL(response.url()).pathname === mediaPath && response.request().method() === 'POST');
    await upload.click();
    expect((await saved).ok()).toBe(true);

    const remove = images.getByRole('button', { name: /^Remove Company logo/u }).last();
    await remove.click();
    const dialog = page.getByRole('alertdialog', { name: 'Delete' });
    await expect(dialog.getByRole('button', { name: 'Cancel' })).toBeFocused();
    await dialog.getByRole('button', { name: 'Cancel' }).click();
    await expect(remove).toBeFocused();
    expect(mutations).toEqual(['POST']);

    await remove.click();
    const deleted = page.waitForResponse((response) =>
        new URL(response.url()).pathname.startsWith(mediaPath + '/') && response.request().method() === 'DELETE');
    await dialog.getByRole('button', { name: 'Delete' }).click();
    expect((await deleted).ok()).toBe(true);
    await expect(dialog).toHaveCount(0);
    await expect(input).toBeFocused();
    expect(mutations).toEqual(['POST', 'DELETE']);
});
