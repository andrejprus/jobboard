import { readFileSync } from 'node:fs';
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { currentAccount, horizontalOverflow, sessionHeaders, signIn } from './helpers';

const route = '/admin/avatar-media';
const media = '/api/v1/admin/avatar-media';
const viewports = [
    [320, 568], [360, 800], [390, 844], [430, 932], [768, 1024],
    [1024, 768], [1280, 800], [1440, 900], [1920, 1080], [2560, 1440],
];

async function upload(page, name, color) {
    const png = await page.evaluate((fill) => {
        const canvas = document.createElement('canvas');
        canvas.width = canvas.height = 16;
        const context = canvas.getContext('2d');
        context.fillStyle = fill;
        context.fillRect(0, 0, canvas.width, canvas.height);
        return canvas.toDataURL('image/png').split(',')[1];
    }, color);
    await page.getByRole('button', { name: 'Upload image', exact: true }).click();
    const dialog = page.getByRole('dialog', { name: 'Upload image' });
    await dialog.getByLabel('Image file').setInputFiles({ name, mimeType: 'image/png', buffer: Buffer.from(png, 'base64') });
    await page.getByRole('dialog', { name: 'Edit selected image' }).getByRole('button', { name: 'Use edited image' }).click();
    await expect(dialog).toHaveCount(0);
    await expect(page.getByRole('status').getByText('Image added to the catalog.')).toBeVisible();
}

async function findImage(container, query) {
    await container.getByRole('searchbox', { name: 'Search images by name or key' }).fill(query);
    await container.getByRole('button', { name: 'Search', exact: true }).click();
}

async function chooseImage(page, name, account = 'Test Seeker') {
    await page.getByRole('button', { name: `Change avatar · ${account}` }).click();
    const picker = page.getByRole('dialog', { name: 'Choose avatar' });
    await findImage(picker, name);
    await picker.getByRole('radio', { name, exact: true }).check();
    await expect(picker.getByRole('button', { name: 'Save changes' })).toBeEnabled();
    await picker.getByRole('button', { name: 'Save changes' }).click();
    await expect(picker).toHaveCount(0);
    await expect(page.getByRole('status').getByText('Demo avatar updated.')).toBeVisible();
    await expect(page.getByRole('tabpanel', { name: 'Demo assignments' }).getByText(name)).toBeVisible();
}

test('previews the official Tabler library and serves the seeded demo photo from Portal Fixture', async ({ browser, baseURL, page }) => {
    const manifest = JSON.parse(readFileSync(new URL('../../database/data/media/avatars/tabler/manifest.json', import.meta.url), 'utf8'));
    await signIn(page, 'admin', route);
    const listing = await page.request.get(media, { headers: sessionHeaders(page) });
    expect(listing.ok()).toBe(true);
    const { data: [asset], meta } = await listing.json();
    expect(meta.total).toBe(manifest.images.length);
    expect(asset).toMatchObject({ source: 'tabler', mime: 'image/webp' });
    const original = manifest.images.find(({ key }) => key === asset.key);
    expect(original?.assignable).toBe(asset.assignable);
    await findImage(page.getByRole('tabpanel', { name: 'Image catalog' }), asset.key);
    await page.getByRole('button', { name: `Preview · ${asset.name}` }).click();
    const avatar = page.getByRole('dialog', { name: asset.name }).getByRole('img', { name: asset.name });
    await expect.poll(() => avatar.evaluate((image) => image.naturalWidth)).toBeGreaterThan(0);
    expect(new URL(await avatar.getAttribute('src'), baseURL).origin).toBe(baseURL);

    const candidate = await browser.newContext({ baseURL });
    try {
        const profile = await candidate.newPage();
        await signIn(profile, 'seeker', '/candidate/profile');
        const account = await currentAccount(profile);
        expect(account.avatar_url).toMatch(/^\/api\/v1\/auth\//);
        const photo = await profile.request.get(account.avatar_url, { headers: sessionHeaders(profile) });
        expect(photo.ok()).toBe(true);
        expect(photo.headers()['content-type']).toContain('image/webp');
        const preview = profile.locator('main img[src*="avatar"]').first();
        await preview.scrollIntoViewIfNeeded();
        await expect.poll(() => preview.evaluate((image) => image.complete && image.naturalWidth > 0)).toBe(true);
    } finally {
        await candidate.close();
    }
});

test('uploads and previews avatars, replaces a demo assignment and downloads an audit report', async ({ page }, testInfo) => {
    const project = testInfo.project.name;
    const projectHue = [...project].reduce((sum, character) => sum + character.charCodeAt(0), 0);
    const first = `Navy tile ${project}.png`;
    const second = `Gold tile ${project}.png`;
    await page.setViewportSize({ width: 1280, height: 900 });
    await signIn(page, 'admin', '/admin');
    await page.getByTestId('admin-sidebar').getByRole('link', { name: 'Avatar Media Manager' }).click();
    await expect(page).toHaveURL(new RegExp(`${route}$`));
    await expect(page.getByRole('heading', { name: 'Avatar Media Manager', level: 1 })).toBeVisible();
    await upload(page, first, `hsl(${projectHue}, 72%, 29%)`);
    await upload(page, second, `hsl(${projectHue + 27}, 82%, 56%)`);

    await page.setViewportSize({ width: 320, height: 896 });
    const catalog = page.getByRole('tabpanel', { name: 'Image catalog' });
    await catalog.getByRole('combobox', { name: 'Image usage' }).selectOption('unused');
    await findImage(catalog, first);
    const previewButton = catalog.getByRole('button', { name: `Preview · ${first}` });
    await previewButton.press('Enter');
    const preview = page.getByRole('dialog', { name: first });
    await expect.poll(() => preview.getByRole('img', { name: first }).evaluate((image) => image.naturalWidth)).toBe(16);
    await page.keyboard.press('Escape');
    await expect(previewButton).toBeFocused();
    expect((await new AxeBuilder({ page }).include('main').analyze()).violations).toEqual([]);
    expect(await horizontalOverflow(page)).toBe(0);
    if (project === 'chromium') {
        for (const [width, height] of viewports) {
            await page.setViewportSize({ width, height });
            expect(await horizontalOverflow(page), `Catalog at ${width} px`).toBe(0);
            if ([320, 768, 1440].includes(width)) {
                await page.evaluate(() => window.scrollTo(0, 0));
                await page.screenshot({ path: testInfo.outputPath(`catalog-${width}.png`) });
            }
        }
        await page.setViewportSize({ width: 320, height: 896 });
    }

    await page.getByRole('tab', { name: 'Demo assignments' }).click();
    const assignments = page.getByRole('tabpanel', { name: 'Demo assignments' });
    await assignments.getByRole('searchbox', { name: 'Search demo accounts' }).fill('Test Seeker');
    await assignments.getByRole('button', { name: 'Search', exact: true }).click();
    await chooseImage(page, first);
    await chooseImage(page, second);
    await assignments.getByRole('combobox', { name: 'Assignment status' }).selectOption('unassigned');
    await expect(assignments.getByText('No demo accounts match your filters.')).toBeVisible();
    await assignments.getByRole('combobox', { name: 'Assignment status' }).selectOption('assigned');
    await expect(assignments.getByText(second)).toBeVisible();
    await assignments.getByRole('button', { name: 'Change avatar · Test Seeker' }).click();
    const picker = page.getByRole('dialog', { name: 'Choose avatar' });
    await expect(picker.getByRole('searchbox')).toBeFocused();
    expect((await new AxeBuilder({ page }).include('dialog').analyze()).violations).toEqual([]);
    await picker.getByRole('button', { name: 'Remove avatar' }).click();
    await picker.getByRole('button', { name: 'Save changes' }).click();
    await expect(assignments.getByText('No demo accounts match your filters.')).toBeVisible();
    await assignments.getByRole('combobox', { name: 'Assignment status' }).selectOption('unassigned');
    await expect(assignments.getByRole('button', { name: 'Change avatar · Test Seeker' })).toBeVisible();
    await assignments.getByRole('combobox', { name: 'Assignment status' }).selectOption('');
    await assignments.getByRole('searchbox', { name: 'Search demo accounts' }).fill('Test Admin');
    await assignments.getByRole('button', { name: 'Search', exact: true }).click();
    await chooseImage(page, first, 'Test Admin');

    await page.getByRole('tab', { name: 'Maintenance' }).click();
    await page.getByRole('button', { name: 'Check integrity' }).click();
    await expect(page.getByText('All catalog files passed the integrity check.')).toBeVisible();
    const started = page.waitForEvent('download');
    await page.getByRole('button', { name: 'Download report' }).click();
    const report = await started;
    expect(report.suggestedFilename()).toBe('avatar-media-report.json');
    const chunks = [];
    for await (const chunk of await report.createReadStream()) chunks.push(chunk);
    const body = JSON.parse(Buffer.concat(chunks).toString('utf8'));
    expect(body.data).toMatchObject({ duplicates: [], missing: [], corrupt: [] });
    const syncStarted = page.waitForResponse((response) => new URL(response.url()).pathname === `${media}/sync`);
    await page.getByRole('button', { name: 'Preview synchronization' }).click();
    const sync = await syncStarted;
    if (sync.ok()) {
        await expect(page.getByText('Review the changes before synchronizing.')).toBeVisible();
        await page.getByRole('button', { name: 'Synchronize Tabler catalog' }).click();
        await expect(page.getByText('Local catalog synchronized.')).toBeVisible();
    } else {
        expect(sync.status()).toBe(409);
        await expect(page.getByRole('alert')).toContainText('Prepare the local Tabler avatar package');
        await expect(page.getByRole('button', { name: 'Synchronize Tabler catalog' })).toHaveCount(0);
    }
    const results = await new AxeBuilder({ page }).include('main').analyze();
    expect(results.violations).toEqual([]);
    expect(await horizontalOverflow(page)).toBe(0);

    await page.setViewportSize({ width: 1280, height: 900 });
    await page.goto('/admin/users');
    const userSearch = page.locator('main').getByRole('searchbox');
    await userSearch.fill('Test Admin');
    await userSearch.press('Enter');
    const user = page.locator('main').getByText('Test Admin', { exact: true }).locator('..');
    const avatar = user.locator('img[src*="/auth/avatars/"]');
    await avatar.scrollIntoViewIfNeeded();
    await expect.poll(() => avatar.evaluate((image) => image.naturalWidth)).toBeGreaterThan(0);
    const pixels = await avatar.evaluate(async (image) => {
        const bitmap = await createImageBitmap(await (await fetch(image.currentSrc)).blob());
        try { return bitmap.width; } finally { bitmap.close(); }
    });
    expect(pixels).toBe(16);
});

test('refuses avatar media reads for a candidate account', async ({ page }) => {
    await signIn(page, 'seeker', '/candidate');
    const response = await page.request.get(media, { headers: sessionHeaders(page) });
    expect(response.status()).toBe(403);
    await page.goto(route);
    await expect(page.getByRole('heading', { name: 'Avatar Media Manager' })).toHaveCount(0);
});
