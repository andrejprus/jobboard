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
    await page.getByTestId('chat-feed').evaluate((feed) => { feed.scrollTop = 0; });
    await expect(page.getByTestId('message')).toHaveCount(33);
    await page.getByTestId('chat-context-toggle').click();
    const details = page.getByRole('dialog', { name: 'Conversation details' });
    await expect(details.getByRole('link', { name: 'Platform Engineer E2E' })).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(page.getByTestId('chat-context-toggle')).toBeFocused();

    await page.locator('#chat-attachment-input').setInputFiles({ name: 'reference.pdf', mimeType: 'application/pdf', buffer: pdfDocument() });
    const sent = page.waitForResponse((response) =>
        response.request().method() === 'POST' && /\/api\/v1\/candidate\/messages\/\d+$/.test(response.url()));
    await page.getByTestId('send-message').click();
    expect((await sent).status()).toBe(201);
    const file = page.getByRole('link', { name: /reference.pdf/i });
    await expect(file).toBeVisible();
    const url = await file.getAttribute('href');
    const response = await page.request.get(url, { headers: sessionHeaders(page) });
    expect(response.headers()['content-disposition']).toContain('attachment');
    expect((await response.body()).subarray(0, 5).toString()).toBe('%PDF-');
    const guest = await request.get(url, { headers: { Accept: 'application/json' } });
    expect(guest.status()).toBe(401);

    const language = page.getByTestId('interface-language');
    await selectInterfaceLanguage(language, 'ru');
    await expect(page.locator('html')).toHaveAttribute('lang', 'ru');
    await page.locator('#chat-attachment-input').setInputFiles({ name: 'notes.txt', mimeType: 'text/plain', buffer: Buffer.from('Notes') });
    await expect(page.getByText('Файл «notes.txt» должен быть в формате PDF, DOCX, JPEG, PNG или WebP.', { exact: true })).toBeVisible();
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
    expect(await workspace.evaluate((element) => element.scrollWidth)).toBeLessThanOrEqual(320);
    expect(await workspace.getByTestId('chat-feed').evaluate((element) => element.scrollWidth - element.clientWidth)).toBe(0);
});

test.describe('desktop chat', () => {
    test.use({ viewport: { width: 1440, height: 900 }, isMobile: false, hasTouch: false });

    test('shows the searchable inbox, message history and authorized hiring context together', async ({ page }) => {
        await signIn(page, 'employer', '/employer/messages');
        const inbox = page.getByTestId('conversation-list');
        const thread = page.getByTestId('chat-thread');
        const context = page.getByTestId('chat-context');
        await expect(inbox).toBeVisible();
        await expect(thread).toBeVisible();
        await expect(context.getByRole('link', { name: 'Platform Engineer E2E' })).toHaveAttribute('href', /\/employer\/jobs\/\d+\?company_id=\d+/);
        await expect(context.getByTestId('chat-candidate-profile')).toHaveAttribute('href', /\/employer\/candidates\/\d+\?company_id=\d+/);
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
    });
});
