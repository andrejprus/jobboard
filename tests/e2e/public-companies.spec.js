import { expect, test } from '@playwright/test';
import { signIn } from './helpers';
import { anonymousJob, publishFixtureVacancy } from './employer-helpers';

test('company vacancies use bounded pages and keep the selected page on reload', async ({ page, browser, request, baseURL }) => {
    await signIn(page, 'employer', '/employer');
    for (let number = 1; number <= 11; number++) {
        await publishFixtureVacancy(page, `Company Listing Page Fixture ${number}`);
    }

    const job = await anonymousJob(request, 'Company Listing Page Fixture 11');
    const visitor = await browser.newContext({ baseURL, viewport: { width: 390, height: 844 } });
    try {
        const profile = await visitor.newPage();
        await profile.goto(`/companies/${job.company.slug}`);
        const vacancies = profile.locator('section').filter({ has: profile.getByRole('heading', { name: 'Open vacancies' }) });
        await expect(vacancies.getByRole('heading', { level: 3 })).toHaveCount(10);
        await expect(vacancies.getByRole('heading', { name: 'Company Listing Page Fixture 11' })).toBeVisible();
        const pagination = vacancies.getByRole('navigation', { name: 'Company vacancy pages' });
        await pagination.getByRole('button', { name: 'Next', exact: true }).click();
        await expect(profile).toHaveURL(/\?page=2$/);
        await expect(vacancies.getByRole('heading', { name: 'Company Listing Page Fixture 1', exact: true })).toBeVisible();
        await expect(vacancies.getByRole('heading', { name: 'Company Listing Page Fixture 11' })).toHaveCount(0);

        await profile.reload();
        await expect(pagination.getByRole('button', { name: 'Page 2', exact: true })).toHaveAttribute('aria-current', 'page');
        await pagination.getByRole('button', { name: 'Previous', exact: true }).click();
        await expect(vacancies.getByRole('heading', { name: 'Company Listing Page Fixture 11' })).toBeVisible();
    } finally {
        await visitor.close();
    }
});
