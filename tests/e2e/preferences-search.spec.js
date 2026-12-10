import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { currentAccount, registerCandidate, signIn } from './helpers';

test('employer search finds the professional preferences saved by the applicant', async ({ page, browser, baseURL }) => {
    const candidateContext = await browser.newContext({ baseURL });
    try {
        const candidate = await candidateContext.newPage();
        await signIn(candidate, 'seeker', '/candidate/preferences');
        const account = await currentAccount(candidate);
        await candidate.getByLabel('Workplace types', { exact: true }).selectOption('hybrid');
        await candidate.getByLabel('Available from', { exact: true }).fill('2027-03-01');
        await candidate.getByRole('button', { name: 'Save preferences' }).click();
        await expect(candidate.getByText('Work preferences saved.')).toBeVisible();

        await signIn(page, 'employer', '/employer/candidate-search');
        await page.getByText('Advanced filters', { exact: true }).click();
        await page.getByLabel('Work format', { exact: true }).selectOption('hybrid');
        await page.getByLabel('Available by', { exact: true }).fill('2027-03-01');
        await page.getByRole('button', { name: 'Search Candidates', exact: true }).click();
        const result = page.getByTestId('candidate').filter({ hasText: account.name });
        await expect(result).toBeVisible();

        await page.getByLabel('Available by', { exact: true }).fill('2027-02-28');
        await page.getByRole('button', { name: 'Search Candidates', exact: true }).click();
        await expect(result).toHaveCount(0);
    } finally {
        await candidateContext.close();
    }
});

test('work preferences save from a phone and pause or resume recommendations', { tag: '@candidate-work-preferences' }, async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await registerCandidate(page, 'work-preferences@example.test');
    await page.goto('/candidate/preferences');
    const main = page.getByRole('main');
    const save = main.getByRole('button', { name: 'Save preferences' });
    await expect(save).toBeDisabled();
    const accessibility = await new AxeBuilder({ page }).include('main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(accessibility.violations).toEqual([]);

    await main.getByLabel('Desired job title').fill('Platform Engineer');
    await main.getByLabel('Workplace types', { exact: true }).selectOption('hybrid');
    await main.getByLabel('Minimum', { exact: true }).fill('2500,01');
    await main.getByLabel('Currency', { exact: true }).selectOption('EUR');
    await main.getByLabel('Pay period', { exact: true }).selectOption('monthly');
    await main.getByLabel('Job search status', { exact: true }).selectOption('open_to_offers');
    await save.click();
    await expect(main.getByRole('status')).toContainText('Work preferences saved.');
    await page.reload();
    await expect(main.getByLabel('Minimum', { exact: true })).toHaveValue('2500.01');
    await expect(main.getByLabel('Job search status', { exact: true })).toHaveValue('open_to_offers');

    await main.getByRole('link', { name: 'View recommendations' }).click();
    await expect(main.getByRole('link', { name: 'Platform Engineer E2E', exact: true })).toBeVisible();
    await page.goto('/candidate/preferences');
    await main.getByLabel('Job search status', { exact: true }).selectOption('temporarily_unavailable');
    await save.click();
    await expect(main.getByRole('status')).toContainText('Work preferences saved.');
    await main.getByRole('link', { name: 'View recommendations' }).click();
    await expect(main.getByText('No jobs to show', { exact: true })).toBeVisible();
    await page.goto('/candidate/preferences');
    await main.getByLabel('Job search status', { exact: true }).selectOption('active_search');
    await save.click();
    await expect(main.getByRole('status')).toContainText('Work preferences saved.');
    await main.getByRole('link', { name: 'View recommendations' }).click();
    await expect(main.getByRole('link', { name: 'Platform Engineer E2E', exact: true })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(390);
});
