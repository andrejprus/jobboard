import { expect, test } from '@playwright/test';
import { horizontalOverflow, signIn } from './helpers';
import { anonymousJob, audienceGet, jsonFrom, publishFixtureVacancy, responseFor } from './employer-helpers';

async function categoryOnly(page, name) {
    const trigger = page.getByRole('main').locator(`button[data-picker-control][name="${name}"]`);
    const dialog = page.getByRole('dialog').filter({ has: page.getByTestId('occupation-filter-dialog') });
    const first = dialog.getByRole('checkbox').first();
    await expect(trigger).toBeEnabled();
    await trigger.press('Enter');
    await expect(dialog.getByRole('searchbox')).toBeFocused();
    await first.press('Space');
    await expect(first).toBeChecked();
    await expect(dialog.locator('button[aria-expanded]')).toHaveCount(0);
    const id = await first.getAttribute('data-occupation-id');
    expect(Number(id)).toBeGreaterThan(0);
    expect(await horizontalOverflow(page)).toBe(0);
    await dialog.getByTestId('occupation-filter-apply').press('Enter');
    await expect(trigger).toBeFocused();
    await expect(trigger).toHaveJSProperty('value', id);
    await trigger.click();
    await expect(first).toBeChecked();
    await dialog.getByTestId('occupation-filter-clear').click();
    await expect(first).not.toBeChecked();
    await page.keyboard.press('Escape');
    await expect(trigger).toBeFocused();
    await expect(trigger).toHaveJSProperty('value', id);
    return Number(id);
}

test('overview and analytics send the category ID after applying the statistics form', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 812 });
    await signIn(page, 'admin', '/admin');
    for (const path of ['/admin', '/admin/analytics']) {
        if (path === '/admin/analytics') await page.goto(path);
        const category = await categoryOnly(page, 'category');
        const loaded = responseFor(page, 'GET', '/api/v1/admin/dashboard');
        await page.locator('form:has([name="category"]) button[type="submit"]').click();
        const response = await loaded;
        expect(new URL(response.url()).searchParams.get('category')).toBe(String(category));
        expect(response.status()).toBe(200);
    }
});

test('an employer can save the profession category of a scorecard template', async ({ page, browser, baseURL, request }) => {
    const vacancy = 'Interview template picker vacancy';
    const template = 'Category-specific interview';
    await signIn(page, 'employer', '/employer/pipeline');
    await publishFixtureVacancy(page, vacancy);
    const job = await anonymousJob(request, vacancy);
    const seeker = await browser.newPage({ baseURL });
    try {
        await signIn(seeker, 'seeker', `/jobs/${job.slug}?action=apply`);
        const sent = responseFor(seeker, 'POST', `/api/v1/candidate/jobs/${job.id}/apply`);
        await seeker.getByRole('checkbox', { name: 'I confirm that these details can be sent to this employer.' }).check();
        await seeker.getByRole('button', { name: 'Submit application' }).click();
        const { application } = await jsonFrom(await sent, 201);
        await page.goto(`/employer/applications/${application.id}`);
    } finally {
        await seeker.close();
    }
    const main = page.getByRole('main');
    await main.getByRole('button', { name: 'Add template' }).click();
    await main.getByLabel(/^Template name/).fill(template);
    await main.getByLabel(/^Criteria/).fill('Technical experience');
    const category = await categoryOnly(page, 'category_id');
    const path = '/api/v1/employer/scorecards/templates';
    const added = responseFor(page, 'POST', path);
    await main.getByRole('button', { name: 'Save template' }).click();
    const response = await added;
    await jsonFrom(response, 201);
    expect(response.request().postDataJSON().category_id).toBe(category);
    const { data } = await jsonFrom(await audienceGet(page, path));
    expect(data).toContainEqual(expect.objectContaining({ name: template, category_id: category }));
});
