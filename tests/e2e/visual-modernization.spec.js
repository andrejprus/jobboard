import { expect, test } from '@playwright/test';
import { signIn, horizontalOverflow } from './helpers';

test('workspace toolbars and account menus fit at 320 pixels', { tag: '@visual-modernization' }, async ({ browser, baseURL }) => {
    for (const [account, path] of [['seeker', '/candidate'], ['employer', '/employer'], ['admin', '/admin']]) {
        const page = await browser.newPage({ baseURL, hasTouch: true, isMobile: true, viewport: { width: 320, height: 900 } });
        try {
            await signIn(page, account, path);
            const toggle = page.getByTestId('user-menu-toggle');
            await expect(toggle).toBeVisible();
            const target = await toggle.boundingBox();
            expect(target.width).toBeGreaterThanOrEqual(44);
            expect(target.height).toBeGreaterThanOrEqual(44);
            if (account === 'seeker') {
                for (const link of await page.getByTestId('bottom-bar').getByRole('link').all()) {
                    const area = await link.boundingBox();
                    expect(area.width).toBeGreaterThanOrEqual(44);
                    expect(area.height).toBeGreaterThanOrEqual(44);
                }
            }
            expect(await horizontalOverflow(page)).toBe(0);
            await toggle.click();
            await expect(page.getByTestId('user-menu')).toBeVisible();
            expect((await page.getByTestId('logout').boundingBox()).height).toBeGreaterThanOrEqual(44);
            const menu = await page.getByTestId('user-menu').boundingBox();
            expect(menu.x).toBeGreaterThanOrEqual(0);
            expect(menu.x + menu.width).toBeLessThanOrEqual(320);
            await page.keyboard.press('Escape');
            await expect(toggle).toBeFocused();
        } finally {
            await page.close();
        }
    }
});

test('public contact keeps data on a failed submission and delivers to the admin inbox', { tag: '@visual-modernization' }, async ({ browser, page, baseURL }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await page.goto('/contact');
    const name = page.getByRole('textbox', { name: 'Name', exact: true });
    const email = page.getByRole('textbox', { name: 'Email address', exact: true });
    const message = page.getByRole('textbox', { name: 'Message', exact: true });
    await expect(message).toHaveCSS('border-radius', await name.evaluate((element) => getComputedStyle(element).borderRadius));
    await name.fill('Browser Contact Fixture');
    await email.fill('contact-fixture@example.test');
    await page.getByRole('combobox', { name: 'Category', exact: true }).selectOption('general');
    await page.getByRole('textbox', { name: 'Subject', exact: true }).fill('Browser contact fixture');
    await message.fill('Test message for the administrator from the public contact page.');
    await page.locator('input[name="privacy_accepted"]').check();
    const endpoint = '**/api/v1/public/contact';
    await page.route(endpoint, (route) => route.fulfill({ status: 422, json: {
        message: 'The given data was invalid.',
        errors: { email: ['Check this email address.'] },
    } }));
    const submit = page.getByRole('button', { name: 'Send Message', exact: true });
    await submit.click();
    await expect(email).toHaveAttribute('aria-invalid', 'true');
    await expect(email).toBeFocused();
    await expect(page.getByText('Check this email address.')).toBeVisible();
    await expect(message).toHaveValue('Test message for the administrator from the public contact page.');
    await page.unroute(endpoint);
    const delivered = page.waitForResponse((response) => response.url().endsWith('/api/v1/public/contact') && response.status() === 201);
    await submit.click();
    await delivered;
    await expect(page.getByRole('status')).toContainText('Thank you');
    await expect(page.getByRole('heading', { name: 'Message received' })).toBeVisible();
    const another = page.getByRole('button', { name: 'Send another message' });
    await expect(another).toBeFocused();
    await another.press('Enter');
    await expect(name).toBeFocused();
    await expect(message).toHaveValue('');

    const admin = await browser.newPage({ baseURL });
    try {
        await signIn(admin, 'admin', '/admin/contact-messages');
        await expect(admin.getByText('Browser Contact Fixture', { exact: true })).toBeVisible();
        const entry = admin.getByText('Test message for the administrator from the public contact page.');
        await expect(entry).toBeVisible();
        await admin.getByRole('button', { name: 'Mark as resolved' }).click();
        await expect(admin.getByText('Message marked as resolved.')).toBeVisible();
        await expect(entry).toHaveCount(0);
        await admin.getByLabel('Status').selectOption('resolved');
        await expect(entry).toBeVisible();
        await admin.getByRole('button', { name: 'Reopen' }).click();
        await expect(admin.getByText('The message is back in the inbox.')).toBeVisible();
        await expect(entry).toHaveCount(0);
        await admin.getByLabel('Status').selectOption('open');
        await expect(entry).toBeVisible();
    } finally {
        await admin.close();
    }
});

test('the recruitment board scrolls using the keyboard on a narrow screen', { tag: '@visual-modernization' }, async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await signIn(page, 'employer', '/employer/pipeline');
    const board = page.getByRole('region', { name: 'Recruitment pipeline' });
    await expect(board).toHaveAttribute('tabindex', '0');
    await board.focus();
    await expect(board).toBeFocused();
    await page.keyboard.press('ArrowRight');
    await expect.poll(() => board.evaluate((element) => element.scrollLeft)).toBeGreaterThan(0);
    expect(await horizontalOverflow(page)).toBe(0);
});

test('registration explains a missing terms preview and allows a retry', { tag: '@visual-modernization' }, async ({ page }) => {
    const endpoint = '**/api/v1/public/content/terms?*';
    await page.route(endpoint, (route) => route.fulfill({ status: 404, json: { message: 'Not found' } }));
    await page.goto('/register/candidate');
    await expect(page.getByText('The registration terms could not be displayed.')).toBeVisible();
    await page.unroute(endpoint);
    await page.route(endpoint, (route) => route.fulfill({ json: { data: {
        title: 'Test registration terms', body: 'Synthetic testing content.', version: 'a'.repeat(64),
    } } }));
    await page.getByRole('button', { name: 'Retry' }).click();
    await page.getByText('Test registration terms').click();
    await expect(page.getByText('Synthetic testing content.')).toBeVisible();
});

test('the public company directory can retry a failed read without losing its page', { tag: '@visual-modernization' }, async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    const listing = (url) => url.pathname === '/api/v1/public/companies';
    await page.route(listing, (route) => route.fulfill({ status: 503, json: { message: 'Directory temporarily unavailable.' } }));
    await page.goto('/companies?page=1');
    await expect(page.getByRole('alert')).toContainText('Directory temporarily unavailable.');
    await page.unroute(listing);
    await page.getByRole('button', { name: 'Retry' }).click();
    await expect(page.locator('main h2').first()).toBeVisible();
    await expect(page).toHaveURL(/\/companies\?page=1$/);
});

test('the admin content editor opens within the viewport and publishes from its dialog', { tag: '@visual-modernization' }, async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await signIn(page, 'admin', '/admin/content');
    const create = page.getByRole('button', { name: 'New content' });
    await create.focus();
    await page.keyboard.press('Enter');
    const dialog = page.getByRole('dialog', { name: 'New content' });
    const slug = dialog.getByRole('textbox', { name: 'Slug' });
    await expect(slug).toBeFocused();
    const title = dialog.getByRole('textbox', { name: 'Title' });
    await title.fill('A UI audit fixture');
    await expect(slug).toHaveValue('');
    await dialog.getByRole('button', { name: 'Generate', exact: true }).press('Enter');
    await expect(slug).toHaveValue('a-ui-audit-fixture');
    await expect(slug).toBeFocused();
    await title.fill('Browser fixture content');
    await expect(slug).toHaveValue('a-ui-audit-fixture');
    await dialog.locator('[contenteditable="true"]').fill('A published synthetic article for browser verification.');
    await dialog.getByRole('button', { name: 'Save content' }).click();
    const editor = page.getByRole('dialog', { name: 'Public content' });
    await expect(editor.getByRole('textbox', { name: 'Slug' })).toHaveAttribute('readonly', '');
    await expect(editor.getByRole('button', { name: 'Generate', exact: true })).toHaveCount(0);
    const publicContent = '/api/v1/public/content/a-ui-audit-fixture';
    await expect(editor.getByRole('button', { name: 'Request review', exact: true })).toBeVisible();
    expect((await page.request.get(publicContent, { headers: { Accept: 'application/json' } })).status()).toBe(404);
    await editor.getByRole('button', { name: 'Request review', exact: true }).click();
    await editor.getByRole('button', { name: 'Approve', exact: true }).click();
    await editor.getByRole('button', { name: 'Publish', exact: true }).click();
    const publication = page.waitForResponse((response) => response.url().endsWith('/revisions/publish') && response.request().method() === 'POST');
    await page.getByRole('alertdialog').getByRole('button', { name: 'Publish', exact: true }).click();
    expect((await publication).status()).toBe(201);
    await editor.getByRole('button', { name: 'Close', exact: true }).click();
    await expect(editor).toHaveCount(0);
    await expect(page.getByText('Content saved.')).toBeVisible();
    await expect(create).toBeFocused();
    const res = await page.request.get(publicContent, { headers: { Accept: 'application/json' } });
    expect(res.ok()).toBe(true);
    expect((await res.json()).data.title).toBe('Browser fixture content');

    const card = page.getByRole('listitem').filter({ hasText: 'Browser fixture content' });
    await card.locator('summary').click();
    await card.getByRole('button', { name: 'Edit', exact: true }).click();
    await expect(page.getByRole('dialog').getByRole('textbox', { name: 'Slug' })).toHaveAttribute('readonly', '');
});
