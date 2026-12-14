import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { audienceGet, jsonFrom } from './employer-helpers';
import { currentAccount, horizontalOverflow, selectInterfaceLanguage, signIn } from './helpers';

const palette = (page) => page.getByRole('dialog', { name: 'Search menu' });
const input = (page) => palette(page).getByRole('combobox');
const pinned = (page) => palette(page).getByRole('group', { name: 'Pinned', exact: true });
const recent = (page) => palette(page).getByRole('group', { name: 'Recently visited', exact: true });
const openSearch = (page) => page.getByRole('button', { name: 'Search menu', exact: true }).press('Control+k');
const resultGroup = (page, name) => palette(page).getByRole('group', { name, exact: true });
const candidateSearchPath = '/api/v1/employer/candidate-search';

async function signInWithEmail(page, email, destination) {
    await page.goto(`/login?redirect=${encodeURIComponent(destination)}`);
    await page.getByLabel('Email address').fill(email);
    await page.locator('#password').fill('password');
    await page.getByRole('button', { name: 'Sign in', exact: true }).click();
    await expect(page).not.toHaveURL(/\/login/u);
}

async function pin(page, search, label) {
    await input(page).fill(search);
    await palette(page).getByRole('button', { name: `Pin ${label}`, exact: true }).click();
    await expect(palette(page).getByRole('button', { name: `Unpin ${label}`, exact: true })).toBeVisible();
}

test('workspace groups support keyboard navigation, composed input and ordinary routes', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await signIn(page, 'seeker', '/candidate');
    const trigger = page.getByRole('button', { name: 'Search menu' });
    await expect(trigger).toHaveAttribute('aria-keyshortcuts', 'Control+K Meta+K');
    await expect(page.locator('.workspace-search kbd')).toBeVisible();
    await trigger.focus();
    await page.keyboard.press('Control+k');
    await expect(input(page)).toBeFocused();
    const career = palette(page).getByRole('group', { name: 'Career', exact: true });
    await input(page).press('ArrowDown');
    await expect(career.getByRole('option', { name: 'Find jobs' })).toHaveAttribute('aria-selected', 'true');
    await input(page).fill('profile resumes');
    const option = palette(page).getByRole('option', { name: 'My resumes' });
    await expect(palette(page).getByRole('option')).toHaveCount(1);
    await expect(option.locator('mark')).toHaveText('resumes');

    await input(page).evaluate((element) => {
        element.dispatchEvent(new CompositionEvent('compositionstart', { bubbles: true }));
        element.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', isComposing: true, bubbles: true, cancelable: true }));
    });
    await expect(palette(page)).toBeVisible();
    await expect(page).toHaveURL(/\/candidate$/u);
    await input(page).evaluate((element) => element.dispatchEvent(new CompositionEvent('compositionend', { bubbles: true })));
    await page.keyboard.press('Escape');
    await expect(palette(page)).toBeHidden();
    await expect(trigger).toBeFocused();

    await page.keyboard.press('Meta+k');
    await expect(input(page)).toHaveValue('');
    await input(page).fill('profile resumes');
    await page.screenshot({ path: testInfo.outputPath('workspace-command-filtered.png') });
    await input(page).press('Enter');
    await expect(page).toHaveURL(/\/candidate\/resumes$/u);
    await expect(palette(page)).toBeHidden();
});

test('mobile search opens from the header and retains the selected company', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await signIn(page, 'employer', '/employer');
    const { company } = await currentAccount(page);
    const pathname = `/employer?company_id=${company.id}`;
    await page.goto(pathname);

    const trigger = page.getByRole('button', { name: 'Search menu' });
    await expect(trigger).toBeVisible();
    const hitArea = await trigger.boundingBox();
    expect(hitArea.width).toBeGreaterThanOrEqual(44);
    expect(hitArea.height).toBeGreaterThanOrEqual(44);
    await trigger.click();
    await expect(palette(page)).toHaveAccessibleDescription('Search sections, vacancies, companies and candidates');
    await expect(input(page)).toBeFocused();
    await expect(input(page).locator('..')).toHaveCSS('outline-style', 'solid');
    await expect(input(page)).toHaveCSS('outline-style', 'none');
    await expect.poll(() => horizontalOverflow(page)).toBe(0);
    const violations = (await new AxeBuilder({ page }).include('dialog[open]')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze()).violations;
    expect(violations).toEqual([]);
    await page.screenshot({ path: testInfo.outputPath('workspace-command-mobile.png') });
    await input(page).fill('Hiring jobs');
    await palette(page).getByRole('group', { name: 'Hiring', exact: true }).getByRole('option', { name: 'Jobs', exact: true }).click();
    await expect(page).toHaveURL(`/employer/jobs/_/company_id/${company.id}`);
});

test('search respects a restricted administrative role', async ({ page }) => {
    await signInWithEmail(page, 'translator@jobboard.test', '/admin/translations');
    await expect(page).toHaveURL(/\/admin\/translations$/u);
    const account = await currentAccount(page);
    await page.evaluate((id) => localStorage.setItem(`jobboard:workspace-menu:v1:${id}:admin`, JSON.stringify({
        pinned: ['users', 'translations'], recent: ['users', 'translations'],
    })), account.id);
    await page.reload();
    await openSearch(page);
    await expect(pinned(page).getByRole('option', { name: 'Translations', exact: true })).toBeVisible();
    await expect(palette(page).getByRole('option', { name: 'Users', exact: true })).toHaveCount(0);
    await input(page).fill('Users');
    await expect(palette(page).getByRole('option')).toHaveCount(0);
    await expect(palette(page).getByRole('status')).toHaveText('No matching commands');
    await input(page).press('Enter');
    await expect(page).toHaveURL(/\/admin\/translations$/u);
});

test('localized results highlight matches typed without accents', async ({ page }) => {
    await signIn(page, 'seeker', '/candidate');
    const language = page.getByRole('banner').getByTestId('interface-language');
    await selectInterfaceLanguage(language, 'lt');
    await page.keyboard.press('Control+k');
    const dialog = page.getByRole('dialog', { name: 'Ieškoti meniu' });
    await dialog.getByRole('combobox').fill('pranesimai');
    const option = dialog.getByRole('option', { name: 'Pranešimai', exact: true });
    await expect(dialog.getByRole('option')).toHaveCount(1);
    await expect(option.locator('mark')).toHaveText('Pranešimai');
    await dialog.getByRole('button', { name: 'Prisegti „Pranešimai“' }).click();
    await expect(dialog.getByRole('button', { name: 'Atsegti „Pranešimai“' })).toBeVisible();
    await page.keyboard.press('Escape');
    await selectInterfaceLanguage(language, 'en');
    await expect(page.locator('html')).toHaveAttribute('lang', 'en');
});

test('recent destinations and keyboard pins survive reload for the same account only', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await signIn(page, 'seeker', '/candidate');
    const sidebar = page.getByRole('navigation', { name: 'Candidate sections', exact: true });
    await sidebar.getByRole('link', { name: 'My resumes', exact: true }).click();
    await expect(page).toHaveURL(/\/candidate\/resumes$/u);
    await sidebar.getByRole('link', { name: 'Find jobs', exact: true }).click();
    await expect(page).toHaveURL(/\/candidate\/jobs$/u);
    await openSearch(page);
    await expect(recent(page).getByRole('option')).toHaveText(['Find jobs', 'My resumes', 'Dashboard']);
    await input(page).press('ArrowDown');
    const pinButton = palette(page).getByRole('button', { name: 'Pin My resumes', exact: true });
    await expect(pinButton).toHaveAttribute('aria-keyshortcuts', 'Shift+Enter');
    await input(page).press('Shift+Enter');
    const unpinButton = palette(page).getByRole('button', { name: 'Unpin My resumes', exact: true });
    await expect(input(page)).toBeFocused();
    await expect(page).toHaveURL(/\/candidate\/jobs$/u);
    await expect(unpinButton.locator('svg')).toBeVisible();
    await expect(pinned(page).getByRole('option')).toHaveText('My resumes');
    await expect(recent(page).getByRole('option')).toHaveText(['Find jobs', 'Dashboard']);
    await page.screenshot({ path: testInfo.outputPath('workspace-command-personalized.png') });
    await page.keyboard.press('Escape');
    await page.reload();
    await openSearch(page);
    await expect(pinned(page).getByRole('option')).toHaveText('My resumes');
    await expect(recent(page).getByRole('option')).toHaveText(['Find jobs', 'Dashboard']);
    const { id } = await currentAccount(page);
    const stored = await page.evaluate((accountId) => JSON.parse(localStorage.getItem(`jobboard:workspace-menu:v1:${accountId}:candidate`)), id);
    expect(stored).toEqual({ pinned: ['resumes'], recent: ['jobs', 'resumes', 'dashboard'] });
    await page.keyboard.press('Escape');
    await page.getByTestId('user-menu-toggle').click();
    await page.getByTestId('logout').click();
    await expect(page).toHaveURL(/\/$/u);
    await signInWithEmail(page, 'candidate-1@jobboard.test', '/candidate');
    await openSearch(page);
    await expect(pinned(page)).toHaveCount(0);
    await expect(recent(page).getByRole('option')).toHaveText('Dashboard');
    await page.keyboard.press('Escape');
    await page.getByTestId('user-menu-toggle').click();
    await page.getByTestId('logout').click();
    await expect(page).toHaveURL(/\/$/u);
    await signIn(page, 'seeker', '/candidate');
    await openSearch(page);
    await expect(pinned(page).getByRole('option')).toHaveText('My resumes');
    await input(page).fill('My resumes');
    await palette(page).getByRole('button', { name: 'Unpin My resumes', exact: true }).click();
    await input(page).fill('');
    await expect(pinned(page)).toHaveCount(0);
    await expect(recent(page).getByRole('option', { name: 'My resumes', exact: true })).toBeVisible();
});

test('company switching keeps distinct pins and enforces the active organization permissions', async ({ page, browser, baseURL }) => {
    const ownerContext = await browser.newContext({ baseURL });
    try {
        await page.setViewportSize({ width: 1440, height: 900 });
        await signIn(page, 'team-employer', '/employer');
        const { company: ownCompany, id: memberId } = await currentAccount(page);
        await openSearch(page);
        await expect(palette(page)).toHaveAccessibleDescription('Search sections, vacancies, companies and candidates');
        await pin(page, 'hiring jobs', 'Jobs');
        const searchRequest = page.waitForRequest((request) => new URL(request.url()).pathname === candidateSearchPath
            && new URL(request.url()).searchParams.get('search') === 'Test Seeker');
        await input(page).fill('Test Seeker');
        const searchUrl = new URL((await searchRequest).url());
        expect(searchUrl.searchParams.get('company_id')).toBe(String(ownCompany.id));
        const candidate = resultGroup(page, 'Candidates').getByRole('option', { name: 'Test Seeker', exact: true });
        await candidate.click();
        await expect(page).toHaveURL(new RegExp(`/employer/candidates/\\d+/_/company_id/${ownCompany.id}$`, 'u'));
        await expect(page.getByRole('heading', { level: 1, name: 'Test Seeker' })).toBeVisible();

        const ownerPage = await ownerContext.newPage();
        await signIn(ownerPage, 'employer', '/employer/team');
        const { company: assignedCompany } = await currentAccount(ownerPage);
        const company = page.getByRole('combobox', { name: 'Active company' });
        const { data: members } = await jsonFrom(await audienceGet(ownerPage, '/api/v1/employer/team'));
        const membership = members.find((member) => member.user_id === memberId);
        if (membership) {
            // Browser projects share the synthetic database for this specification.
            expect(membership).toMatchObject({ role: 'viewer', active: true });
            await company.selectOption(String(assignedCompany.id));
        } else {
            await ownerPage.getByLabel('Employer email').fill('team-employer@example.com');
            await ownerPage.getByRole('combobox', { name: 'Role', exact: true }).selectOption('viewer');
            await ownerPage.getByRole('combobox', { name: 'Assigned vacancies', exact: true }).fill('Platform Engineer E2E');
            await ownerPage.getByRole('option', { name: 'Platform Engineer E2E', exact: true }).click();
            await ownerPage.getByRole('button', { name: 'Create invitation', exact: true }).click();
            const invitationCode = await ownerPage.getByLabel('Invitation code', { exact: true }).inputValue();

            await page.goto('/company-invitation');
            await page.getByRole('textbox', { name: 'Invitation code', exact: true }).fill(invitationCode);
            await page.getByRole('button', { name: 'Review invitation', exact: true }).click();
            await page.getByRole('button', { name: 'Accept invitation', exact: true }).click();
        }
        await expect(page).toHaveURL(`/employer/_/company_id/${assignedCompany.id}`);
        await openSearch(page);
        await expect(pinned(page)).toHaveCount(0);
        await expect(recent(page).getByRole('option')).toHaveText('Dashboard');
        await expect(palette(page)).toHaveAccessibleDescription('Search sections, vacancies and companies');
        await expect(palette(page).getByRole('option', { name: 'Team', exact: true })).toHaveCount(0);
        const unauthorizedSearches = [];
        page.on('request', (request) => {
            if (new URL(request.url()).pathname === candidateSearchPath) unauthorizedSearches.push(request);
        });
        await input(page).fill('Test Seeker');
        await expect(palette(page).getByRole('status')).toHaveText('No matching commands');
        await expect(resultGroup(page, 'Candidates')).toHaveCount(0);
        expect(unauthorizedSearches).toHaveLength(0);
        await pin(page, 'hiring jobs', 'Jobs');
        await page.keyboard.press('Escape');

        await company.selectOption(String(ownCompany.id));
        await expect(page).toHaveURL(`/employer/_/company_id/${ownCompany.id}`);
        await openSearch(page);
        await expect(pinned(page).getByRole('option', { name: 'Jobs', exact: true })).toBeVisible();
        await input(page).fill('Team');
        await expect(palette(page).getByRole('option', { name: 'Team', exact: true })).toBeVisible();
        await input(page).fill('hiring jobs');
        await palette(page).getByRole('button', { name: 'Unpin Jobs', exact: true }).click();
        await input(page).fill('');
        await expect(pinned(page)).toHaveCount(0);
        await page.keyboard.press('Escape');

        await company.selectOption(String(assignedCompany.id));
        await expect(page).toHaveURL(`/employer/_/company_id/${assignedCompany.id}`);
        await openSearch(page);
        await pinned(page).getByRole('option', { name: 'Jobs', exact: true }).click();
        await expect(page).toHaveURL(`/employer/jobs/_/company_id/${assignedCompany.id}`);
    } finally {
        await ownerContext.close();
    }
});

test('blocking browser storage leaves the palette and its in-memory preferences usable', async ({ page }) => {
    await page.addInitScript(() => {
        for (const method of ['getItem', 'setItem']) {
            const original = Storage.prototype[method];
            Storage.prototype[method] = function (key, ...args) {
                if (key.startsWith('jobboard:workspace-menu:')) throw new DOMException('Storage is disabled', 'SecurityError');
                return original.call(this, key, ...args);
            };
        }
    });
    await signIn(page, 'seeker', '/candidate');
    await openSearch(page);
    await pin(page, 'my resumes', 'My resumes');
    await input(page).fill('');
    await pinned(page).getByRole('option', { name: 'My resumes' }).click();
    await expect(page).toHaveURL(/\/candidate\/resumes$/u);
    await page.reload();
    await openSearch(page);
    await expect(pinned(page)).toHaveCount(0);
    await expect(recent(page).getByRole('option')).toHaveText('My resumes');
});

test('workspace search opens actual public vacancies and companies without pinning entity data', async ({ page }, testInfo) => {
    await signIn(page, 'seeker', '/candidate');
    const candidateRequests = [];
    page.on('request', (request) => {
        if (new URL(request.url()).pathname === candidateSearchPath) candidateRequests.push(request);
    });
    await openSearch(page);
    await expect(input(page)).toHaveAccessibleName('Search commands');
    await expect(palette(page)).toHaveAccessibleDescription('Search sections, vacancies and companies');
    await input(page).fill('Platform Engineer E2E');
    const vacancy = resultGroup(page, 'Vacancies').getByRole('option', { name: 'Platform Engineer E2E', exact: true });
    await expect(vacancy).toBeVisible();
    await expect(vacancy).toHaveAttribute('aria-selected', 'true');
    await expect(palette(page).getByRole('button', { name: /Pin Platform Engineer/i })).toHaveCount(0);
    await input(page).press('Shift+Enter');
    await expect(palette(page)).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath('workspace-entity-vacancy.png') });
    await input(page).press('Enter');
    await expect(page).toHaveURL(/\/jobs\/[^/?]+$/u);
    await expect(page.getByRole('heading', { name: 'Platform Engineer E2E', level: 1 })).toBeVisible();
    await page.goBack();
    await openSearch(page);
    await input(page).fill('Tech Corp');
    const company = resultGroup(page, 'Companies').getByRole('option', { name: 'Tech Corp', exact: true });
    await expect(company).toBeVisible();
    await company.click();
    await expect(page).toHaveURL(/\/companies\/tech-corp$/u);
    await expect(page.getByRole('heading', { name: 'Tech Corp', level: 1 })).toBeVisible();
    expect(candidateRequests).toHaveLength(0);
});

test.describe('network resilience', () => {
    test.use({ serviceWorkers: 'block' });

    test('changing the query aborts a pending request and a partial error leaves live results usable', async ({ page }) => {
        await signIn(page, 'seeker', '/candidate');
        const oldSearch = (url) => url.pathname === '/api/jobs' && url.searchParams.get('q') === 'Infrastructure Specialist E2E';
        const { promise: hold, resolve: release } = Promise.withResolvers();
        await page.route(oldSearch, async (route) => {
            await hold;
            await route.continue().catch(() => undefined);
        });
        const companySearch = (url) => url.pathname === '/api/v1/public/companies' && url.searchParams.get('q') === 'Platform Engineer E2E';
        const failCompanySearch = (route) => route.fulfill({ status: 503, json: {} });
        await page.route(companySearch, failCompanySearch);

        try {
            await openSearch(page);
            const pending = page.waitForRequest((request) => oldSearch(new URL(request.url())));
            const cancelled = page.waitForEvent('requestfailed', { predicate: (request) => oldSearch(new URL(request.url())) });
            await input(page).fill('Infrastructure Specialist E2E');
            await pending;
            const failed = page.waitForResponse((response) => response.status() === 503 && companySearch(new URL(response.url())));
            await input(page).fill('Platform Engineer E2E');
            await cancelled;
            release();
            await failed;

            const vacancy = resultGroup(page, 'Vacancies').getByRole('option', { name: 'Platform Engineer E2E', exact: true });
            await expect(vacancy).toBeVisible();
            await expect(palette(page).getByText('Some search results could not be loaded.')).toBeVisible();
            await expect(palette(page).getByRole('option', { name: 'Infrastructure Specialist E2E', exact: true })).toHaveCount(0);
            await page.unroute(companySearch, failCompanySearch);
            const recovered = page.waitForResponse((response) => response.ok() && companySearch(new URL(response.url())));
            await palette(page).getByRole('button', { name: 'Try again', exact: true }).click();
            await expect(input(page)).toBeFocused();
            await recovered;
            await expect(vacancy).toBeVisible();
            await expect(palette(page).getByText('Some search results could not be loaded.')).toBeHidden();
            await vacancy.click();
            await expect(page.getByRole('heading', { name: 'Platform Engineer E2E', level: 1 })).toBeVisible();
        } finally {
            release();
        }
    });
});

test('company navigation setting controls the company search provider', async ({ page, browser, baseURL }) => {
    const admin = await browser.newPage({ baseURL });
    try {
        await signIn(admin, 'admin', '/admin/settings');
        const toggle = admin.locator('[name="ui_company_navigation"]');
        const save = admin.getByRole('button', { name: 'Save settings', exact: true });
        const settingSaved = () => admin.waitForResponse((response) => response.url().endsWith('/api/v1/admin/settings')
            && response.request().method() === 'PATCH' && response.ok());
        await toggle.uncheck();
        const disabled = settingSaved();
        await save.click();
        await disabled;
        try {
            await signIn(page, 'seeker', '/candidate');
            const companyRequests = [];
            page.on('request', (request) => {
                if (new URL(request.url()).pathname === '/api/v1/public/companies') companyRequests.push(request);
            });
            await openSearch(page);
            await expect(input(page)).toHaveAccessibleName('Search commands');
            await input(page).fill('Platform Engineer E2E');
            await expect(resultGroup(page, 'Vacancies').getByRole('option', { name: 'Platform Engineer E2E' })).toBeVisible();
            await expect(resultGroup(page, 'Companies')).toHaveCount(0);
            expect(companyRequests).toHaveLength(0);
        } finally {
            await toggle.check();
            const restored = settingSaved();
            await save.click();
            await restored;
        }
    } finally {
        await admin.close();
    }
});
