import { expect, test } from '@playwright/test';
import { pdfDocument, sessionHeaders, signIn } from './helpers';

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
    await page.getByTestId('older-messages').click();
    await expect(page.getByTestId('message')).toHaveCount(33);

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
    await language.selectOption('ru');
    await expect(page.locator('html')).toHaveAttribute('lang', 'ru');
    await page.locator('#chat-attachment-input').setInputFiles({ name: 'notes.txt', mimeType: 'text/plain', buffer: Buffer.from('Notes') });
    await expect(page.getByText('Файл «notes.txt» должен быть в формате PDF, DOCX, JPEG, PNG или WebP.', { exact: true })).toBeVisible();
    await expect(file).toBeVisible();
    await language.selectOption('en');
    await expect(page.locator('html')).toHaveAttribute('lang', 'en');

    await page.getByTestId('chat-back').click();
    await expect(page.getByTestId('conversation-list')).toBeVisible();
    await expect(page.getByTestId('unread-count')).toHaveCount(0);
});
