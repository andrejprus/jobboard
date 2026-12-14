import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { chooseCountry, currentAccount, registerCandidate, signIn, horizontalOverflow } from './helpers';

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
    const currency = main.getByRole('combobox', { name: 'Currency', exact: true });
    const euro = await currency.locator('option[value="EUR"]').innerText();
    await currency.click();
    const search = main.locator('.form-select-search').getByRole('combobox');
    await search.fill(euro);
    await main.locator('.form-select-search').getByRole('option', { name: euro, exact: true }).click();
    await expect(currency).toHaveValue('EUR');
    await expect(main.getByLabel('Minimum', { exact: true })).toHaveValue('2500,01');
    await expect(main.getByLabel('Minimum', { exact: true })).toHaveAccessibleDescription('EUR');
    await main.getByLabel('Pay period', { exact: true }).selectOption('monthly');
    await main.getByLabel('Job search status', { exact: true }).selectOption('open_to_offers');
    await save.click();
    await expect(main.getByRole('status').filter({ hasText: 'Work preferences saved.' })).toBeVisible();
    await page.reload();
    await expect(main.getByLabel('Minimum', { exact: true })).toHaveValue('2500.01');
    await expect(main.getByLabel('Job search status', { exact: true })).toHaveValue('open_to_offers');

    await main.getByRole('link', { name: 'View recommendations' }).click();
    await expect(main.getByRole('link', { name: 'Platform Engineer E2E', exact: true })).toBeVisible();
    await page.goto('/candidate/preferences');
    await main.getByLabel('Job search status', { exact: true }).selectOption('temporarily_unavailable');
    await save.click();
    await expect(main.getByRole('status').filter({ hasText: 'Work preferences saved.' })).toBeVisible();
    await main.getByRole('link', { name: 'View recommendations' }).click();
    await expect(main.getByText('No jobs to show', { exact: true })).toBeVisible();
    await page.goto('/candidate/preferences');
    await main.getByLabel('Job search status', { exact: true }).selectOption('active_search');
    await save.click();
    await expect(main.getByRole('status').filter({ hasText: 'Work preferences saved.' })).toBeVisible();
    await main.getByRole('link', { name: 'View recommendations' }).click();
    await expect(main.getByRole('link', { name: 'Platform Engineer E2E', exact: true })).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);
});

test('input actions clear and save the dependent coordinates together', async ({ browserName, page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await registerCandidate(page, `preference-coordinates-${browserName}@example.test`);
    await page.goto('/candidate/preferences');
    const main = page.getByRole('main');
    const openCoordinates = () => main.getByText('Search point for distance', { exact: true }).click();
    const latitude = main.getByLabel('Approximate latitude', { exact: true });
    const longitude = main.getByLabel('Approximate longitude', { exact: true });
    const clear = main.getByRole('button', { name: 'Clear location', exact: true });
    const save = main.getByRole('button', { name: 'Save preferences' });
    await openCoordinates();
    await expect(clear).toHaveCount(0);
    await latitude.fill('54.687');
    await longitude.fill('25.28');
    await save.click();
    await expect(main.getByRole('status').filter({ hasText: 'Work preferences saved.' })).toBeVisible();
    await clear.press('Space');
    await expect(latitude).toHaveValue('');
    await expect(longitude).toHaveValue('');
    await expect(longitude).toBeFocused();
    await expect(save).toBeEnabled();
    await save.click();
    await expect(main.getByRole('status').filter({ hasText: 'Work preferences saved.' })).toBeVisible();
    await page.reload();
    await openCoordinates();
    await expect(latitude).toHaveValue('');
    await expect(longitude).toHaveValue('');
    await expect(clear).toHaveCount(0);
});

test('location preference chips remove only the selected branch and save through the form', async ({ browserName, page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await registerCandidate(page, `preference-location-${browserName}@example.test`);
    await page.goto('/candidate/preferences');
    const main = page.getByRole('main');
    const save = main.getByRole('button', { name: 'Save preferences' });
    const add = main.getByRole('button', { name: 'Add location preference' });
    const selectCity = async (name) => {
        await main.getByRole('combobox', { name: 'City', exact: true }).fill(name);
        await main.getByRole('listbox', { name: 'City', exact: true }).getByRole('option', { name: name + ' City', exact: true }).click();
    };

    await chooseCountry(page, 'Country', 'Lithuania');
    await chooseCountry(page, 'Region', 'Vilnius County');
    await selectCity('Vilnius');
    await add.click();
    await chooseCountry(page, 'Country', 'Lithuania');
    await chooseCountry(page, 'Region', 'Šiauliai County');
    await selectCity('Šiauliai');
    await add.click();

    const removeVilnius = main.getByRole('button', { name: 'Remove Vilnius County', exact: true });
    await expect(removeVilnius).toHaveAttribute('type', 'button');
    await removeVilnius.press('Space');
    await expect(main.getByRole('button', { name: /^Remove Vilnius(?: City)?$/u })).toHaveCount(0);
    await expect(main.getByRole('button', { name: 'Remove Šiauliai County', exact: true })).toBeVisible();
    await expect(main.getByRole('combobox', { name: 'Country', exact: true })).toBeFocused();
    await expect(main.getByRole('button', { name: 'Remove Lithuania', exact: true })).toBeVisible();
    await expect(save).toBeEnabled();
    await save.click();
    await expect(main.getByRole('status').filter({ hasText: 'Work preferences saved.' })).toBeVisible();
    await page.reload();
    await expect(main.getByRole('button', { name: /^Remove Šiauliai(?: City)?$/u })).toBeVisible();
    await expect(removeVilnius).toHaveCount(0);
    await main.getByRole('button', { name: 'Remove Lithuania', exact: true }).press('Enter');
    await expect(main.getByRole('list', { name: 'Regions', exact: true })).toHaveCount(0);
    await expect(main.getByRole('list', { name: 'Settlements', exact: true })).toHaveCount(0);
    await save.click();
    await expect(main.getByRole('status').filter({ hasText: 'Work preferences saved.' })).toBeVisible();
    await page.reload();
    await expect(main.getByRole('combobox', { name: 'Country', exact: true })).toBeVisible();
    await expect(main.getByRole('list', { name: 'Countries', exact: true })).toHaveCount(0);
    expect(await horizontalOverflow(page)).toBe(0);
});
