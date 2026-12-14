import { expect, test } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { pdfDocument, sessionHeaders, signIn, selectInterfaceLanguage } from './helpers';

test.use({ viewport: { width: 390, height: 844 }, isMobile: true, hasTouch: true });

test('mobile conversation opens separately and sends a protected attachment', async ({ page, request }) => {
    await signIn(page, 'seeker', '/candidate/messages');
    await expect(page.getByTestId('conversation-list')).toBeVisible();
    await expect(page.getByTestId('chat-thread')).toHaveCount(0);
    await expect(page.getByTestId('unread-count')).toHaveText('17');
    await page.getByTestId('conversation').first().press('Enter');
    await expect(page.getByTestId('chat-thread')).toBeVisible();
    await expect(page.getByTestId('conversation-list')).toHaveCount(0);
    await expect(page.getByTestId('message')).toHaveCount(30);
    const boundary = page.getByTestId('unread-boundary');
    await expect(boundary).toHaveText('New messages');
    await expect(page.getByTestId('message').filter({ has: boundary })).toContainText('Fixture hiring message 5');
    await page.getByTestId('chat-feed').evaluate((feed) => { feed.scrollTop = 0; });
    await expect(page.getByTestId('message')).toHaveCount(33);
    await page.getByTestId('chat-context-toggle').click();
    const details = page.getByRole('dialog', { name: 'Conversation details' });
    await expect(details.getByRole('link', { name: 'Platform Engineer E2E' })).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(page.getByTestId('chat-context-toggle')).toBeFocused();

    await page.locator('#chat-attachment-input').setInputFiles([
        { name: 'unneeded.pdf', mimeType: 'application/pdf', buffer: pdfDocument() },
        { name: 'reference.pdf', mimeType: 'application/pdf', buffer: pdfDocument() },
        { name: 'diagram.png', mimeType: 'image/png', buffer: Buffer.from('iVBORw0KGgoAAAANSUhEUgAAABAAAAAQCAIAAACQkWg2AAAAIklEQVR4nGMU65nOQApgIkk1w6gG4gATkergYFQDMYBkDQDv2gFZXK2M7gAAAABJRU5ErkJggg==', 'base64') },
    ]);
    const remove = page.getByRole('button', { name: 'Remove unneeded.pdf', exact: true });
    await remove.press('Space');
    await expect(remove).toHaveCount(0);
    await expect(page.getByRole('textbox', { name: 'Message' })).toBeFocused();
    const sent = page.waitForResponse((response) =>
        response.request().method() === 'POST' && /\/api\/v1\/candidate\/messages\/\d+$/.test(response.url()));
    await page.getByTestId('send-message').click();
    expect((await sent).status()).toBe(201);
    const file = page.getByRole('link', { name: /^reference\.pdf\b/i });
    await expect(file).toBeVisible();
    const url = await file.getAttribute('href');
    const response = await page.request.get(url, { headers: sessionHeaders(page) });
    expect(response.headers()['content-disposition']).toContain('attachment');
    expect((await response.body()).subarray(0, 5).toString()).toBe('%PDF-');
    const guest = await request.get(url, { headers: { Accept: 'application/json' } });
    expect(guest.status()).toBe(401);
    const preview = await page.getByRole('link', { name: 'Preview reference.pdf', exact: true }).getAttribute('href');
    const inline = await page.request.get(preview);
    expect(inline.headers()['content-disposition']).toContain('inline');
    expect(inline.headers()['cache-control']).toContain('no-store');
    expect((await request.get(preview, { headers: { Accept: 'application/json' } })).status()).toBe(401);

    const imageLink = page.getByRole('link', { name: 'Preview diagram.png', exact: true });
    await expect.poll(() => imageLink.locator('img').evaluate((image) => image.naturalWidth)).toBe(16);
    const opened = page.waitForEvent('popup');
    await imageLink.click();
    const tab = await opened;
    await expect(tab.locator('img')).toBeVisible();
    await tab.close();

    await page.locator('#chat-attachment-input').setInputFiles({ name: 'criteria.csv', mimeType: 'text/csv', buffer: Buffer.from('criterion,weight\nPlanning,5\n') });
    const csvSent = page.waitForResponse((response) =>
        response.request().method() === 'POST' && /\/api\/v1\/candidate\/messages\/\d+$/.test(response.url()));
    await page.getByTestId('send-message').click();
    expect((await csvSent).status()).toBe(201);
    await expect(page.getByRole('link', { name: /criteria.csv/i })).toBeVisible();
    await expect(page.getByTestId('message').last()).toHaveAttribute('data-message-continuation', 'true');
    await expect(page.getByRole('link', { name: 'Preview criteria.csv', exact: true })).toHaveCount(0);

    const language = page.getByTestId('interface-language');
    await selectInterfaceLanguage(language, 'ru');
    await expect(page.locator('html')).toHaveAttribute('lang', 'ru');
    await expect(boundary).toHaveText('Новые сообщения');
    await page.locator('#chat-attachment-input').setInputFiles({ name: 'notes.exe', mimeType: 'application/octet-stream', buffer: Buffer.from('Notes') });
    await expect(page.getByText('Файл «notes.exe» должен быть в формате PDF, DOCX, XLSX, CSV, TXT, JPEG, PNG или WebP.', { exact: true })).toBeVisible();
    await expect(file).toBeVisible();
    await selectInterfaceLanguage(language, 'en');
    await expect(page.locator('html')).toHaveAttribute('lang', 'en');

    await page.getByTestId('chat-back').click();
    await expect(page.getByTestId('conversation-list')).toBeVisible();
    await expect(page.getByTestId('conversation').first()).toBeFocused();
    await expect(page.getByTestId('unread-count')).toHaveCount(0);
});

test('a narrow phone keeps the conversation and composer inside the available width', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 640 });
    await signIn(page, 'seeker', '/candidate/messages');
    await page.getByTestId('conversation').first().click();
    const workspace = page.locator('.chat-workspace');
    await expect(workspace.getByTestId('chat-feed')).toBeVisible();
    await page.getByRole('textbox', { name: 'Message' }).fill('Checking the narrow layout');
    await expect(workspace.getByTestId('send-message')).toBeInViewport();
    const send = await workspace.getByTestId('send-message').boundingBox();
    const dock = await page.getByTestId('bottom-bar').boundingBox();
    expect(send.y + send.height).toBeLessThanOrEqual(dock.y);
    const dashboard = page.locator('.workspace-brand:visible').first();
    await dashboard.click();
    const alert = page.getByRole('alertdialog', { name: 'Discard changes?' });
    await expect(alert.getByRole('button', { name: 'Cancel' })).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(page.getByRole('textbox', { name: 'Message' })).toHaveValue('Checking the narrow layout');
    expect(await workspace.evaluate((element) => element.scrollWidth)).toBeLessThanOrEqual(320);
    expect(await workspace.getByTestId('chat-feed').evaluate((element) => element.scrollWidth - element.clientWidth)).toBe(0);
});

test.describe('desktop chat', () => {
    test.use({ viewport: { width: 1440, height: 900 }, isMobile: false, hasTouch: false });

    test('shows the searchable inbox, message history and authorized hiring context together', async ({ page }, testInfo) => {
        await signIn(page, 'employer', '/employer/messages');
        const inbox = page.getByTestId('conversation-list');
        const thread = page.getByTestId('chat-thread');
        const context = page.getByTestId('chat-context');
        await expect(inbox).toBeVisible();
        await expect(thread).toBeVisible();
        await expect(context.getByRole('link', { name: 'Platform Engineer E2E' })).toHaveAttribute('href', /\/employer\/jobs\/\d+\/_\/company_id\/\d+/);
        await expect(context.getByTestId('chat-candidate-profile')).toHaveAttribute('href', /\/employer\/candidates\/\d+\/_\/company_id\/\d+/);
        await expect(inbox.locator('time').first()).toContainText(/\d{1,2}:\d{2}/);
        const [left, center, right] = await Promise.all([inbox.boundingBox(), thread.boundingBox(), context.boundingBox()]);
        expect(left.x + left.width).toBeLessThanOrEqual(center.x + 1);
        expect(center.x + center.width).toBeLessThanOrEqual(right.x + 1);

        const search = inbox.getByRole('searchbox');
        await search.fill('no matching hiring thread');
        await expect(inbox.getByTestId('conversation')).toHaveCount(0);
        await search.fill('Platform Engineer E2E');
        await expect(inbox.getByTestId('conversation')).toHaveCount(1);
        await expect(thread.getByRole('region', { name: 'Message history' })).toBeVisible();
        const accessibility = await new AxeBuilder({ page }).include('.chat-workspace').withTags(['wcag2a', 'wcag2aa', 'wcag21aa', 'wcag22aa']).analyze();
        expect(accessibility.violations).toEqual([]);
        await page.screenshot({ path: testInfo.outputPath('messaging-center.png') });
    });
});
