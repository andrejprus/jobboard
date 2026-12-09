import { expect, test } from '@playwright/test';
import { currentAccount, signIn } from './helpers';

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
        await page.getByLabel('Work format', { exact: true }).fill('hybrid');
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
