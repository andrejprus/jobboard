import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { currentAccount, signIn } from './helpers';
import { audienceGet, jsonFrom, responseFor } from './employer-helpers';

test('employer uses scoped hiring metrics, saves a search and favorites a candidate', { tag: '@employer-dashboard' }, async ({ page, browser, baseURL }) => {
    await signIn(page, 'employer', '/employer');
    const main = page.getByRole('main');
    const owner = await currentAccount(page);
    const companyId = owner.company.id;
    const { data: dashboard } = await jsonFrom(await audienceGet(page, `/api/v1/employer/dashboard?company_id=${companyId}`));

    await expect(main.getByRole('heading', { name: 'Hiring dashboard' })).toBeVisible();
    const active = main.getByRole('link', { name: 'Active vacancies', exact: true });
    await expect(active).toHaveAttribute('href', '/employer/jobs?lifecycle=active');
    await expect(active.getByTestId('stat-value')).toHaveText(String(dashboard.vacancies.active));
    await expect(main.getByRole('heading', { name: 'Recent team activity' })).toBeVisible();

    const seekerContext = await browser.newContext({ baseURL });
    try {
        const seekerPage = await seekerContext.newPage();
        await signIn(seekerPage, 'seeker', '/candidate');
        const candidate = await currentAccount(seekerPage);
        const context = `company_id=${companyId}`;
        await page.goto(`/employer/candidates/${candidate.id}?${context}`);
        const favorite = main.getByRole('button', { name: 'Save candidate', exact: true });
        await expect(favorite).toHaveAttribute('aria-pressed', 'false');
        await favorite.click();
        await expect(favorite).toHaveAttribute('aria-pressed', 'true');
        await page.goto(`/employer/favorite-candidates?${context}`);
        await expect(main.getByRole('link', { name: candidate.name, exact: true })).toBeVisible();
        await main.getByRole('button', { name: `Remove ${candidate.name}`, exact: true }).click();
        await expect(main.getByText('No favorite candidates in this company.')).toBeVisible();

        await page.goto(`/employer/candidate-search?${context}`);
        await main.getByLabel('Search mode').selectOption('boolean');
        const keywords = main.getByLabel(/Keywords \(Boolean Search\)/i);
        const searchName = main.getByLabel('Search name');
        const saveSearch = main.getByRole('button', { name: 'Save search', exact: true });
        await keywords.fill('PHP AND');
        await searchName.fill('Candidates to contact');
        const rejected = responseFor(page, 'POST', '/api/v1/employer/saved-searches');
        await saveSearch.click();
        const { errors } = await jsonFrom(await rejected, 422);
        await expect(keywords).toHaveAttribute('aria-invalid', 'true');
        await expect(main.locator('#keywords-error')).toHaveText(errors['filters.search'][0]);
        await expect(keywords).toHaveValue('PHP AND');
        await expect(searchName).toHaveValue('Candidates to contact');

        await keywords.fill(candidate.name);
        const saved = responseFor(page, 'POST', '/api/v1/employer/saved-searches');
        await saveSearch.click();
        const { data: record } = await jsonFrom(await saved, 201);
        await page.goto(`/employer/saved-searches?${context}`);
        await main.getByRole('link', { name: record.name, exact: true }).click();
        await expect(main.getByLabel(/Keywords \(Boolean Search\)/i)).toHaveValue(candidate.name);
        await expect(main.getByRole('link', { name: candidate.name, exact: true })).toBeVisible();
        await page.goto(`/employer/saved-searches?${context}`);
        await main.getByRole('button', { name: `Remove ${record.name}`, exact: true }).click();
        await page.getByRole('alertdialog').getByRole('button', { name: 'Remove', exact: true }).click();
        await expect(main.getByText('No saved searches in this company.')).toBeVisible();

        await page.setViewportSize({ width: 390, height: 844 });
        await page.goto(`/employer?${context}`);
        await expect(main.getByRole('heading', { name: 'Hiring dashboard' })).toBeVisible();
        await expect(main.getByRole('link', { name: /Overdue tasks/ })).toHaveAttribute('href', `/employer/tasks?${context}`);
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(390);
        const audit = await new AxeBuilder({ page }).include('main')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        expect(audit.violations).toEqual([]);

        await page.goto(`/employer/calendar?${context}`);
        const month = main.getByRole('grid');
        await expect(month).toBeVisible();
        await main.getByRole('button', { name: 'Next month' }).click();
        await expect(main.getByLabel('From')).not.toHaveValue('');
        await page.goto(`/employer/offers?${context}`);
        await expect(main.getByRole('heading', { name: 'Job offers' })).toBeVisible();
        await page.goto(`/employer/recommended-candidates?${context}`);
        const match = main.getByRole('link', { name: 'Candidate matches', exact: true }).first();
        await expect(match).toBeVisible();
        await match.click();
        await expect(page).toHaveURL(new RegExp(`/employer/jobs/\\d+/matches\\?${context}$`));
    } finally {
        await seekerContext.close();
    }
});
