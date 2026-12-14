import { expect, test } from '@playwright/test';
import { currentAccount, signIn } from './helpers';
import { jsonFrom, responseFor } from './employer-helpers';

async function bold(page, editor, text) {
    await editor.fill(text);
    await editor.press('ControlOrMeta+a');
    await page.locator('.form-field').filter({ has: editor }).getByRole('button', { name: 'Bold', exact: true }).click();
    await expect(editor.locator('strong')).toHaveText(text);
}

test('company narrative formatting is restored and shown on the public profile', async ({ page }) => {
    const text = 'We build tools that make the hiring process more accessible.';
    await signIn(page, 'employer', '/employer/company');
    await expect(page.getByRole('textbox', { name: 'About the company', exact: true })).toBeInViewport();
    const descriptions = page.getByRole('button', { name: 'Formatted descriptions', exact: true });
    await expect(descriptions).toBeInViewport();
    await descriptions.focus();
    await page.keyboard.press('Enter');
    const editors = page.getByRole('group', { name: 'Formatted descriptions', exact: true });
    await expect(editors).toBeFocused();
    await expect(editors.locator('[contenteditable="true"]')).toHaveCount(8);
    const history = page.getByRole('textbox', { name: 'Company history' });
    const about = 'Our studio collaborates with hiring teams.';
    await bold(page, page.getByRole('textbox', { name: 'About the company', exact: true }), about);
    await bold(page, history, text);
    const saved = responseFor(page, 'PATCH', '/api/v1/employer/company');
    await page.getByRole('button', { name: 'Save company profile' }).click();
    const { data } = await jsonFrom(await saved);
    expect(data.profile.history).toBe(text);
    await page.reload();
    await expect(history.locator('strong')).toHaveText(text);

    const account = await currentAccount(page);
    expect(account.company.slug).toBeTruthy();
    const { data: company } = await jsonFrom(await page.request.get(`/api/v1/public/companies/${account.company.slug}`));
    await page.goto(`/companies/${account.company.slug}`);
    await page.getByRole('tab', { name: 'About', exact: true }).click();
    const narrative = page.getByRole('tabpanel', { name: 'About', exact: true });
    await expect(narrative).toBeVisible();
    await expect(narrative.locator('.rich-text strong')).toHaveText([about, text]);
    await page.goto(`/jobs/${company.jobs[0].slug}`);
    await expect(page.getByTestId('company').locator('strong')).toHaveText(about);
});

test('the resume builder keeps formatting in saved content and its private preview', async ({ page }) => {
    const text = 'Built accessible hiring products.';
    await signIn(page, 'seeker', '/candidate/resumes');
    await page.getByRole('button', { name: 'Add resume' }).click();
    await page.getByRole('button', { name: 'Build a resume' }).click();
    await page.getByRole('textbox', { name: 'Resume title', exact: true }).fill('Rich text resume');
    await page.getByRole('textbox', { name: 'Full name', exact: true }).fill('Sam Seeker');
    await page.getByRole('button', { name: 'Experience and achievements', exact: true }).click();
    const summary = page.getByRole('textbox', { name: 'Professional summary' });
    await bold(page, summary, text);
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    const saved = responseFor(page, 'POST', '/api/v1/candidate/resumes');
    await page.getByRole('button', { name: 'Save resume' }).click();
    const { data } = await jsonFrom(await saved, 201);
    expect(data.versions[0].content.summary).toBe(text);
    const previewLink = page.getByRole('link', { name: 'Preview', exact: true })
        .and(page.locator(`[href="${data.versions[0].preview_url}"]`));
    const [preview] = await Promise.all([page.waitForEvent('popup'), previewLink.click()]);
    await expect(preview.locator('strong')).toHaveText(text);
    await preview.close();
});

test('an administrator can publish formatted terms that appear in registration', async ({ page, browser, baseURL }) => {
    const text = 'Read the terms before you continue.';
    await signIn(page, 'admin', '/admin/content');
    const main = page.getByRole('main');
    await main.getByText('Catalog filters', { exact: true }).click();
    await main.getByRole('textbox', { name: 'Slug', exact: true }).fill('terms');
    await main.getByRole('button', { name: 'Apply filters', exact: true }).click();
    const terms = main.getByRole('row').filter({ has: page.getByRole('cell', { name: 'terms', exact: true }) })
        .filter({ has: page.getByRole('cell', { name: 'English', exact: true }) });
    await terms.getByRole('button', { name: 'Edit', exact: true }).click();
    const editor = page.getByRole('dialog', { name: 'Public content' });
    await expect(editor).not.toHaveAttribute('aria-busy', 'true');
    await editor.getByRole('textbox', { name: 'Title' }).fill('Terms for browser verification');
    const body = editor.getByRole('textbox', { name: 'Content', exact: true });
    await body.press('ControlOrMeta+a');
    await body.press('Backspace');
    await expect(body).toHaveText('');
    await bold(page, page.getByRole('textbox', { name: 'Content', exact: true }), text);
    const saved = responseFor(page, 'PUT', '/api/v1/admin/content/terms/en/draft');
    await page.getByRole('button', { name: 'Save content' }).click();
    expect((await jsonFrom(await saved, 201)).data.body).toBe(text);
    for (const [label, action] of [['Request review', 'review'], ['Approve', 'approve']]) {
        const transition = responseFor(page, 'POST', `/api/v1/admin/content/terms/en/revisions/${action}`);
        await page.getByRole('button', { name: label, exact: true }).click();
        expect((await transition).status()).toBe(201);
    }
    await page.getByRole('button', { name: 'Publish', exact: true }).click();
    const publish = responseFor(page, 'POST', '/api/v1/admin/content/terms/en/revisions/publish');
    await page.getByRole('alertdialog').getByRole('button', { name: 'Publish', exact: true }).click();
    expect((await publish).status()).toBe(201);

    const guest = await browser.newContext({ baseURL });
    try {
        const registration = await guest.newPage();
        await registration.goto('/register/candidate');
        await registration.getByText('Terms for browser verification').click();
        await expect(registration.locator('.rich-text strong')).toHaveText(text);
    } finally {
        await guest.close();
    }
});

test('formatted admin reference descriptions reopen and notices appear in the intended account', async ({ page, browser, baseURL }) => {
    await signIn(page, 'admin', '/admin/references');
    await page.getByRole('button', { name: 'Add entry', exact: true }).click();
    const category = 'Workplace accessibility';
    await page.getByRole('textbox', { name: 'Name', exact: true }).fill(category);
    const description = page.getByRole('textbox', { name: 'Description', exact: true });
    await bold(page, description, 'Projects that remove barriers.');
    const saved = responseFor(page, 'POST', '/api/v1/admin/references/categories');
    await page.getByRole('button', { name: 'Save entry', exact: true }).click();
    await jsonFrom(await saved, 201);
    await page.getByRole('row').filter({ hasText: category }).getByRole('button', { name: 'Edit', exact: true }).click();
    await expect(description.locator('strong')).toHaveText('Projects that remove barriers.');

    const viewport = page.viewportSize();
    await page.setViewportSize({ width: 320, height: 800 });
    await page.goto('/admin/users');
    const filters = page.getByRole('form', { name: 'Filter records' });
    const search = filters.getByRole('searchbox', { name: 'Search', exact: true });
    const apply = filters.getByRole('button', { name: 'Apply filters', exact: true });
    await expect(search.locator('..')).toHaveCSS('height', '44px');
    await expect(apply).toHaveCSS('min-block-size', '44px');
    await expect(search).toHaveCSS('border-radius', await apply.evaluate((element) => getComputedStyle(element).borderRadius));
    await expect.poll(() => filters.evaluate((element) => element.scrollWidth <= element.clientWidth)).toBe(true);

    await expect(page.getByRole('list', { name: 'Users', exact: true })).toBeVisible();
    await page.setViewportSize({ width: 640, height: 800 });
    const table = page.getByRole('table', { name: 'Users', exact: true });
    await expect(table.getByRole('columnheader', { name: 'Email' })).toHaveCSS('overflow-wrap', 'normal');
    const scrollRegion = page.getByRole('region', { name: 'Users', exact: true });
    await expect(scrollRegion).toHaveAttribute('tabindex', '0');
    await scrollRegion.focus();
    await page.keyboard.press('ArrowRight');
    await expect.poll(() => scrollRegion.evaluate((element) => element.scrollLeft)).toBeGreaterThan(0);
    if (viewport) await page.setViewportSize(viewport);
    const notices = [
        { account: 'seeker', title: 'Candidate account update', text: 'Review your contact preferences.', path: '/candidate/notifications' },
        { account: 'employer', title: 'Employer account update', text: 'Review the latest workspace instructions.', path: '/employer/notifications' },
    ];
    for (const notice of notices) {
        const email = `${notice.account}@example.com`;
        await search.fill(email);
        await apply.click();
        const account = page.getByRole('row').filter({ has: page.getByRole('cell', { name: email, exact: true }) });
        await account.getByRole('button', { name: 'Open', exact: true }).click();
        const details = page.getByRole('dialog');
        await details.getByRole('combobox', { name: 'Action', exact: true }).selectOption('notify');
        await details.getByRole('textbox', { name: 'Title', exact: true }).fill(notice.title);
        await bold(page, page.getByRole('textbox', { name: 'Message', exact: true }), notice.text);
        const sent = page.waitForResponse(response => response.request().method() === 'PATCH' && /\/api\/v1\/admin\/users\/\d+$/.test(response.url()));
        await details.getByRole('button', { name: 'Apply action' }).click();
        await page.getByRole('alertdialog').getByRole('button', { name: 'Send notification', exact: true }).click();
        expect((await sent).ok()).toBe(true);
        await details.getByRole('button', { name: 'Close', exact: true }).click();

        const recipient = await browser.newContext({ baseURL });
        try {
            const inbox = await recipient.newPage();
            await signIn(inbox, notice.account, notice.path);
            await expect(inbox.locator('.rich-text strong').filter({ hasText: notice.text })).toBeVisible();
        } finally {
            await recipient.close();
        }
    }
});
