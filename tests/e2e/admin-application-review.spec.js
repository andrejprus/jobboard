import { expect, test } from '@playwright/test';
import { pdfDocument, sessionHeaders, signIn } from './helpers';

test('the administrator opens a fresh application record through the catalog modal', async ({ page, browser, baseURL }) => {
    const jobs = await page.request.get('/api/v1/public/jobs?q=Platform+Engineer+E2E');
    const { data: [job] } = await jobs.json();
    const letter = 'Private browser fixture letter.';
    const applicant = await browser.newPage({ baseURL });
    let application;
    try {
        await signIn(applicant, 'seeker', `/jobs/${job.slug}?action=apply`);
        const dialog = applicant.getByRole('dialog', { name: 'Apply for this job' });
        await dialog.locator('input[type="file"]').setInputFiles({
            name: 'admin-review-fixture.pdf', mimeType: 'application/pdf', buffer: pdfDocument(),
        });
        await dialog.getByRole('textbox', { name: 'Cover letter (optional)', exact: true }).fill(letter);
        await dialog.getByRole('checkbox', { name: 'I confirm that these details can be sent to this employer.' }).check();
        const submission = applicant.waitForResponse((response) =>
            response.request().method() === 'POST' && response.url().endsWith(`/api/v1/candidate/jobs/${job.id}/apply`));
        await dialog.getByRole('button', { name: 'Submit application' }).click();
        const submitted = await submission;
        expect(submitted.status()).toBe(201);
        ({ application } = await submitted.json());
        const denied = await applicant.request.get(`/api/v1/admin/applications/${application.id}`, { headers: sessionHeaders(applicant) });
        expect(denied.status()).toBe(403);
    } finally {
        await applicant.close();
    }

    await page.goto('/admin/applications');
    await expect(page).toHaveURL(/\/login\?redirect=/);
    await signIn(page, 'admin', '/admin/applications');

    const main = page.getByRole('main');
    await expect(main.getByRole('heading', { name: 'Applications', level: 1 })).toBeVisible();
    await expect(main.getByRole('combobox', { name: 'Status' })).toBeVisible();
    await main.getByRole('combobox', { name: 'Status' }).selectOption('pending');
    const filtered = page.waitForResponse((response) =>
        new URL(response.url()).pathname === '/api/v1/admin/applications' && new URL(response.url()).searchParams.get('status') === 'pending');
    await main.getByRole('button', { name: 'Apply filters' }).click();
    expect((await filtered).status()).toBe(200);
    const details = page.waitForResponse((response) =>
        response.request().method() === 'GET' && new URL(response.url()).pathname === `/api/v1/admin/applications/${application.id}`);
    const row = main.getByRole('row').filter({ hasText: job.title });
    await row.getByRole('button', { name: 'Open', exact: true }).click();

    const response = await details;
    expect(response.status()).toBe(200);
    expect(response.headers()['cache-control']).toContain('no-store');
    const { data } = await response.json();
    expect(data).not.toHaveProperty('cover_letter');
    expect(data).not.toHaveProperty('screening_answers');
    const modal = page.getByRole('dialog', { name: data.job });
    await expect(modal).toHaveAttribute('data-placement', 'center');
    await expect(modal.getByRole('heading', { name: 'Change history' })).toBeVisible();
    await expect(modal.getByText(letter)).toHaveCount(0);
    await modal.getByRole('button', { name: 'Close', exact: true }).click();
    await expect(modal).not.toBeVisible();
});

test('the admin opens user details in place and returns to a filtered list', async ({ page }, testInfo) => {
    await signIn(page, 'admin', '/admin/users');
    const table = page.getByTestId('data-table');
    const query = table.getByRole('searchbox', { name: 'Search', exact: true });
    const email = 'seeker@example.com';
    await query.fill(email);
    const applied = page.waitForResponse(response => new URL(response.url()).searchParams.get('search') === email);
    await table.getByRole('button', { name: 'Apply filters', exact: true }).click();
    expect((await applied).status()).toBe(200);
    const trigger = table.getByRole('row').filter({ hasText: email }).getByRole('button', { name: 'Open', exact: true });
    await expect(trigger).toHaveAttribute('aria-haspopup', 'dialog');
    await expect(page.locator('.site-footer')).toHaveCount(0);
    const url = page.url();
    const modal = page.getByRole('dialog', { name: 'Test Seeker' });
    const action = modal.getByRole('combobox', { name: 'Action', exact: true });
    const response = Promise.withResolvers();
    await page.route(/\/api\/v1\/admin\/users\/\d+$/, async route => {
        await response.promise;
        await route.continue();
    }, { times: 1 });
    try {
        await trigger.press('Enter');
        await expect(modal).toHaveAttribute('data-placement', 'center');
        await expect(modal.locator('[data-ui-loading]')).toBeVisible();
        await expect(action).toHaveCount(0);
    } finally {
        response.resolve();
    }
    await expect(action).toBeVisible();
    await expect(modal.getByText(email, { exact: true })).toBeVisible();
    await expect(modal.locator('[data-content-arrival]').first()).toHaveAttribute('data-content-arrival', /a|b/);
    await expect(modal.getByRole('button', { name: 'Close', exact: true })).toBeFocused();
    const measurements = () => modal.evaluate(element => {
        const rect = element.getBoundingClientRect();
        const body = element.querySelector('.ui-dialog-body');
        return {
            centered: Math.abs(rect.x + rect.width / 2 - document.documentElement.clientWidth / 2) <= 1
                && Math.abs(rect.y + rect.height / 2 - innerHeight / 2) <= 1,
            contained: body.scrollWidth <= body.clientWidth && rect.width < innerWidth && rect.height < innerHeight,
        };
    });
    expect(await measurements()).toEqual({ centered: true, contained: true });
    await page.screenshot({ path: testInfo.outputPath('user-details.png'), animations: 'disabled' });
    await page.keyboard.press('Escape');
    await expect(modal).toHaveCount(0);
    await expect(trigger).toBeFocused();
    await expect(query).toHaveValue(email);
    await trigger.click();
    await expect(action).toBeVisible();
    await page.setViewportSize({ width: 320, height: 640 });
    await action.selectOption('block');
    await expect(modal.getByRole('textbox', { name: 'Reason', exact: true })).toBeVisible();
    await modal.locator('.ui-dialog-body').evaluate(body => { body.scrollTop = body.scrollHeight; });
    await expect(modal.getByRole('button', { name: 'Close', exact: true })).toBeInViewport();
    expect(await measurements()).toEqual({ centered: true, contained: true });
    await page.screenshot({ path: testInfo.outputPath('user-details-mobile.png'), animations: 'disabled' });
    await modal.getByRole('button', { name: 'Close', exact: true }).click();
    await expect(modal).toHaveCount(0);
    await expect(page).toHaveURL(url);
    await expect(query).toHaveValue(email);
});
