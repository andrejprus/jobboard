import { expect, test } from '@playwright/test';
import { horizontalOverflow, signIn } from './helpers';

const byName = (area, name) => area.getByRole('button', { name, exact: true });
const text = (area, name) => area.getByRole('textbox', { name, exact: true });
const select = (area, name) => area.getByRole('combobox', { name, exact: true });
const editor = page => page.getByRole('dialog', { name: /^(?:Edit|Add entry) · / });
const newEntry = async page => {
    await byName(page.getByRole('main'), 'Add entry').click();
    await expect(editor(page)).toBeVisible();
    return editor(page);
};

async function write(page, method, path, status, button) {
    const [response] = await Promise.all([
        page.waitForResponse(res => res.request().method() === method && new URL(res.url()).pathname === '/api/v1/admin/' + path, { timeout: 9000 }),
        button.click(),
    ]);
    expect(response.status()).toBe(status);
    if (status !== 204) return (await response.json()).data;
}

async function open(page, term) {
    const table = page.getByTestId('data-table');
    await table.getByRole('searchbox', { name: 'Search', exact: true }).fill(term);
    await byName(table, 'Apply filters').click();
    const row = table.getByRole('row').filter({ hasText: term });
    await byName(row, 'Open').click();
    const detail = page.getByRole('dialog');
    await expect(byName(detail, 'Edit')).toBeVisible();
    return detail;
}

async function chooseOption(page, control, label) {
    await control.click();
    const panel = page.locator('.form-select-search');
    const search = panel.getByRole('combobox');
    await search.fill(label);
    const option = panel.getByRole('option', { name: label, exact: true });
    await expect(option.locator('svg').first()).toBeVisible();
    await search.press('ArrowDown');
    await search.press('Enter');
    await expect(panel).toHaveCount(0);
}

async function lookup(page, field, value) {
    await field.fill(value);
    await page.getByRole('option').filter({ hasText: value }).first().click();
}

test('owner can manage accounts, company, job draft and related delete protection', async ({ page }) => {
    test.setTimeout(80000);
    await signIn(page, 'admin', '/admin/users');
    const suffix = Date.now();
    const email = 'catalog-' + suffix + '@example.test';
    const name = 'Amber Studio ' + suffix;
    const vacancy = 'Design researcher ' + suffix;
    let form = await newEntry(page);
    await text(form, 'First name').fill('Sofia');
    await text(form, 'Last name').fill('Test');
    await text(form, 'Email').fill(email);
    const role = select(form, 'Role');
    await chooseOption(page, role, 'Employer');
    await expect(role).toHaveValue('employer');
    const user = await write(page, 'POST', 'users', 201, byName(form, 'Save entry'));
    await expect(form).toHaveCount(0);
    const details = await open(page, email);
    await byName(details, 'Edit').click();
    await text(editor(page), 'First name').fill('Simona');
    await write(page, 'PUT', 'users/' + user.id, 200, byName(editor(page), 'Save entry'));
    await expect(page.getByRole('dialog', { name: 'Simona Test' })).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(page.getByRole('row').filter({ hasText: email })).toContainText('Simona Test');

    await page.goto('/admin/companies');
    form = await newEntry(page);
    await lookup(page, select(form, 'Owner'), email);
    await text(form, 'Company name').fill(name);
    const company = await write(page, 'POST', 'companies', 201, byName(form, 'Save entry'));
    expect(company.company_status).toBe('draft');
    const drafts = page.getByRole('main').getByRole('tab', { name: /^Draft\b/ });
    await drafts.click();
    await expect(drafts).toHaveAttribute('aria-selected', 'true');
    const companyDetail = await open(page, name);
    await byName(companyDetail, 'Edit').click();
    await text(editor(page), 'Website').fill('https://example.test/');
    await write(page, 'PUT', 'companies/' + company.id, 200, byName(editor(page), 'Save entry'));
    await expect(page.getByRole('dialog').getByText('https://example.test/')).toBeVisible();

    await page.goto('/admin/verification');
    const status = page.getByTestId('data-table').getByRole('combobox').first();
    await chooseOption(page, status, 'All statuses');
    const verification = await open(page, name);
    const review = verification.locator('details').filter({ hasText: 'Edit verification' });
    await review.locator('summary').click();
    const note = text(review, 'Verification note');
    await note.fill('Checked registration details');
    const decision = await write(page, 'PATCH', 'companies/' + company.id, 200, byName(review, 'Save entry'));
    expect(decision.verification_note).toBe('Checked registration details');
    await byName(review, 'Remove verification decision').click();
    const reset = await write(page, 'DELETE', 'companies/' + company.id + '/review', 200, byName(page.getByRole('alertdialog'), 'Remove'));
    expect(reset.verification_note).toBeNull();

    await page.goto('/admin/jobs');
    form = await newEntry(page);
    await lookup(page, select(form, 'Company'), name);
    await text(form, 'Title').fill(vacancy);
    await form.getByTestId('occupation-filter-open').click();
    const picker = page.getByTestId('occupation-filter-dialog');
    await picker.getByRole('checkbox').first().press('Space');
    await page.getByTestId('occupation-filter-apply').click();
    await chooseOption(page, select(form, 'Employment type'), 'Full-time');
    await text(form, 'Location').fill('Vilnius');
    await text(form, 'Description').fill('Conduct user research with the design team.');
    const job = await write(page, 'POST', 'jobs', 201, byName(form, 'Save entry'));
    expect(job.status).toBe('draft');
    const jobDetail = await open(page, vacancy);
    await byName(jobDetail, 'Edit').click();
    await text(editor(page), 'Title').fill(vacancy + ' revised');
    await write(page, 'PUT', 'jobs/' + job.id, 200, byName(editor(page), 'Save entry'));
    await expect(page.getByRole('dialog', { name: vacancy + ' revised' })).toBeVisible();

    for (const [catalog, term, id, status] of [['companies', name, company.id, 409], ['jobs', vacancy, job.id, 204], ['companies', name, company.id, 204]]) {
        await page.goto('/admin/' + catalog);
        await byName(await open(page, term), 'Remove').click();
        const confirm = page.getByRole('alertdialog');
        await write(page, 'DELETE', catalog + '/' + id, status, byName(confirm, 'Remove'));
        if (status === 409) await expect(confirm.getByRole('alert')).toBeVisible();
        else {
            await expect(confirm).toHaveCount(0);
            await expect(page.getByRole('row').filter({ hasText: term })).toHaveCount(0);
        }
    }
});

test('candidate editor works at mobile width and retains its role', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 720 });
    await signIn(page, 'admin', '/admin/candidates');
    const form = await newEntry(page);
    await text(form, 'First name').fill('Austėja');
    await page.keyboard.press('Escape');
    const discard = page.getByRole('alertdialog', { name: 'Discard unsaved changes' });
    await expect(discard).toBeVisible();
    await byName(discard, 'Cancel').click();
    await expect(text(form, 'First name')).toHaveValue('Austėja');
    const body = form.locator('.ui-dialog-body');
    await body.evaluate(element => { element.scrollTop = element.scrollHeight; });
    await expect(byName(form, 'Save entry')).toBeInViewport();
    await expect(byName(form, 'Cancel')).toBeInViewport();
    const surname = 'Bandomoji';
    await text(form, 'Last name').fill(surname);
    await text(form, 'Email').fill('candidate-' + Date.now() + '@example.test');
    await expect(select(form, 'Role')).toHaveCount(0);
    expect(await horizontalOverflow(page)).toBe(0);
    const candidate = await write(page, 'POST', 'users', 201, byName(form, 'Save entry'));
    expect(candidate.role).toBe('candidate');
    await expect(form).toHaveCount(0);
    await page.setViewportSize({ width: 1440, height: 900 });
    const details = await open(page, 'Austėja ' + surname);
    await byName(details, 'Edit').click();
    await text(editor(page), 'Last name').fill('Atnaujinta');
    await editor(page).getByText('Professional profile', { exact: true }).click();
    await text(editor(page), 'Professional headline').fill('Product engineer');
    await write(page, 'PUT', 'users/' + candidate.id, 200, byName(editor(page), 'Save entry'));
    await expect(page.getByRole('dialog', { name: 'Austėja Atnaujinta' })).toBeVisible();
    await byName(page.getByRole('dialog'), 'Edit').click();
    await editor(page).getByText('Professional profile', { exact: true }).click();
    await expect(text(editor(page), 'Professional headline')).toHaveValue('Product engineer');
    await editor(page).getByText('Contacts and links', { exact: true }).click();
    const reveal = byName(editor(page), 'Review private contacts');
    await expect(reveal).toBeDisabled();
    await text(editor(page), 'Access justification').fill('Review the requested contact update');
    const response = page.waitForResponse(item => item.request().method() === 'POST'
        && new URL(item.url()).pathname === '/api/v1/admin/users/' + candidate.id + '/profile');
    await text(editor(page), 'Access justification').press('Enter');
    expect((await response).status()).toBe(200);
    await expect(reveal).toHaveCount(0);
});

test('roles switch by keyboard and moderation changes persist until explicitly removed', async ({ page }) => {
    await signIn(page, 'admin', '/admin/users');
    const tabs = page.locator('.admin-catalog-tabs').getByRole('tab');
    await expect(tabs).toHaveCount(4);
    await expect(tabs.last()).toContainText('Administrator');
    await expect(tabs.first().locator('.catalog-tab-count')).toHaveText(/\d+/);
    await tabs.first().press('End');
    await expect(tabs.last()).toBeFocused();
    await expect(tabs.last()).toHaveAttribute('aria-selected', 'true');
    await expect(page.locator('nav a[href="/admin/avatar-media"]')).toHaveCount(0);
    await page.goto('/admin/moderation');
    const create = await newEntry(page);
    await select(create, 'Reporter ID').click();
    await page.getByRole('listbox').getByRole('option').first().click();
    await lookup(page, select(create, 'Target'), 'Platform Engineer E2E');
    await text(create, 'Details').fill('Inspect job location');
    const report = await write(page, 'POST', 'moderation', 201, byName(create, 'Save entry'));
    const row = page.getByRole('row').filter({ has: page.getByRole('cell', { name: String(report.id), exact: true }) }).first();
    await byName(row, 'Open').click();
    const details = page.getByRole('dialog');
    await expect(details).toContainText('Inspect job location');
    await byName(details, 'Edit').click();
    await text(editor(page), 'Details').fill('Updated location review');
    await write(page, 'PUT', 'moderation/' + report.id, 200, byName(editor(page), 'Save entry'));
    await expect(details).toContainText('Updated location review');
    await byName(details, 'Remove').click();
    await write(page, 'DELETE', 'moderation/' + report.id, 204, byName(page.getByRole('alertdialog'), 'Remove'));
    await expect(details).toHaveCount(0);
});

test('content filters combine and clear the advanced fields', async ({ page }) => {
    await signIn(page, 'admin', '/admin/content');
    const main = page.getByRole('main');
    await main.getByText('Catalog filters', { exact: true }).click();
    await text(main, 'Slug').fill('unpublished-fixture');
    const request = page.waitForResponse(response => new URL(response.url()).searchParams.get('slug') === 'unpublished-fixture');
    await byName(main, 'Apply filters').click();
    expect((await request).status()).toBe(200);
    await byName(main, 'Clear filters').click();
    await expect(text(main, 'Slug')).toHaveValue('');
});
