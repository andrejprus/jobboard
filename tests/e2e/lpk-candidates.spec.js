import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { currentAccount, horizontalOverflow, registerCandidate, selectInterfaceLanguage, sessionHeaders, signIn } from './helpers';
import { jsonFrom, publishFixtureVacancy, responseFor } from './employer-helpers';
import { applyJobPicker, openJobPicker } from './job-picker';
import { matchesPage } from './page-address';

test.use({ serviceWorkers: 'block' });

const developer = { category_key: 'technology', subcategory_code: '2512', profession_code: '251203' };
const english = 'Software developer';
const lithuanian = 'Programinės įrangos kūrėjas';
const entries = '/api/v1/candidate/profile/entries';
const search = '/api/v1/employer/candidate-search';

async function write(page, method, path, data, status = 200) {
    const { value: csrf } = (await page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');
    return jsonFrom(await page.request.fetch(path, {
        method, data, headers: { ...sessionHeaders(page), 'X-XSRF-TOKEN': decodeURIComponent(csrf) },
    }), status);
}

async function changeLanguage(page, code) {
    await selectInterfaceLanguage(page.getByTestId('interface-language'), code);
    await expect(page.locator('html')).toHaveAttribute('lang', code);
}

async function chooseDeveloper(page, field) {
    await field.fill('251203');
    const option = page.getByRole('listbox').getByRole('option').first();
    await expect(option).toContainText(english);
    await expect(option).not.toContainText(developer.profession_code);
    await expect(field).toHaveAttribute('aria-activedescendant', await option.getAttribute('id'));
    await field.press('Enter');
    await expect(field).toHaveValue(english);
}

async function chooseDeveloperBranch(page, prefix) {
    const category = page.locator('#' + prefix + 'category_key');
    const branch = page.locator('#' + prefix + 'subcategory_code');
    const picker = await openJobPicker(page, category);
    await picker.getByRole('searchbox').fill(developer.subcategory_code);
    await picker.getByRole('checkbox', { name: 'Software developers', exact: true }).check();
    await applyJobPicker(picker);
    await expect(category).toHaveJSProperty('value', developer.category_key);
    await expect(branch).toHaveJSProperty('value', developer.subcategory_code);
    await expect(category).toContainText('IT, programming and data');
    await expect(branch).toContainText('Software developers');
    await expect(branch).not.toContainText(developer.subcategory_code);
}

function collectErrors(page, { guest = false } = {}) {
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    page.on('console', (message) => {
        // The guest bootstrap asks whether an authenticated session exists.
        if (guest && message.text().includes('401') && message.location().url
            && new URL(message.location().url, page.url()).pathname === '/api/user') return;
        if (message.type() === 'error' || message.text().includes('[Vue warn]')) errors.push(message.text());
    });
    page.on('response', (response) => {
        if (response.status() < 400) return;
        const path = new URL(response.url()).pathname;
        if (guest && response.status() === 401 && path === '/api/user') return;
        errors.push(response.status() + ' ' + path);
    });
    return errors;
}

test('candidate keeps the authored title and LPK work history while switching the editor language', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 320, height: 900 });
    // Let the new session finish its header requests before navigating away from email verification.
    const [messages, notifications] = await Promise.all([
        responseFor(page, 'GET', '/api/v1/candidate/messages'),
        responseFor(page, 'GET', '/api/v1/candidate/notifications'),
        registerCandidate(page, 'lpk-work-' + testInfo.project.name + '@example.test'),
    ]);
    await Promise.all([jsonFrom(messages), jsonFrom(notifications)]);
    const errors = collectErrors(page);
    await page.goto('/candidate/profile?section=professional');
    const title = page.locator('#candidate-profile-profession');
    await title.fill('Systems team lead');
    const profession = page.locator('#candidate-profile-profession_code');
    await chooseDeveloper(page, profession);
    const category = page.locator('#candidate-profile-category_key');
    const branch = page.locator('#candidate-profile-subcategory_code');
    await expect(category).toContainText('IT, programming and data');
    await expect(branch).toContainText('Software developers');
    const picker = await openJobPicker(page, branch);
    await picker.getByTestId('occupation-filter-clear').click();
    await page.keyboard.press('Escape');
    await expect(branch).toBeFocused();
    await expect(profession).toHaveValue(english);
    await applyJobPicker(await openJobPicker(page, category));
    await expect(profession).toHaveValue(english);
    await changeLanguage(page, 'lt');
    await expect(profession).toHaveValue(lithuanian);
    await expect(title).toHaveValue('Systems team lead');
    expect(await horizontalOverflow(page)).toBe(0);
    const saved = responseFor(page, 'PATCH', '/api/v1/candidate/profile');
    await page.locator('form').filter({ has: title }).locator('button[type="submit"]').click();
    expect((await jsonFrom(await saved)).data.profile).toMatchObject({ ...developer, profession: 'Systems team lead' });
    await changeLanguage(page, 'en');
    await page.goto('/candidate/profile?section=work');
    const main = page.getByRole('main');
    await main.getByRole('button', { name: 'Add position', exact: true }).click();
    await main.getByRole('textbox', { name: 'Company name', exact: true }).fill('Studio');
    await main.getByRole('combobox', { name: 'Job title', exact: true }).fill('Handwritten position');
    await main.getByLabel(/^Start date/).fill('2025-03-15');
    await main.getByRole('checkbox', { name: 'I currently work here', exact: true }).check();
    const field = page.locator('#candidate-entry-profession_code');
    await chooseDeveloperBranch(page, 'candidate-entry-');
    await chooseDeveloper(page, field);
    await changeLanguage(page, 'lt');
    await expect(field).toHaveValue(lithuanian);
    await expect(main.locator('#candidate-entry-job_title')).toHaveValue('Handwritten position');
    await changeLanguage(page, 'en');
    const created = responseFor(page, 'POST', entries);
    await main.getByRole('button', { name: 'Save position', exact: true }).click();
    const { data: row } = await jsonFrom(await created, 201);
    expect(row.details).toMatchObject({ ...developer, job_title: 'Handwritten position' });
    expect(row.catalog_labels.profession_code).toEqual(english);
    const card = page.locator('#candidate-work-' + row.id);
    await expect(card).toContainText('IT, programming and data · Software developers · Software developer');
    await expect(card).toContainText('Handwritten position');
    await changeLanguage(page, 'lt');
    await expect(card).toContainText(lithuanian);
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('section') === 'work'));
    expect(await horizontalOverflow(page)).toBe(0);
    const audit = await new AxeBuilder({ page }).include('#candidate-work-' + row.id)
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(audit.violations).toEqual([]);
    await card.scrollIntoViewIfNeeded();
    await page.screenshot({ path: testInfo.outputPath('lpk-work-320.png'), animations: 'disabled' });
    await page.reload();
    await expect(card).toContainText(lithuanian);
    expect(errors).toEqual([]);
});

test('employer can update a saved text filter and switch languages in results, details and matching evidence', async ({ page, browser, baseURL }, testInfo) => {
    const context = await browser.newContext({ baseURL });
    try {
        const candidate = await context.newPage();
        await registerCandidate(candidate, 'lpk-recruitment-' + testInfo.project.name + '@example.test');
        const account = await currentAccount(candidate);
        const headline = 'Developer for ' + testInfo.project.name;
        await write(candidate, 'PATCH', '/api/v1/candidate/profile', {
            headline, profession_code: '251203', profession: 'Client team lead',
            additional_profession_codes: ['251901'], additional_professions: ['Technical editor'],
        });
        await write(candidate, 'POST', entries, { type: 'work', data: {
            company_name: 'Studio', job_title: 'Historical role', profession_code: '251203', start_date: '2024-01-01',
        } }, 201);
        await page.setViewportSize({ width: 3440, height: 1440 });
        await signIn(page, 'employer', '/employer/candidate-search');
        const errors = collectErrors(page);
        const { data: records } = await jsonFrom(await page.request.get('/api/v1/public/references/professions?q=251203&locale=en'));
        const { category_id, subcategory_id, id: profession_id } = records[0];
        const { data: certificates } = await jsonFrom(await page.request.get('/api/v1/public/references/certifications?q=PMP&locale=en'));
        const credential = certificates.find(({ name }) => name === 'Project Management Professional (PMP)');
        expect(credential).toBeTruthy();
        await write(candidate, 'POST', entries, { type: 'certificate', data: {
            name: 'Training in project planning', issuer: 'Demo workshop', certification_id: credential.id, does_not_expire: true,
        } }, 201);
        const job = await publishFixtureVacancy(page, 'Software developer for ' + testInfo.project.name, {
            category_id, subcategory_id, profession_id, required_certification_ids: [credential.id],
        });
        const { data: saved } = await write(page, 'POST', '/api/v1/employer/saved-searches', {
            name: 'Previous profession filter', filters: { profession: 'Obsolete title', headline },
        }, 201);
        await page.goto('/employer/candidate-search?search_id=' + saved.id);
        const main = page.getByRole('main');
        const legacy = main.locator('#profession');
        await expect(legacy).toHaveValue('Obsolete title');
        await legacy.clear();
        await chooseDeveloperBranch(page, '');
        await chooseDeveloper(page, main.locator('#profession_code'));
        const certification = main.locator('#certification_id');
        await certification.fill('PMP');
        await page.getByRole('option', { name: /Project Management Professional/ }).click();
        await expect(certification).toHaveValue(credential.name);
        const applied = responseFor(page, 'GET', search);
        await main.getByRole('button', { name: 'Apply filters', exact: true }).click();
        const response = await applied;
        const params = new URL(response.url()).searchParams;
        for (const [field, value] of Object.entries(developer)) expect(params.get(field)).toEqual(value);
        expect(params.has('profession')).toBe(false);
        expect(params.get('certification_id')).toBe(String(credential.id));
        expect((await jsonFrom(response)).data.map(({ id }) => id)).toEqual([account.id]);
        const card = main.getByTestId('candidate').filter({ hasText: headline });
        await expect(card).toContainText(english);
        await card.getByRole('checkbox').check();
        await card.getByRole('button', { name: 'Quick preview' }).click();
        const preview = main.locator('.candidate-search-preview');
        await expect(preview).toContainText(english);
        await preview.getByRole('button', { name: 'Send Message' }).click();
        await preview.locator('textarea').fill('Unsent question');
        await main.locator('#headline').fill('Pending filter');
        // The narrow preview is modal. Complete a real language selection after the drawer opens.
        const release = Promise.withResolvers();
        const languageRequest = page.waitForRequest((request) => request.method() === 'PATCH'
            && new URL(request.url()).pathname.endsWith('/preferences/language'));
        await page.route('**/preferences/language', async (route) => {
            await release.promise;
            await route.continue();
        }, { times: 1 });
        const drawer = page.getByRole('dialog', { name: account.name });
        try {
            await selectInterfaceLanguage(page.getByTestId('interface-language'), 'lt');
            await languageRequest;
            await page.setViewportSize({ width: 1440, height: 900 });
            await expect(drawer.locator('textarea')).toHaveValue('Unsent question');
        } finally {
            release.resolve();
        }
        await expect(page.locator('html')).toHaveAttribute('lang', 'lt');
        await expect(drawer).toContainText(lithuanian);
        await expect(drawer.locator('textarea')).toHaveValue('Unsent question');
        expect(await horizontalOverflow(page)).toBe(0);
        await page.setViewportSize({ width: 3440, height: 1440 });
        await expect(main.locator('#headline')).toHaveValue('Pending filter');
        await expect(main.locator('#profession_code')).toHaveValue(lithuanian);
        await expect(card).toContainText(lithuanian);
        await expect(card.getByRole('checkbox')).toBeChecked();
        await expect(preview).toContainText(lithuanian);
        await expect(preview.locator('textarea')).toHaveValue('Unsent question');
        await changeLanguage(page, 'en');
        await expect(preview).toContainText(english);
        await preview.getByRole('link', { name: 'Open full profile' }).click();
        await expect(page).toHaveURL(new RegExp('/employer/candidates/' + account.id));
        await expect(main.getByText('Historical role', { exact: true })).toBeVisible();
        await expect(main.getByText('Certification from the catalog · ' + credential.name, { exact: true })).toBeVisible();
        const history = main.locator('li').filter({ hasText: 'Historical role' });
        await expect(history).toContainText(english);
        await main.getByText('Invite to apply', { exact: true }).click();
        const invitation = main.locator('details[open] select');
        await invitation.selectOption(String(job.id));
        await changeLanguage(page, 'lt');
        await expect(history).toContainText(lithuanian);
        await expect(main.locator('header')).toContainText(lithuanian);
        await expect(main.locator('header')).toContainText('Client team lead');
        await expect(main.locator('header')).toContainText('Technical editor');
        await expect(invitation).toHaveValue(String(job.id));
        await changeLanguage(page, 'en');
        await page.goto('/employer/jobs/' + job.id + '/matches');
        const match = main.getByTestId('candidate').filter({ hasText: headline });
        await match.locator('summary').click();
        await expect(match.locator('dd')).toContainText([english]);
        await expect(match).toContainText(credential.name);
        await changeLanguage(page, 'lt');
        await expect(match.locator('details[open] dd')).toContainText([lithuanian]);
        await expect(match).toContainText(headline);
        for (const width of [1440, 768, 320]) {
            await page.setViewportSize({ width, height: 900 });
            await expect(match).toBeVisible();
            expect(await horizontalOverflow(page)).toBe(0);
        }
        await match.scrollIntoViewIfNeeded();
        await page.screenshot({ path: testInfo.outputPath('lpk-matches-320.png'), animations: 'disabled' });
        expect(errors).toEqual([]);
        await changeLanguage(page, 'en');
    } finally {
        await context.close();
    }
});

test('a guest sees authored profession text and only the permitted localized work records', async ({ page, browser, baseURL }, testInfo) => {
    const context = await browser.newContext({ baseURL });
    try {
        const owner = await context.newPage();
        await registerCandidate(owner, 'lpk-guest-' + testInfo.project.name + '@example.test');
        const { id } = await currentAccount(owner);
        await write(owner, 'PATCH', '/api/v1/candidate/profile', {
            profession: 'Original consulting role', additional_professions: ['Technical editor'],
        });
        await write(owner, 'POST', entries, { type: 'work', data: {
            job_title: 'Field researcher', company_name: 'Studio', start_date: '2023-02-01', profession_code: '251203',
        } }, 201);
        await write(owner, 'PATCH', '/api/v1/candidate/privacy', {
            profile_audience: 'public', field_visibility: { work_history: 'public' },
        });
        await page.setViewportSize({ width: 320, height: 900 });
        const errors = collectErrors(page, { guest: true });
        await page.goto('/candidates/' + id);
        const main = page.getByRole('main');
        await expect(main.getByText('Original consulting role', { exact: true })).toBeVisible();
        await expect(main.getByText('Technical editor', { exact: true })).toBeVisible();
        await expect(main).toContainText('IT, programming and data · Software developers · Software developer');
        await changeLanguage(page, 'lt');
        await expect(main).toContainText(lithuanian);
        await expect(main).toContainText('Field researcher');
        await expect(main).toContainText('Original consulting role');
        expect(await horizontalOverflow(page)).toBe(0);
        await write(owner, 'PATCH', '/api/v1/candidate/privacy', { field_visibility: { work_history: 'private' } });
        const refreshed = responseFor(page, 'GET', '/api/v1/public/candidates/' + id);
        await changeLanguage(page, 'en');
        expect((await jsonFrom(await refreshed)).data.history).toEqual([]);
        await expect(main).not.toContainText('Field researcher');
        await expect(main).not.toContainText(lithuanian);
        await expect(main).not.toContainText(english);
        await expect(main).toContainText('Original consulting role');
        expect(errors).toEqual([]);
    } finally {
        await context.close();
    }
});


test('personal resume alert keeps its path on a language change and links to the selected workspace once', async ({ page }, testInfo) => {
    test.setTimeout(90_000);
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'employer', '/employer/saved-searches');
    const errors = collectErrors(page);
    const { company } = await currentAccount(page);
    const main = page.getByRole('main');
    await main.getByRole('link', { name: 'Resume Alerts', exact: true }).click();
    await expect(page).toHaveURL(/\/employer\/alerts/);
    await page.locator('#alert-name').fill('Server engineers');
    const profession = page.locator('#alert-profession_code');
    await chooseDeveloperBranch(page, 'alert-');
    await chooseDeveloper(page, profession);
    await expect(page.locator('#alert-category_key')).toHaveJSProperty('value', developer.category_key);
    await expect(page.locator('#alert-subcategory_code')).toHaveJSProperty('value', developer.subcategory_code);
    await changeLanguage(page, 'lt');
    await expect(profession).toHaveValue(lithuanian);
    await expect(page.locator('#alert-name')).toHaveValue('Server engineers');
    await changeLanguage(page, 'en');
    await expect(profession).toHaveValue(english);
    const created = responseFor(page, 'POST', '/api/alerts');
    await main.getByRole('button', { name: 'Create Alert', exact: true }).click();
    const alert = await jsonFrom(await created, 201);
    expect(alert.search_criteria).toMatchObject(developer);
    const row = main.getByTestId('alert').filter({ hasText: 'Server engineers' });
    await expect(row).toContainText(english);
    expect(await horizontalOverflow(page)).toBe(0);
    await page.screenshot({ path: testInfo.outputPath('professional-alerts-mobile.png'), fullPage: true });
    const check = await new AxeBuilder({ page }).include('main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(check.violations).toEqual([]);
    await row.getByRole('button', { name: 'Move to saved searches Server engineers' }).click();
    const dialog = page.getByRole('alertdialog');
    await expect(dialog).toContainText(company.name);
    const linked = responseFor(page, 'PUT', '/api/v1/employer/saved-searches/' + alert.id + '/link-alert');
    await dialog.getByRole('button', { name: 'Move to saved searches' }).click();
    expect((await jsonFrom(await linked)).data.id).toBe(alert.id);
    await expect(page).toHaveURL(new RegExp('/employer/saved-searches/_/company_id/' + company.id));
    const saved = main.getByRole('listitem').filter({ hasText: 'Server engineers' });
    await expect(saved).toContainText(english);
    await changeLanguage(page, 'lt');
    await expect(saved).toContainText(lithuanian);
    await saved.getByRole('link', { name: 'Server engineers' }).click();
    await expect(page.locator('#profession_code')).toHaveValue(lithuanian);
    expect(errors).toEqual([]);
});
