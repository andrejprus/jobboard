import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { currentAccount, expectPageReadyForContrast, signIn } from './helpers';
import { jsonFrom, publishFixtureVacancy, responseFor } from './employer-helpers';
import { matchesPage } from './page-address';

test('employer searches, reviews, assigns and pauses vacancies in the management page @job-management', async ({ page }) => {
    await signIn(page, 'employer', '/employer/jobs');
    const actor = await currentAccount(page);
    const first = await publishFixtureVacancy(page, 'Operations E2E Alpha');
    await publishFixtureVacancy(page, 'Operations E2E Beta');
    await page.goto('/employer/jobs');

    const main = page.getByRole('main');
    await main.getByRole('combobox', { name: 'Search', exact: true }).fill('Operations E2E');
    await main.getByRole('button', { name: 'Apply filters', exact: true }).click();
    await expect(page.getByTestId('data-row')).toHaveCount(2);
    await main.getByLabel('Sort by', { exact: true }).selectOption('title');
    await main.getByRole('button', { name: 'Reverse sort order' }).click();
    await expect(page.getByTestId('data-row').first().getByRole('link', { name: 'Operations E2E Alpha' })).toBeVisible();
    await expect(main.getByRole('button', { name: 'Actions for Operations E2E Alpha' })).toHaveCSS('overflow-wrap', 'normal');

    await main.getByRole('button', { name: 'Cards', exact: true }).click();
    await expect(page.getByTestId('job-management-card')).toHaveCount(2);
    const refreshed = page.waitForResponse(response => {
        const url = new URL(response.url());
        return response.request().method() === 'GET'
            && url.pathname === '/api/v1/employer/jobs'
            && url.searchParams.get('view') === 'management'
            && url.searchParams.get('search') === 'Operations E2E';
    });
    await main.getByRole('button', { name: 'Refresh', exact: true }).click();
    expect((await refreshed).ok()).toBe(true);
    await expect(page.getByTestId('job-management-card')).toHaveCount(2);
    await page.setViewportSize({ width: 390, height: 844 });
    await expectPageReadyForContrast(page);
    const violations = await new AxeBuilder({ page }).include('main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(violations.violations).toEqual([]);

    const menu = () => main.getByRole('button', { name: 'Actions for Operations E2E Alpha' }).click();
    const modal = page.getByRole('dialog');
    await menu();
    await expect(modal.getByRole('button', { name: 'Publish vacancy', exact: true })).toHaveCount(0);
    await modal.getByRole('button', { name: 'Vacancy preview', exact: true }).click();
    await expect(modal.getByRole('heading', { name: 'Vacancy preview', exact: true })).toBeVisible();
    await expect(modal.locator('.rich-text')).toBeVisible();
    await modal.getByRole('button', { name: 'Close', exact: true }).click();

    await menu();
    await modal.getByRole('button', { name: 'Assign recruiter', exact: true }).click();
    await modal.getByRole('combobox', { name: 'Responsible recruiter' }).selectOption(String(actor.id));
    const assigned = responseFor(page, 'PATCH', `/api/v1/employer/jobs/${first.id}/recruitment`);
    await modal.getByRole('button', { name: 'Assign recruiter', exact: true }).click();
    expect((await jsonFrom(await assigned)).data.assigned_to).toBe(actor.id);

    await menu();
    await modal.getByRole('button', { name: 'Applications', exact: true }).click();
    await expect(page).toHaveURL(`/employer/candidates/_/job_id/${first.id}`);
    await expect(page.getByRole('combobox', { name: 'Vacancy', exact: true })).toHaveValue(String(first.id));
    await page.goBack();

    await menu();
    await modal.getByRole('button', { name: 'Analytics', exact: true }).click();
    await expect(page).toHaveURL(`/employer/analytics/_/job_id/${first.id}`);
    await expect(page.getByRole('combobox', { name: 'Vacancy', exact: true })).toHaveValue(String(first.id));
    await page.goBack();

    await main.getByRole('checkbox', { name: 'Select vacancies on this page', exact: true }).check();
    await main.getByLabel('Bulk action', { exact: true }).selectOption('pause');
    await main.getByRole('button', { name: 'Apply action', exact: true }).click();
    const bulk = responseFor(page, 'POST', '/api/v1/employer/jobs/bulk-actions');
    await modal.getByRole('button', { name: 'Apply action', exact: true }).click();
    expect((await jsonFrom(await bulk)).data.updated_count).toBe(2);
    await expect(main.getByText('Vacancies processed: 2', { exact: true })).toBeVisible();
    await expect(main.getByTestId('status-badge').filter({ hasText: 'Paused' })).toHaveCount(2);

    await menu();
    await modal.getByRole('button', { name: 'Publish vacancy', exact: true }).click();
    await expect(page).toHaveURL(new RegExp(`/employer/jobs/${first.id}/edit/_/intent/publish`));
    const republished = responseFor(page, 'POST', '/api/v1/employer/job-form/drafts');
    await page.getByRole('button', { name: 'Publish vacancy', exact: true }).click();
    const { data: publicationDraft } = await jsonFrom(await republished, 201);
    await expect(page).toHaveURL(matchesPage((url) => url.pathname === `/employer/jobs/${first.id}` && url.searchParams.get('company_id') === String(publicationDraft.company_id)));
    await expect(page.getByRole('heading', { name: 'Operations E2E Alpha', exact: true })).toBeVisible();

    await page.goto('/employer/jobs?search=Operations%20E2E&per_page=1&sort=title&direction=asc');
    await main.getByRole('button', { name: 'Cards', exact: true }).click();
    const pagination = main.getByRole('navigation', { name: 'Pagination' });
    const previous = pagination.getByRole('button', { name: 'Previous', exact: true });
    const next = pagination.getByRole('button', { name: 'Next', exact: true });
    await expect(main.getByTestId('job-management-card')).toContainText('Operations E2E Alpha');
    await expect(previous).toBeDisabled();
    await expect(next).toHaveCSS('min-height', '44px');
    await next.press('Enter');
    await expect(page).toHaveURL(/\/page\/2(?:\/|$)/);
    await expect(main.getByTestId('job-management-card')).toContainText('Operations E2E Beta');
    await expect(next).toBeDisabled();
    await previous.press('Enter');
    await expect(main.getByTestId('job-management-card')).toContainText('Operations E2E Alpha');

    await menu();
    await modal.getByText('Close', { exact: true }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Close', exact: true }).click();
    await expect(main.getByTestId('status-badge').filter({ hasText: 'Closed' })).toBeVisible();

    await menu();
    await modal.getByRole('button', { name: 'Archive', exact: true }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Archive', exact: true }).click();
    await expect(main.getByTestId('status-badge').filter({ hasText: 'Archived' })).toBeVisible();
    await main.getByRole('link', { name: 'Operations E2E Alpha', exact: true }).click();
    await expect(main.getByRole('heading', { name: 'Operations E2E Alpha', exact: true })).toBeVisible();
    await expect(main.getByRole('link', { name: 'Edit vacancy', exact: true })).toHaveCount(0);
    await expect(main.getByRole('combobox', { name: 'Action', exact: true }).locator('option[value="copy"]')).toHaveCount(1);
});
