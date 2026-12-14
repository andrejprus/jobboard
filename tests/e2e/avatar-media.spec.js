import { readFileSync } from 'node:fs';
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { currentAccount, horizontalOverflow, selectInterfaceLanguage, sessionHeaders, signIn } from './helpers';
import { jsonFrom, responseFor } from './employer-helpers';

const route = '/admin/avatar-media';
const media = '/api/v1/admin/avatar-media';
const viewports = [
    [320, 568], [360, 800], [390, 844], [430, 932], [768, 1024],
    [1024, 768], [1280, 800], [1440, 900], [1920, 1080], [2560, 1440],
];

async function restore(page, method, url, data) {
    const csrf = (await page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');
    const result = await page.request.fetch(url, {
        method, data, headers: { ...sessionHeaders(page), 'X-XSRF-TOKEN': decodeURIComponent(csrf.value) },
    });
    expect(result.ok(), `${method} ${url} · ${result.status()}`).toBe(true);
}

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

async function checkSelectIcon(field) {
    const layout = field.locator('..');
    const icon = layout.locator('.form-affix .ui-icon');
    await expect(icon).toBeVisible();
    const bounds = await field.boundingBox();
    const graphic = await icon.boundingBox();
    const labelStart = await field.evaluate((element) => parseFloat(getComputedStyle(element).paddingInlineStart));
    expect(Math.abs(graphic.y + graphic.height / 2 - (bounds.y + bounds.height / 2))).toBeLessThan(3);
    expect(graphic.x + graphic.width).toBeLessThanOrEqual(bounds.x + labelStart);
}

async function chooseImage(page, name, account = 'Test Seeker') {
    await page.getByRole('button', { name: `Change avatar · ${account}` }).click();
    const picker = page.getByRole('dialog', { name: 'Choose avatar' });
    await findImage(picker, name);
    const option = picker.getByRole('radio', { name, exact: true });
    await option.press('Space');
    await expect(option).toBeChecked();
    await expect(picker.getByRole('button', { name: 'Save changes' })).toBeEnabled();
    await picker.getByRole('button', { name: 'Save changes' }).click();
    await expect(picker).toHaveCount(0);
    await expect(page.getByRole('status').getByText('Avatar updated.')).toBeVisible();
    await expect(page.getByRole('tabpanel', { name: 'Assignments' }).getByText(name)).toBeVisible();
    await expect(page.getByRole('button', { name: `Change avatar · ${account}` })).toBeFocused();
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
    const allowed = await jsonFrom(await page.request.get(media + '?assignable=1', { headers: sessionHeaders(page) }));
    expect(allowed.meta.total).toBe(manifest.images.filter(({ assignable }) => assignable).length);
    const excluded = manifest.images.find(({ assignable }) => !assignable);
    const filtered = await jsonFrom(await page.request.get(media + '?assignable=1&q=' + excluded.key, { headers: sessionHeaders(page) }));
    expect(filtered.data).toEqual([]);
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
        await expect(preview).toHaveAttribute('srcset', /[?&]w=96 1x, .*[?&]w=192 2x/);
        const dimensions = await preview.evaluate(async (image) => {
            const result = await fetch(image.currentSrc);
            const bitmap = await createImageBitmap(await result.blob());
            try {
                return { pixels: bitmap.width, requested: Number(new URL(image.currentSrc).searchParams.get('w')),
                    privacy: result.headers.get('cache-control'), origin: result.headers.get('cross-origin-resource-policy') };
            } finally { bitmap.close(); }
        });
        expect(dimensions.pixels).toBe(dimensions.requested);
        expect(dimensions.privacy).toContain('no-store');
        expect(dimensions.origin).toBe('same-origin');
    } finally {
        await candidate.close();
    }
});

test('revoking photo visibility hides the card and previously loaded variants for visitors and employers', async ({ browser, baseURL, page }) => {
    await signIn(page, 'seeker', '/candidate/privacy');
    const account = await currentAccount(page);
    const profile = page.locator('#profile-audience');
    const photo = page.locator('#privacy-avatar');
    const { data: { profile_audience, field_visibility } } = await jsonFrom(
        await page.request.get('/api/v1/candidate/privacy', { headers: sessionHeaders(page) }),
    );
    const setVisibility = async (audience, visibility) => {
        await profile.selectOption(audience);
        await photo.selectOption(visibility);
        const saved = responseFor(page, 'PATCH', '/api/v1/candidate/privacy');
        const save = page.getByRole('button', { name: 'Save privacy settings', exact: true });
        const expands = visibility === 'public' && (profile_audience !== 'public' || field_visibility.avatar === 'private');
        if (expands) await expect(save).toHaveAttribute('aria-haspopup', 'dialog');
        const needsConfirmation = await save.getAttribute('aria-haspopup') === 'dialog';
        await save.click();
        if (needsConfirmation) {
            await page.getByRole('alertdialog').getByRole('button', { name: 'Save privacy settings', exact: true }).click();
        }
        await jsonFrom(await saved);
    };
    const guest = await browser.newContext({ baseURL });
    const employer = await browser.newContext({ baseURL });
    try {
        await setVisibility('public', 'public');
        const visitor = await guest.newPage();
        const recruiter = await employer.newPage();
        await visitor.goto('/candidates/' + account.id);
        await signIn(recruiter, 'employer', '/employer/candidates/' + account.id);
        const variants = new Map();
        for (const viewer of [visitor, recruiter]) {
            const visible = viewer.locator('main .ui-avatar img[src*="avatar"]').first();
            await visible.scrollIntoViewIfNeeded();
            await expect.poll(() => visible.evaluate((img) => img.naturalWidth)).toBeGreaterThan(0);
            const url = await visible.evaluate((img) => img.currentSrc);
            expect(new URL(url).origin).toBe(baseURL);
            expect(new URL(url).pathname).toBe(`/api/v1/${viewer === visitor ? 'public' : 'employer'}/candidates/${account.id}/avatar`);
            const before = await viewer.request.get(url, { headers: sessionHeaders(viewer) });
            expect(before.status()).toBe(200);
            expect(before.headers()['cache-control']).toContain('no-store');
            variants.set(viewer, url);
        }
        await setVisibility('public', 'private');
        for (const [viewer, url] of variants) {
            const hidden = await viewer.request.get(url, { headers: sessionHeaders(viewer) });
            expect(hidden.status()).toBe(404);
            await viewer.reload();
            await expect(viewer.locator('main .ui-avatar').first()).toBeVisible();
            await expect(viewer.locator('main .ui-avatar img[src*="avatar"]')).toHaveCount(0);
        }
        const personal = await page.request.get(account.avatar_url + '?w=32', { headers: sessionHeaders(page) });
        expect(personal.status()).toBe(200);
        expect((await visitor.request.get(account.avatar_url + '?w=32', { headers: sessionHeaders(visitor) })).status()).toBe(401);
    } finally {
        await guest.close();
        await employer.close();
        await restore(page, 'PATCH', '/api/v1/candidate/privacy', { profile_audience, field_visibility });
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
    const initial = await jsonFrom(await page.request.get(media + '/assignments?q=Test', { headers: sessionHeaders(page) }));
    const originals = initial.data.filter(({ name }) => ['Test Admin', 'Test Seeker'].includes(name));
    expect(originals).toHaveLength(2);
    await upload(page, first, `hsl(${projectHue}, 72%, 29%)`);
    await upload(page, second, `hsl(${projectHue + 27}, 82%, 56%)`);

    await page.setViewportSize({ width: 320, height: 896 });
    const catalog = page.getByRole('tabpanel', { name: 'Image catalog' });
    const usage = catalog.getByRole('combobox', { name: 'Image usage' });
    await usage.selectOption('unused');
    await checkSelectIcon(usage);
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
            await checkSelectIcon(usage);
            if ([320, 768, 1440].includes(width)) {
                await page.evaluate(() => window.scrollTo(0, 0));
                await page.screenshot({ path: testInfo.outputPath(`catalog-${width}.png`), animations: 'disabled', fullPage: true });
            }
        }
        await page.setViewportSize({ width: 320, height: 896 });
    }

    await page.getByRole('tab', { name: 'Assignments' }).click();
    const assignments = page.getByRole('tabpanel', { name: 'Assignments' });
    await assignments.getByRole('searchbox', { name: 'Search accounts' }).fill('Test Seeker');
    await assignments.getByRole('button', { name: 'Search', exact: true }).click();
    await chooseImage(page, first);
    await chooseImage(page, second);
    await assignments.getByRole('combobox', { name: 'Assignment status' }).selectOption('unassigned');
    await expect(assignments.getByText('No accounts match your filters.')).toBeVisible();
    const assignmentStatus = assignments.getByRole('combobox', { name: 'Assignment status' });
    await assignmentStatus.selectOption('assigned');
    await checkSelectIcon(assignmentStatus);
    await expect(assignments.getByText(second)).toBeVisible();
    await assignments.getByRole('button', { name: 'Change avatar · Test Seeker' }).click();
    const picker = page.getByRole('dialog', { name: 'Choose avatar' });
    await expect(picker.getByRole('searchbox')).toBeFocused();
    expect((await new AxeBuilder({ page }).include('dialog').analyze()).violations).toEqual([]);
    await picker.getByRole('button', { name: 'Remove avatar' }).click();
    await picker.getByRole('button', { name: 'Save changes' }).click();
    await expect(assignments.getByText('No accounts match your filters.')).toBeVisible();
    await assignments.getByRole('combobox', { name: 'Assignment status' }).selectOption('unassigned');
    await expect(assignments.getByRole('button', { name: 'Change avatar · Test Seeker' })).toBeVisible();
    await assignments.getByRole('combobox', { name: 'Assignment status' }).selectOption('');
    await assignments.getByRole('searchbox', { name: 'Search accounts' }).fill('Test Admin');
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
    await expect(page.getByRole('button', { name: 'Apply filters', exact: true })).toBeEnabled();
    await userSearch.fill('Test Admin');
    const filtered = responseFor(page, 'GET', '/api/v1/admin/users');
    await userSearch.press('Enter');
    await jsonFrom(await filtered);
    const user = page.locator('main').getByText('Test Admin', { exact: true }).locator('..');
    const avatar = user.locator('img[src*="/auth/avatars/"]');
    await avatar.scrollIntoViewIfNeeded();
    await expect.poll(() => avatar.evaluate((image) => image.naturalWidth)).toBeGreaterThan(0);
    const pixels = await avatar.evaluate(async (image) => {
        const bitmap = await createImageBitmap(await (await fetch(image.currentSrc)).blob());
        try { return bitmap.width; } finally { bitmap.close(); }
    });
    expect(pixels).toBe(16);
    for (const account of originals) {
        await restore(page, 'PUT', media + '/assignments/' + account.id, { avatar_asset_id: account.avatar?.id ?? null });
    }
    for (const name of [first, second]) {
        const assets = await jsonFrom(await page.request.get(media + '?q=' + encodeURIComponent(name), { headers: sessionHeaders(page) }));
        const uploaded = assets.data.find((item) => item.name === name && item.source === 'uploaded');
        await restore(page, 'DELETE', media + '/assets/' + uploaded.id);
    }
});

test('refuses avatar media reads for a candidate account', async ({ page }) => {
    await signIn(page, 'seeker', '/candidate');
    const response = await page.request.get(media, { headers: sessionHeaders(page) });
    expect(response.status()).toBe(403);
    await page.goto(route);
    await expect(page.getByRole('heading', { name: 'Avatar Media Manager' })).toHaveCount(0);
});

test('keeps the catalog and its upload control accessible in each interface language', { tag: '@public-locale-sweep' }, async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await signIn(page, 'admin', route);
    const trigger = page.getByTestId('interface-language');
    const { data: languages } = await jsonFrom(await page.request.get('/api/v1/public/languages'));
    expect(languages.length).toBeGreaterThanOrEqual(12);
    try {
        for (const { code } of languages) {
            const copy = JSON.parse(readFileSync(new URL(`../../resources/js/localization/locales/${code}.json`, import.meta.url), 'utf8'));
            if (await page.locator('html').getAttribute('lang') !== code) await selectInterfaceLanguage(trigger, code);
            await expect(page.getByRole('heading', { name: copy['admin.avatar-media.title'], level: 1 })).toBeVisible();
            const catalog = page.getByRole('tabpanel', { name: copy['admin.avatar-media.catalog'], exact: true });
            await expect(catalog.getByRole('searchbox', { name: copy['admin.avatar-media.search-images'] })).toBeVisible();
            const upload = catalog.getByRole('button', { name: copy['admin.avatar-media.upload'], exact: true });
            if (testInfo.project.use.hasTouch) await upload.tap();
            else await upload.press('Enter');
            const dialog = page.getByRole('dialog', { name: copy['admin.avatar-media.upload'] });
            await expect(dialog.locator('input[name="image"]')).toHaveAccessibleName(copy['admin.avatar-media.image-file']);
            await expect(dialog).toContainText(copy['admin.avatar-media.image-help']);
            await page.keyboard.press('Escape');
            await expect(upload).toBeFocused();
            expect(await horizontalOverflow(page), code).toBe(0);
        }
    } finally {
        if (await page.locator('html').getAttribute('lang') !== 'en') await selectInterfaceLanguage(trigger, 'en');
    }
});
