import { expect, test } from '@playwright/test';
import { fileURLToPath } from 'node:url';
import { horizontalOverflow, signIn } from './helpers';

const mediaEndpoint = '/api/v1/employer/company/media';
const sample = fileURLToPath(new URL('../../public/pwa/jobboard-share.png', import.meta.url));

function save(response, method) {
    return new URL(response.url()).pathname.startsWith(mediaEndpoint) && response.request().method() === method;
}

test('uploads a workspace photo, translates and positions it, then withdraws public access', async ({ baseURL, browser, page }) => {
    await page.setViewportSize({ width: 390, height: 900 });
    await signIn(page, 'employer', '/employer/company');
    const uploads = page.locator('#company-media-uploads');
    await uploads.locator('#company-upload-workplace').setInputFiles(sample);
    const uploaded = page.waitForResponse((response) => save(response, 'POST'));
    await page.getByRole('dialog', { name: 'Edit selected image' }).getByRole('button', { name: 'Use edited image' }).click();
    const uploadResult = await uploaded;
    expect(uploadResult.ok()).toBe(true);
    const { data: image } = await uploadResult.json();

    const row = uploads.getByRole('listitem').filter({ has: page.locator(`img[src="${image.url}"]`) });
    const details = page.getByRole('dialog', { name: 'Edit image details' });
    await row.getByRole('button', { name: 'Edit image details' }).click();
    await details.getByLabel('Image title', { exact: true }).fill('Workspace display');
    await details.getByLabel('Alternative text', { exact: true }).fill('Workplace arrangement');
    await details.getByLabel('Horizontal focus (%)').fill('38');
    await details.getByLabel('Vertical focus (%)').fill('60');
    await details.getByLabel('Translation language').selectOption('lt');
    await details.getByLabel('Image title', { exact: true }).fill('Darbo vietos vaizdas');
    await details.getByLabel('Alternative text', { exact: true }).fill('Darbo vietos išdėstymas');
    const updated = page.waitForResponse((response) => save(response, 'PATCH'));
    await details.getByRole('button', { name: 'Save changes', exact: true }).click();
    expect((await updated).ok()).toBe(true);
    await expect(details).toBeHidden();
    await expect(row.getByText('Workspace display')).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);

    const visitor = await browser.newPage({ baseURL });
    await visitor.goto('/companies/tech-corp?tab=gallery&lang=en');
    const photo = visitor.getByRole('button', { name: 'Workplace arrangement', exact: true }).locator('img');
    await expect(photo).toHaveCSS('object-position', '38% 60%');
    expect((await visitor.request.get(image.url)).ok()).toBe(true);
    await visitor.goto('/companies/tech-corp?tab=gallery&lang=lt');
    await expect(visitor.getByRole('button', { name: 'Darbo vietos išdėstymas', exact: true })).toBeVisible();

    await page.reload();
    await row.getByRole('button', { name: 'Edit image details' }).click();
    await details.getByLabel('Translation language').selectOption('lt');
    await expect(details.getByLabel('Image title', { exact: true })).toHaveValue('Darbo vietos vaizdas');
    await details.getByLabel('Translation language').selectOption('');
    await details.getByLabel('Visibility', { exact: true }).selectOption('private');
    const withdrawn = page.waitForResponse((response) => save(response, 'PATCH'));
    await details.getByRole('button', { name: 'Save changes', exact: true }).click();
    expect((await withdrawn).ok()).toBe(true);
    await visitor.reload();
    await expect(visitor.getByRole('button', { name: 'Darbo vietos išdėstymas', exact: true })).toHaveCount(0);
    expect((await visitor.request.get(image.url)).status()).toBe(404);
    await visitor.close();
});
