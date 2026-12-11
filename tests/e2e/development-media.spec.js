import { expect, test } from '@playwright/test';
import { fileURLToPath } from 'node:url';
import { flagAssetPattern, horizontalOverflow, pdfDocument, signIn } from './helpers';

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
    const flag = header.locator('.ui-country-flag');
    await expect(flag).toHaveAttribute('src', flagAssetPattern('lt'));
    await loaded(flag);
    const brandImages = header.locator('img:not(.ui-country-flag)');
    await expect(brandImages).toHaveCount(2);
    for (const image of await brandImages.all()) {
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

test('publishes the selected image on editor confirmation and deletes it from the library', async ({ page }) => {
    await signIn(page, 'admin', '/admin/avatar-media');
    await page.getByRole('tab', { name: 'Public images', exact: true }).click();
    const library = page.getByRole('tabpanel', { name: 'Public images' });
    await library.getByRole('button', { name: 'Upload image' }).click();
    const upload = page.getByRole('dialog', { name: 'Upload image' });
    await upload.getByRole('textbox', { name: 'Alternative text' }).fill('Uploaded library photo');
    const file = fileURLToPath(new URL('../../public/pwa/jobboard-share.png', import.meta.url));
    await upload.getByLabel('Image file').setInputFiles(file);
    const editor = page.getByRole('dialog', { name: 'Edit selected image' });
    await editor.getByRole('button', { name: 'Rotate clockwise' }).click();
    const saved = page.waitForResponse(response => response.request().method() === 'POST'
        && new URL(response.url()).pathname === '/api/v1/admin/avatar-media/images');
    await editor.getByRole('button', { name: 'Use edited image' }).click();
    const response = await saved;
    expect(response.ok()).toBe(true);
    const { data } = await response.json();
    const row = library.getByRole('listitem').filter({ has: page.getByRole('img', { name: 'Uploaded library photo' }) });
    await expect(row).toHaveCount(1);
    expect((await page.request.get(data.image.url)).headers()['content-type']).toBe('image/webp');
    expect([data.image.width, data.image.height]).toEqual([630, 1200]);
    await row.getByRole('button', { name: 'Delete', exact: true }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Delete', exact: true }).click();
    await expect(row).toHaveCount(0);
    await expect(library.getByText('Image deleted.', { exact: true })).toBeVisible();
});

test('cancels a local logo choice and confirms deletion only after uploading it', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 390, height: 900 });
    await signIn(page, 'employer', '/employer/company');
    const images = page.locator('#company-media-uploads');
    const input = images.locator('#company-upload-logo');
    const file = fileURLToPath(new URL('../../public/pwa/jobboard-share.png', import.meta.url));
    const mediaPath = '/api/v1/employer/company/media';
    const mutations = [];
    page.on('request', (request) => {
        if (new URL(request.url()).pathname.startsWith(mediaPath)) mutations.push(request.method());
    });

    const imageEditor = page.getByRole('dialog', { name: 'Edit selected image' });
    await input.setInputFiles(file);
    await imageEditor.getByRole('button', { name: 'Cancel' }).click();
    expect(mutations).toEqual([]);
    await expect(input).toHaveValue('');

    await input.setInputFiles(file);
    await imageEditor.getByRole('button', { name: 'Rotate clockwise' }).press('Enter');
    await imageEditor.getByRole('checkbox', { name: 'Square crop' }).check();
    const crop = imageEditor.getByRole('group', { name: 'Edit selected image' });
    await crop.press('Shift+ArrowLeft');
    await crop.press('ArrowRight');
    await imageEditor.screenshot({ path: testInfo.outputPath('image-crop-390.png') });
    const saved = page.waitForResponse((response) =>
        new URL(response.url()).pathname === mediaPath && response.request().method() === 'POST');
    await imageEditor.getByRole('button', { name: 'Use edited image' }).click();
    expect((await saved).ok()).toBe(true);
    await expect(imageEditor).toHaveCount(0);
    const result = await (await saved).json();
    const stored = await page.request.get(result.data.url);
    expect(stored.headers()['content-type']).toBe('image/webp');
    const blob = (await stored.body()).toString('base64');
    const dimensions = await page.evaluate(async (source) => {
        const image = new Image();
        image.src = 'data:image/webp;base64,' + source;
        await image.decode();
        return [image.naturalWidth, image.naturalHeight];
    }, blob);
    expect(dimensions[0]).toBe(dimensions[1]);
    expect(dimensions[0]).toBeGreaterThan(0);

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

test('lets the sender edit a single photo in a draft before sending it with the original document', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'seeker', '/candidate/messages');
    await page.getByTestId('conversation').first().click();
    const composer = page.getByTestId('chat-composer');
    const input = composer.locator('#chat-attachment-input');
    const file = fileURLToPath(new URL('../../public/pwa/jobboard-share.png', import.meta.url));
    await input.setInputFiles(file);
    const original = pdfDocument();
    await input.setInputFiles({ name: 'notes.pdf', mimeType: 'application/pdf', buffer: original });
    const edit = composer.getByRole('button', { name: 'Edit selected image jobboard-share.png' });
    await edit.click();
    const editor = page.getByRole('dialog', { name: 'Edit selected image' });
    await editor.getByRole('button', { name: 'Rotate clockwise' }).click();
    await editor.getByRole('button', { name: 'Cancel' }).click();
    await expect(edit).toBeVisible();
    await edit.click();
    await editor.getByRole('button', { name: 'Rotate clockwise' }).click();
    await editor.getByRole('button', { name: 'Use edited image' }).click();
    await expect(composer.getByRole('button', { name: 'Edit selected image jobboard-share.webp' })).toBeVisible();
    await expect(composer.getByRole('button', { name: /Edit selected image notes.pdf/ })).toHaveCount(0);
    await expect(page.getByRole('link', { name: 'Preview jobboard-share.webp', exact: true })).toHaveCount(0);
    await composer.getByTestId('send-message').click();
    const photo = page.getByRole('link', { name: 'Preview jobboard-share.webp', exact: true });
    await expect(photo.locator('img')).toHaveJSProperty('naturalHeight', 1200);
    const photoResponse = await page.request.get(await photo.getAttribute('href'));
    expect(photoResponse.headers()['content-type']).toBe('image/webp');
    const pdf = page.getByRole('link', { name: 'Preview notes.pdf', exact: true });
    await expect(pdf).toBeVisible();
    expect(await (await page.request.get(await pdf.getAttribute('href'))).body()).toEqual(original);
});
