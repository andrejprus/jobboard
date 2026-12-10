import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { currentAccount, registerCandidate, sessionHeaders, signIn } from './helpers';
import { jsonFrom, publishFixtureVacancy, responseFor } from './employer-helpers';

async function write(page, method, path, data, status = 200) {
    const { value: csrf } = (await page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');
    return jsonFrom(await page.request.fetch(path, {
        method, data, headers: { ...sessionHeaders(page), 'X-XSRF-TOKEN': decodeURIComponent(csrf) },
    }), status);
}

test('recruiter searches, previews, saves, compares, invites and messages visible candidates', async ({ page, browser, baseURL }) => {
    const seekerContext = await browser.newContext({ baseURL });
    const colleagueContext = await browser.newContext({ baseURL });
    try {
        const seeker = await seekerContext.newPage();
        await signIn(seeker, 'seeker', '/candidate');
        const account = await currentAccount(seeker);
        await write(seeker, 'PATCH', '/api/v1/candidate/profile', { headline: 'Geospatial Platform Engineer' });

        const colleague = await colleagueContext.newPage();
        await registerCandidate(colleague, 'search-colleague@example.test');
        const second = await currentAccount(colleague);
        await write(colleague, 'PATCH', '/api/v1/candidate/profile', { headline: 'Geospatial Product Engineer' });

        await page.setViewportSize({ width: 1440, height: 900 });
        await signIn(page, 'employer', '/employer/candidate-search');
        await publishFixtureVacancy(page, 'Geospatial Analyst E2E');
        await write(page, 'POST', '/api/v1/employer/candidate-lists', { name: 'Geospatial team' }, 201);
        const main = page.getByRole('main');
        const filters = main.getByRole('complementary', { name: 'Search filters' });
        await expect(filters).toBeVisible();
        await filters.getByText('Advanced filters', { exact: true }).click();
        await filters.getByLabel('Professional headline', { exact: true }).fill('Geospatial');
        await filters.getByRole('button', { name: 'Apply filters', exact: true }).click();

        const card = main.getByTestId('candidate').filter({ has: page.getByRole('link', { name: account.name, exact: true }) });
        const other = main.getByTestId('candidate').filter({ has: page.getByRole('link', { name: second.name, exact: true }) });
        await expect(card).toContainText('Geospatial Platform Engineer');
        await expect(other).toContainText('Geospatial Product Engineer');
        await expect(card.getByText(account.email, { exact: true })).toHaveCount(0);

        await card.getByRole('button', { name: 'Save candidate', exact: true }).click();
        await expect(card.getByRole('button', { name: 'Save candidate', exact: true })).toHaveAttribute('aria-pressed', 'true');
        await card.getByRole('checkbox').check();
        await other.getByRole('checkbox').check();
        await main.getByRole('button', { name: 'Compare profiles' }).click();
        const comparison = page.getByRole('dialog', { name: 'Compare profiles' });
        await expect(comparison.getByText('Geospatial Platform Engineer')).toBeVisible();
        await expect(comparison.getByText('Geospatial Product Engineer')).toBeVisible();
        await comparison.press('Escape');

        const quick = card.getByRole('button', { name: 'Quick preview' });
        await quick.press('Enter');
        const drawer = page.getByRole('dialog', { name: account.name });
        await expect(drawer.getByRole('link', { name: 'Open full profile' })).toBeVisible();
        await expect(drawer.getByText(account.email, { exact: true })).toHaveCount(0);
        await drawer.getByRole('button', { name: 'Add to a list' }).click();
        const lists = page.getByRole('dialog', { name: 'Add to a list' });
        await lists.getByRole('button', { name: 'Geospatial team' }).click();
        await expect(main.getByText('Candidates added to the list.')).toBeVisible();

        await page.setViewportSize({ width: 390, height: 844 });
        await quick.click();
        await expect(drawer.getByText('Geospatial Platform Engineer')).toBeVisible();
        const audit = await new AxeBuilder({ page }).include('dialog')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        expect(audit.violations).toEqual([]);

        await drawer.getByRole('button', { name: 'Invite to apply' }).click();
        const vacancy = drawer.getByRole('combobox', { name: 'Open vacancy', exact: true });
        await vacancy.selectOption({ label: 'Geospatial Analyst E2E' });
        await drawer.getByRole('button', { name: 'Send invitation' }).click();
        await expect(drawer.getByText('Invitation sent.')).toBeVisible();
        await drawer.press('Escape');
        await expect(quick).toBeFocused();
        expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(390);

        await main.getByLabel('Search mode').selectOption('boolean');
        const query = main.getByLabel(/Keywords \(Boolean Search\)/i);
        await main.getByRole('button', { name: 'Use example' }).click();
        await expect(query).toBeFocused();
        await query.fill('Geospatial AND');
        const invalid = responseFor(page, 'GET', '/api/v1/employer/candidate-search');
        await main.getByRole('button', { name: 'Search Candidates', exact: true }).click();
        expect((await invalid).status()).toBe(422);
        await expect(query).toHaveAttribute('aria-invalid', 'true');
        await expect(query).toHaveValue('Geospatial AND');
        await query.fill('Geospatial AND NOT "Product Engineer"');
        await main.getByRole('button', { name: 'Search Candidates', exact: true }).click();
        await expect(other).toHaveCount(0);
        await expect(card).toBeVisible();

        await quick.click();
        await drawer.getByRole('button', { name: 'Send Message' }).click();
        await drawer.getByLabel('Write a message').fill('Would you like to discuss our geospatial platform?');
        await drawer.getByRole('button', { name: 'Send', exact: true }).click();
        await expect(page).toHaveURL(/\/employer\/messages\?.*\bid=\d+/);
        await expect(page.getByText('Would you like to discuss our geospatial platform?', { exact: true })).toBeVisible();
    } finally {
        await seekerContext.close();
        await colleagueContext.close();
    }
});
