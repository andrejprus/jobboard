import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { currentAccount, flagAssetPattern, registerCandidate, sessionHeaders, signIn, horizontalOverflow, waitForContentArrival } from './helpers';
import { jsonFrom, publishFixtureVacancy, responseFor } from './employer-helpers';
import { matchesPage } from './page-address';

async function write(page, method, path, data, status = 200) {
    const { value: csrf } = (await page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');
    return jsonFrom(await page.request.fetch(path, {
        method, data, headers: { ...sessionHeaders(page), 'X-XSRF-TOKEN': decodeURIComponent(csrf) },
    }), status);
}

test('recruiter searches, previews, saves, compares, invites and messages visible candidates', async ({ page, browser, baseURL }, testInfo) => {
    const seekerContext = await browser.newContext({ baseURL });
    const colleagueContext = await browser.newContext({ baseURL });
    try {
        const seeker = await seekerContext.newPage();
        await signIn(seeker, 'seeker', '/candidate');
        const account = await currentAccount(seeker);
        await write(seeker, 'PATCH', '/api/v1/candidate/profile', { headline: 'Geospatial Platform Engineer', country_code: 'LT' });

        const colleague = await colleagueContext.newPage();
        await registerCandidate(colleague, 'search-colleague@example.test');
        const second = await currentAccount(colleague);
        await write(colleague, 'PATCH', '/api/v1/candidate/profile', { headline: 'Geospatial Product Engineer' });

        await page.setViewportSize({ width: 3440, height: 1440 });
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
        await expect(card.locator('img.ui-country-flag')).toHaveAttribute('src', flagAssetPattern('lt'));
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
        const searchRequests = [];
        const profileRequests = [];
        page.on('request', (request) => {
            const url = new URL(request.url());
            if (url.pathname === '/api/v1/employer/candidate-search') searchRequests.push(url);
            if (url.pathname === '/api/v1/employer/candidates/' + account.id) profileRequests.push(url);
        });
        await quick.press('Enter');
        const preview = main.getByRole('complementary', { name: account.name });
        await expect(preview.getByRole('heading', { name: account.name })).toBeFocused();
        await expect(preview.locator('img.ui-country-flag')).toHaveAttribute('src', flagAssetPattern('lt'));
        await expect(preview.getByRole('link', { name: 'Open full profile' })).toBeVisible();
        await expect(preview.getByText(account.email, { exact: true })).toHaveCount(0);
        await expect(quick).toHaveAttribute('aria-pressed', 'true');
        const columns = await Promise.all([filters, main.getByRole('region', { name: 'Candidate results' }), preview]
            .map((region) => region.boundingBox()));
        expect(columns[1].x).toBeGreaterThan(columns[0].x + columns[0].width);
        expect(columns[2].x).toBeGreaterThan(columns[1].x + columns[1].width);
        expect(await horizontalOverflow(page)).toBe(0);
        await waitForContentArrival(page);
        const desktopAudit = await new AxeBuilder({ page }).include('.candidate-search-preview')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        expect(desktopAudit.violations).toEqual([]);
        await page.screenshot({ path: testInfo.outputPath('candidate-preview-inline-3440.png'), animations: 'disabled' });

        const drawer = page.getByRole('dialog', { name: account.name });
        await page.setViewportSize({ width: 1440, height: 900 });
        await expect(drawer).toHaveAttribute('data-placement', 'center');
        await expect(drawer.getByRole('heading', { name: account.name })).toBeVisible();
        await page.setViewportSize({ width: 320, height: 800 });
        await expect(drawer.getByRole('heading', { name: account.name })).toBeFocused();
        await expect(drawer.getByText('Geospatial Platform Engineer')).toBeVisible();
        await expect(drawer.getByText(account.email, { exact: true })).toHaveCount(0);
        expect(await horizontalOverflow(page)).toBe(0);
        await page.screenshot({ path: testInfo.outputPath('candidate-preview-drawer-320.png'), animations: 'disabled' });

        await page.setViewportSize({ width: 3440, height: 1440 });
        await expect(preview.getByRole('heading', { name: account.name })).toBeFocused();
        await expect(filters.getByLabel('Professional headline', { exact: true })).toHaveValue('Geospatial');
        await expect(other).toBeVisible();
        expect(searchRequests).toEqual([]);
        expect(profileRequests).toHaveLength(1);
        await preview.press('Escape');
        await expect(preview).toHaveCount(0);
        await expect(quick).toBeFocused();
        await expect(quick).toHaveAttribute('aria-pressed', 'false');
        await quick.click();
        await preview.getByRole('button', { name: 'Add to a list' }).click();
        const lists = page.getByRole('dialog', { name: 'Add to a list' });
        await lists.getByRole('button', { name: 'Geospatial team' }).click();
        await expect(main.getByText('Candidates added to the list.')).toBeVisible();

        await page.setViewportSize({ width: 320, height: 800 });
        await quick.click();
        await expect(drawer.getByText('Geospatial Platform Engineer')).toBeVisible();
        await waitForContentArrival(page);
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
        expect(await horizontalOverflow(page)).toBe(0);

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
        await expect(page).toHaveURL(matchesPage(({ pathname, searchParams }) => pathname === '/employer/messages' && /^\d+$/u.test(searchParams.get('id'))));
        await expect(page.getByText('Would you like to discuss our geospatial platform?', { exact: true })).toBeVisible();
    } finally {
        await seekerContext.close();
        await colleagueContext.close();
    }
});

test('candidate preview respects private fields and the active company boundary', async ({ page, browser, baseURL }) => {
    const alternateContext = await browser.newContext({ baseURL });
    const seekerContext = await browser.newContext({ baseURL });
    try {
        const alternate = await alternateContext.newPage();
        await signIn(alternate, 'team-employer', '/employer/team');
        const { company: otherCompany } = await currentAccount(alternate);
        await alternate.getByLabel('Employer email').fill('employer@example.com');
        await alternate.getByRole('combobox', { name: 'Role', exact: true }).selectOption('recruiter');
        await alternate.getByRole('button', { name: 'Create invitation', exact: true }).click();
        const code = alternate.getByLabel('Invitation code', { exact: true });
        await expect(code).toHaveValue(/^[0-9a-f]{64}$/u);

        await page.setViewportSize({ width: 3440, height: 1440 });
        await signIn(page, 'employer', '/company-invitation');
        const { company: ownerCompany } = await currentAccount(page);
        await page.getByRole('textbox', { name: 'Invitation code', exact: true }).fill(await code.inputValue());
        await page.getByRole('button', { name: 'Review invitation', exact: true }).click();
        await page.getByRole('button', { name: 'Accept invitation', exact: true }).click();
        await expect(page).toHaveURL(`/employer/_/company_id/${otherCompany.id}`);

        const seeker = await seekerContext.newPage();
        await registerCandidate(seeker, 'search-scope@example.test');
        const account = await currentAccount(seeker);
        const headline = 'Confidential Geospatial Architect';
        await write(seeker, 'PATCH', '/api/v1/candidate/profile', { headline });
        const privacy = {
            profile_audience: 'public', hidden_company_ids: [otherCompany.id],
            field_visibility: { avatar: 'private', email: 'private', phone: 'private' },
        };
        await write(seeker, 'PATCH', '/api/v1/candidate/privacy', privacy);

        const searchPath = '/api/v1/employer/candidate-search';
        const detailPath = '/api/v1/employer/candidates/' + account.id;
        const searchLink = page.getByTestId('employer-sidebar').getByRole('link', { name: 'Candidate search', exact: true });
        await page.getByRole('combobox', { name: 'Active company' }).selectOption(String(ownerCompany.id));
        await searchLink.click();
        const main = page.getByRole('main');
        const keyword = main.getByLabel('Keywords', { exact: true });
        await keyword.fill(headline);
        const found = responseFor(page, 'GET', searchPath);
        await main.getByRole('button', { name: 'Search Candidates', exact: true }).click();
        const { data: candidates } = await jsonFrom(await found);
        const summary = candidates.find(({ id }) => id === account.id);
        expect(summary).toBeDefined();
        expect(summary).not.toHaveProperty('email');
        expect(summary.profile).not.toHaveProperty('avatar_url');
        const card = main.getByTestId('candidate').filter({ hasText: headline });
        const quick = card.getByRole('button', { name: 'Quick preview', exact: true });
        const loaded = responseFor(page, 'GET', detailPath);
        await quick.click();
        const { data: detail } = await jsonFrom(await loaded);
        expect(detail).not.toHaveProperty('email');
        expect(detail.profile).not.toHaveProperty('avatar_url');
        const preview = main.getByRole('complementary', { name: account.name });
        await expect(preview.getByText(headline)).toBeVisible();
        await expect(preview.getByText(account.email)).toHaveCount(0);
        await expect(preview.locator('.ui-avatar img')).toHaveCount(0);
        await expect(preview.locator('img.ui-country-flag')).toHaveAttribute('src', flagAssetPattern('lt'));
        await preview.press('Escape');

        await write(seeker, 'PATCH', '/api/v1/candidate/privacy', { profile_audience: 'private' });
        const rejected = responseFor(page, 'GET', detailPath);
        await quick.click();
        expect((await rejected).status()).toBe(404);
        const unavailable = main.getByRole('complementary', { name: 'Quick preview' });
        await expect(unavailable).toBeVisible();
        await expect(unavailable.getByText(account.name)).toHaveCount(0);
        await expect(unavailable.getByText(headline)).toHaveCount(0);
        await expect(unavailable.getByRole('link', { name: 'Open full profile' })).toHaveCount(0);
        await write(seeker, 'PATCH', '/api/v1/candidate/privacy', privacy);

        await page.getByRole('combobox', { name: 'Active company' }).selectOption(String(otherCompany.id));
        await expect(page).toHaveURL(`/employer/_/company_id/${otherCompany.id}`);
        await expect(unavailable).toHaveCount(0);
        await searchLink.click();
        await expect(keyword).toHaveValue('');
        await keyword.fill(headline);
        const filtered = page.waitForResponse((response) => {
            const url = new URL(response.url());
            return url.pathname === searchPath && url.searchParams.get('search') === headline;
        });
        await main.getByRole('button', { name: 'Search Candidates', exact: true }).click();
        const response = await filtered;
        expect(new URL(response.url()).searchParams.get('company_id')).toBe(String(otherCompany.id));
        expect((await jsonFrom(response)).data.some(({ id }) => id === account.id)).toBe(false);
        await expect(card).toHaveCount(0);
        await expect(preview).toHaveCount(0);
    } finally {
        await alternateContext.close();
        await seekerContext.close();
    }
});
