import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { horizontalOverflow, sessionHeaders, signIn } from './helpers';
import { applyJobPicker, openJobPicker, pickJobCategory } from './job-picker';
import { pageAddress } from './page-address';

test('employer can look up a certificate outside the suggested list and review qualification requirements', async ({ browserName, page }, testInfo) => {
    const sizes = {
        chromium: { width: 1440, height: 900 },
        firefox: { width: 768, height: 1024 },
        webkit: { width: 390, height: 844 },
    };
    await page.setViewportSize(sizes[browserName]);
    await signIn(page, 'employer', '/employer/jobs/new');
    await page.getByRole('combobox', { name: 'Job title', exact: true }).fill('Senior building architect');
    await pickJobCategory(page, 'Architecture and planning', 'Building architecture');
    await page.getByRole('combobox', { name: 'Profession', exact: true }).fill('Architect');
    await page.getByRole('option', { name: /^architect$/i }).click();
    await page.getByRole('button', { name: 'Qualifications', exact: true }).click();
    await expect(page.getByRole('link', { name: 'EU regulated professions database', exact: true })).toBeVisible();
    const certificate = 'Project Management Professional (PMP)';
    const tag = (label) => page.locator('.form-field').filter({
        has: page.getByRole('combobox', { name: label, exact: true }),
    }).getByRole('button', { name: `Remove ${certificate}`, exact: true });
    const selectCertificate = async (label) => {
        const field = page.getByRole('combobox', { name: label, exact: true });
        await field.fill('PMP');
        await expect(page.getByRole('option', { name: certificate, exact: true })).toBeVisible();
        await field.press('Enter');
    };
    await selectCertificate('Preferred certifications');
    await expect(tag('Preferred certifications')).toBeVisible();
    await selectCertificate('Required certifications');
    await expect(tag('Preferred certifications')).toHaveCount(0);
    await expect(tag('Required certifications')).toBeVisible();
    await expect(page.getByTestId('job-draft-status')).toHaveText('Draft saved');
    await page.reload();
    await page.getByRole('button', { name: 'Qualifications', exact: true }).click();
    await expect(tag('Required certifications')).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);
    const required = page.getByRole('combobox', { name: 'Required certifications', exact: true });
    await required.evaluate(input => input.scrollIntoView({ block: 'center', behavior: 'instant' }));
    await expect(required).toBeInViewport({ ratio: 1 });
    await required.click({ trial: true });
    if (browserName !== 'firefox') {
        const audit = await new AxeBuilder({ page }).include('main')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        expect(audit.violations.map(({ id, nodes }) => ({ id, targets: nodes.map(({ target, failureSummary }) => ({ target, failureSummary })) }))).toEqual([]);
    }
    await page.getByRole('heading', { name: 'Qualifications', exact: true }).scrollIntoViewIfNeeded();
    await page.screenshot({ path: testInfo.outputPath('occupation-qualifications.png') });
    await tag('Required certifications').scrollIntoViewIfNeeded();
    await page.screenshot({ path: testInfo.outputPath('occupation-certifications.png') });
});

test('taxonomy tree loads branches, opens the exact editor and drills into quality findings', async ({ browserName, page }, testInfo) => {
    const width = { chromium: 1440, firefox: 768, webkit: 320 }[browserName];
    await page.setViewportSize({ width, height: 900 });
    const endpoints = [];
    page.on('request', (request) => {
        if (request.url().includes('/api/v1/admin/taxonomy/')) endpoints.push(new URL(request.url()));
    });
    await signIn(page, 'admin', '/admin/references');
    const tab = (name) => page.getByRole('tab', { name, exact: true });
    const search = page.getByRole('searchbox', { name: 'Search', exact: true });
    const row = (code) => page.locator('[data-taxonomy-code="' + code + '"]');
    await expect(tab('Table')).toHaveAttribute('aria-selected', 'true');
    expect(endpoints).toHaveLength(0);
    await tab('Occupation tree').click();
    await expect(page.locator('[data-taxonomy-code]')).toHaveCount(15);
    expect(endpoints).toHaveLength(1);
    await search.fill('backend-developer');
    const backend = row('backend-developer');
    const expander = backend.locator('button[aria-expanded]').first();
    await expect(backend.locator('xpath=ancestor::li[@data-taxonomy-path][1]')).toContainText('Backend development');
    await expect(backend.locator('xpath=ancestor::li[@data-taxonomy-path][2]')).toContainText('Software development');
    await expect(backend).toContainText('100%');
    await search.fill('Backend engineer');
    await expect(expander).toBeVisible();
    await expander.focus();
    await page.keyboard.press('Enter');
    const laravel = backend.locator('[data-taxonomy-code="laravel-developer"]');
    await expect(laravel).toBeVisible();
    expect(endpoints.at(-1).searchParams.has('parent_id')).toBe(true);
    expect(await horizontalOverflow(page)).toBe(0);
    await page.screenshot({ path: testInfo.outputPath('admin-tree-' + width + '.png') });
    await laravel.getByRole('button', { name: 'Edit', exact: true }).click();
    const editor = page.locator('form[aria-labelledby="reference-title"]');
    await expect(editor).toBeVisible();
    await expect(editor.locator('[name="name"]')).toHaveValue('Laravel developer');
    await expect(editor.locator('[name="code"]')).toHaveCount(0);
    await editor.getByRole('button', { name: 'Cancel', exact: true }).click();
    await expect(laravel.getByRole('button', { name: 'Edit', exact: true })).toBeFocused();
    await tab('Catalog quality').click();
    const problems = page.locator('[data-taxonomy-issue="empty_branches"]');
    await expect(problems).toContainText('7');
    expect(endpoints.some((url) => url.pathname.endsWith('/release'))).toBe(false);
    await page.getByRole('button', { name: 'Check ESCO package' }).click();
    await expect(page.getByRole('status').filter({ hasText: 'This release is installed' })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Import this release' })).toHaveCount(0);
    const exportLink = page.getByRole('link', { name: 'Export catalog (NDJSON)' });
    await expect(exportLink).toHaveAttribute('href', '/api/v1/admin/taxonomy/export');
    await expect(page.locator('[data-occupation-release]')).not.toContainText(/sha[- ]?256|[0-9a-f]{64}/iu);
    expect(await horizontalOverflow(page)).toBe(0);
    expect(endpoints.some((url) => url.pathname.endsWith('/import'))).toBe(false);
    await page.locator('[data-taxonomy-issue="missing_descriptions"]').click();
    await search.fill('backend-developer');
    await search.press('Enter');
    await expect(backend).toContainText('French');
    expect(await horizontalOverflow(page)).toBe(0);
    await problems.click();
    await expect(row('2240')).toBeVisible();
    await expect(page.locator('[data-taxonomy-code]')).toHaveCount(7);
    expect(await horizontalOverflow(page)).toBe(0);
    await page.screenshot({ path: testInfo.outputPath('admin-quality-' + width + '.png') });
    const scan = await new AxeBuilder({ page }).include('.ui-tabs').withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    expect(scan.violations).toEqual([]);
    await tab('Table').click();
    await expect(page.getByRole('combobox', { name: 'Reference list' })).toBeVisible();
});

test('administrator edits an additional occupation branch and sees it after reload', async ({ page }) => {
    await signIn(page, 'admin', '/admin/references');
    const branch = 'Open source development';
    const locateEditor = async () => {
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.getByRole('combobox', { name: 'Reference list' }).selectOption('professions');
        await page.getByRole('combobox', { name: 'Search', exact: true }).fill('backend-developer');
        await page.getByRole('row').filter({
            has: page.getByRole('cell', { name: 'Backend developer', exact: true }),
        }).getByRole('button', { name: 'Edit', exact: true }).click();
        await page.getByRole('button', { name: 'Occupation links', exact: true }).click();
        await page.setViewportSize({ width: 440, height: 900 });
    };

    await locateEditor();
    const links = page.locator('#occupation-link-targets');
    const chooseLink = async (selected) => {
        const picker = await openJobPicker(page, links);
        await picker.getByRole('searchbox').fill(branch);
        const choice = picker.getByRole('checkbox', { name: /Open source development/ });
        await expect(choice).toBeChecked({ checked: !selected });
        await choice.setChecked(selected);
        await applyJobPicker(picker);
    };
    const save = page.getByRole('button', { name: 'Save links', exact: true });
    await expect(save).toBeDisabled();
    await chooseLink(true);
    await save.click();
    await expect(page.getByText('Links saved', { exact: true })).toBeVisible();
    await page.reload();
    await locateEditor();
    await expect(links).toContainText(branch);
    await chooseLink(false);
    await save.click();
    await expect(page.getByText('Links saved', { exact: true })).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);
});

test('occupation tree clears dependent selections and keeps independently selected skills', async ({ browserName, page }, testInfo) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'employer', '/employer/jobs/new');
    await page.getByRole('combobox', { name: 'Job title', exact: true }).fill('Senior server engineer');
    const category = page.locator('#job-form-category_id');
    const branch = page.locator('#job-form-subcategory_id');
    const occupation = page.getByRole('combobox', { name: 'Profession', exact: true });
    const specialization = page.getByRole('combobox', { name: 'Specialization', exact: true });
    await expect(occupation).toBeEnabled();
    await expect(occupation).toHaveValue('');
    await pickJobCategory(page, 'Software development', 'Backend development');
    await occupation.fill('Backend');
    await page.getByRole('option', { name: 'Backend developer', exact: true }).click();
    await specialization.fill('Laravel');
    await page.getByRole('option', { name: 'Laravel developer', exact: true }).click();
    await expect(page.getByTestId('job-draft-status')).toHaveText('Draft saved');
    for (const control of [category, branch, occupation, specialization]) {
        await expect(control).toBeInViewport({ ratio: 1 });
        await control.click({ trial: true });
    }
    await page.screenshot({ path: testInfo.outputPath('occupation-tree-mobile.png') });
    // The local Firefox runner crashes while evaluating axe. Keep its interaction checks in the same fixture.
    if (browserName !== 'firefox') {
        // Audit every target at the same mobile width, without partial clipping by the two sticky bars.
        const viewport = page.viewportSize();
        await page.setViewportSize({ width: viewport.width, height: await page.evaluate(() => document.documentElement.scrollHeight) });
        const audit = await new AxeBuilder({ page }).include('main')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        await page.setViewportSize(viewport);
        expect(audit.violations.map(({ id, nodes }) => ({ id, targets: nodes.map(({ target, failureSummary }) => ({ target, failureSummary })) }))).toEqual([]);
    }
    await page.reload();
    await expect(occupation).toHaveValue('Backend developer');
    await expect(specialization).toHaveValue('Laravel developer');

    await page.getByRole('button', { name: 'Qualifications', exact: true }).click();
    await page.getByText('Suggested skills', { exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Optional skills', exact: true })).toBeVisible();
    await page.getByRole('group', { name: 'PHP', exact: true }).getByRole('button', { name: 'Required skills', exact: true }).click();
    const required = page.locator('.form-field').filter({ has: page.getByRole('combobox', { name: 'Required skills', exact: true }) });
    await expect(required.getByRole('button', { name: 'Remove PHP', exact: true })).toBeVisible();
    await page.getByRole('group', { name: 'Eloquent ORM', exact: true }).getByRole('button', { name: 'Preferred skills', exact: true }).click();
    const preferred = page.locator('.form-field').filter({ has: page.getByRole('combobox', { name: 'Preferred skills', exact: true }) });
    await expect(preferred.getByRole('button', { name: 'Remove Eloquent ORM', exact: true })).toBeVisible();
    const certificate = page.getByRole('combobox', { name: 'Required certifications', exact: true });
    await certificate.fill('Kubernetes');
    await page.getByRole('option', { name: 'Certified Kubernetes Application Developer', exact: true }).click();

    await page.getByRole('button', { name: 'Vacancy details', exact: true }).click();
    const picker = await openJobPicker(page, branch);
    await picker.getByRole('searchbox').fill('Frontend development');
    await picker.getByRole('checkbox', { name: 'Frontend development', exact: true }).check();
    await picker.getByTestId('occupation-filter-cancel').click();
    await expect(branch).toBeFocused();
    await expect(branch).toContainText('Backend development');
    await expect(occupation).toHaveValue('Backend developer');
    await expect(specialization).toHaveValue('Laravel developer');
    await pickJobCategory(page, 'Software development', 'Frontend development');
    await expect(occupation).toHaveValue('');
    await expect(specialization).toHaveCount(0);
    await occupation.fill('Frontend');
    await page.getByRole('option', { name: 'Frontend developer', exact: true }).click();
    await page.locator('.form-field').filter({ has: category }).locator('button[data-input-action=clear]').press('Enter');
    await expect(category).toBeFocused();
    await expect(category).toHaveAttribute('value', '');
    await expect(branch).toHaveAttribute('value', '');
    await expect(branch).toBeEnabled();
    await expect(occupation).toBeEnabled();
    await expect(occupation).toHaveValue('');
    await expect(specialization).toHaveCount(0);

    await page.getByRole('button', { name: 'Qualifications', exact: true }).click();
    await expect(page.getByText('The occupation changed. Review the skills you selected.', { exact: true })).toBeVisible();
    await expect(required.getByRole('button', { name: 'Remove PHP', exact: true })).toBeVisible();
    await expect(preferred.getByRole('button', { name: 'Remove Eloquent ORM', exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Remove Certified Kubernetes Application Developer', exact: true })).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);

    await page.setViewportSize({ width: 1440, height: 900 });
    await page.getByRole('button', { name: 'Vacancy details', exact: true }).click();
    await pickJobCategory(page, 'Software development', 'Frontend development');
    await occupation.fill('Frontend');
    await page.getByRole('option', { name: 'Frontend developer', exact: true }).click();
    expect(await horizontalOverflow(page)).toBe(0);
    await page.screenshot({ path: testInfo.outputPath('occupation-tree-desktop.png') });
});

test('global profession lookup selects a secondary path and restores that branch from the saved draft', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'employer', '/employer/jobs/new');
    await page.getByRole('combobox', { name: 'Job title', exact: true }).fill('Senior API engineer');
    const profession = page.getByRole('combobox', { name: 'Profession', exact: true });
    const category = page.locator('#job-form-category_id');
    const branch = page.locator('#job-form-subcategory_id');
    await pickJobCategory(page, 'Software development', 'Frontend development');
    await page.getByRole('button', { name: 'Search all professions', exact: true }).press('Enter');
    await expect(profession).toBeFocused();
    await expect(branch).toContainText('Frontend development');
    await profession.fill('backend-developer');
    const api = page.getByRole('option', { name: 'Software development / API development / Backend developer', exact: true });
    await expect(api).toBeVisible();
    await expect(page.getByRole('option', { name: 'Software development / Backend development / Backend developer', exact: true })).toBeVisible();
    await api.click();
    await expect(category).toContainText('Software development');
    await expect(branch).toContainText('API development');
    await expect(profession).toHaveValue('Backend developer');
    await expect(page.getByTestId('job-draft-status')).toHaveText('Draft saved');
    await page.reload();
    await expect(branch).toContainText('API development');
    await expect(profession).toHaveValue('Backend developer');
    const specialization = page.getByRole('combobox', { name: 'Specialization', exact: true });
    await specialization.fill('Laravel');
    await page.getByRole('option', { name: 'Laravel developer', exact: true }).click();
    await page.getByRole('button', { name: 'Search all professions', exact: true }).press('Enter');
    await profession.fill('backend-developer');
    await page.getByRole('option', { name: 'Software development / Backend development / Backend developer', exact: true }).click();
    await expect(branch).toContainText('Backend development');
    await expect(specialization).toHaveValue('Laravel developer');
    expect(await horizontalOverflow(page)).toBe(0);
});

test('the editor only offers active related categories and reloads a saved secondary category', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'employer', '/employer/jobs/new');
    await page.getByRole('combobox', { name: 'Job title', exact: true }).fill('Pastry chef for a restaurant');
    const profession = page.getByRole('combobox', { name: 'Profession', exact: true });
    await profession.fill('pastry chef');
    await page.getByRole('option', { name: /Restaurants and catering \/ Pastry chefs \/ pastry chef$/i }).click();
    const details = page.locator('details').filter({ has: page.getByText('Additional categories', { exact: true }) });
    await details.locator('summary').click();
    const additional = details.locator('#job-form-additional_category_ids');
    const options = await openJobPicker(page, additional);
    await expect(options.getByRole('checkbox', { name: 'Food production', exact: true })).toBeVisible();
    await expect(options.getByRole('checkbox', { name: 'Software development', exact: true })).toHaveCount(0);
    await options.getByRole('checkbox', { name: 'Food production', exact: true }).check();
    await applyJobPicker(options);
    await expect(additional).toContainText('Food production');
    await expect(page.getByTestId('job-draft-status')).toHaveText('Draft saved');
    await page.reload();
    await expect(profession).toHaveValue(/^pastry chef$/i);
    await details.locator('summary').click();
    await expect(additional).toContainText('Food production');
    const restored = await openJobPicker(page, additional);
    await expect(restored.getByRole('checkbox', { name: 'Food production', exact: true })).toBeChecked();
    await restored.getByTestId('occupation-filter-cancel').click();
    await pickJobCategory(page, 'Software development');
    await expect(profession).toHaveValue('');
    await expect(details.getByText('Food production', { exact: true })).toHaveCount(0);
    await expect(page.getByTestId('job-draft-status')).toHaveText('Draft saved');
    expect(await horizontalOverflow(page)).toBe(0);
});

test('localized aliases enter search immediately and an administrator can retire them', async ({ browserName, page }, testInfo) => {
    const width = { chromium: 1440, firefox: 768, webkit: 320 }[browserName];
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await page.setViewportSize({ width, height: 900 });
    await signIn(page, 'admin', '/admin/references');
    await page.getByRole('tab', { name: 'Occupation tree', exact: true }).click();
    await page.getByRole('searchbox', { name: 'Search', exact: true }).fill('backend-developer');
    const role = page.locator('[data-taxonomy-code="backend-developer"]');
    await role.getByRole('button', { name: 'Edit', exact: true }).and(role.getByTitle('Backend developer', { exact: true })).click();
    const aliases = page.getByRole('region', { name: 'Alternative titles' });
    await aliases.getByRole('button', { name: 'Alternative titles' }).click();
    const term = 'Connected services developer ' + testInfo.project.name + ' ' + Date.now();
    const search = async () => {
        const path = '/api/v1/professions/search?locale=en&q=' + encodeURIComponent(term);
        const response = await page.request.get(path);
        expect(response.ok()).toBe(true);
        return (await response.json()).data.map((entry) => entry.code);
    };
    expect(await search()).toEqual([]);
    const original = 'Temporary services developer ' + testInfo.project.name + ' ' + Date.now();
    await aliases.locator('#occupation-alias-name').fill(original);
    await aliases.getByRole('button', { name: 'Add entry', exact: true }).click();
    await expect(aliases.getByRole('status').filter({ hasText: 'Alternative title saved.' })).toBeVisible();
    await aliases.getByRole('button', { name: 'Rename · ' + original }).click();
    const field = aliases.locator('[data-test="editable-input"]');
    await field.fill(term);
    await field.press('Enter');
    await expect(aliases.getByRole('button', { name: 'Rename · ' + term })).toBeVisible();
    expect(await search()).toEqual(['backend-developer']);
    const row = aliases.getByRole('listitem').filter({ hasText: term });
    await expect(row).toContainText('Alternative title · Active');
    await row.getByRole('button', { name: 'Edit · ' + term }).click();
    await aliases.getByRole('checkbox', { name: 'Status', exact: true }).uncheck();
    await aliases.getByRole('button', { name: 'Save entry', exact: true }).click();
    await expect(row).toContainText('Alternative title · Inactive');
    expect(await search()).toEqual([]);
    expect(await horizontalOverflow(page)).toBe(0);
    await aliases.scrollIntoViewIfNeeded();
    await page.screenshot({ path: testInfo.outputPath('admin-alias-' + width + '.png') });
    const report = await new AxeBuilder({ page }).include('section[aria-label="Alternative titles"]')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    expect(report.violations).toEqual([]);
    expect(errors).toEqual([]);
});

test('registry context links an occupation to scoped admin jobs, profiles and activity', async ({ browserName, page }, testInfo) => {
    const width = { chromium: 1440, firefox: 768, webkit: 320 }[browserName];
    await page.setViewportSize({ width, height: 900 });
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await signIn(page, 'admin', '/admin/references');
    await page.getByRole('tab', { name: 'Occupation tree', exact: true }).click();
    await page.getByRole('searchbox', { name: 'Search', exact: true }).fill('251203');
    await page.locator('[data-taxonomy-code="251203"]').getByRole('button', { name: 'Edit', exact: true }).click();
    const card = page.locator('[data-taxonomy-context]');
    await expect(card).toContainText('Software developer');
    await expect(card).not.toContainText('251203');
    await expect(card).toContainText('JobBoard translation');
    await card.scrollIntoViewIfNeeded();
    expect(await horizontalOverflow(page)).toBe(0);
    await page.screenshot({ path: testInfo.outputPath('admin-context-' + width + '.png') });
    const href = await card.getByRole('link', { name: 'Jobs' }).getAttribute('href');
    const id = pageAddress(href, page.url()).searchParams.get('reference_id');
    expect(id).toMatch(/^[1-9]\d*$/);
    for (const [label, resource] of [['Jobs', 'jobs'], ['Candidates', 'candidates'], ['Audit log', 'audit-log']]) {
        const response = page.waitForResponse((response) =>
            new URL(response.url()).pathname === '/api/v1/admin/' + resource && new URL(response.url()).searchParams.get('reference_id') === id);
        await card.getByRole('link', { name: label, exact: true }).click();
        expect((await response).ok()).toBe(true);
        await expect(page).toHaveURL(new RegExp('/admin/' + resource + '/_/reference_id/' + id));
        await expect(card.getByRole('link', { name: 'Clear filters' })).toBeVisible();
        expect(await horizontalOverflow(page)).toBe(0);
    }
    await card.getByRole('link', { name: 'Clear filters' }).click();
    await expect(page).toHaveURL(/\/admin\/audit-log$/);
    await expect(card).toHaveCount(0);
    expect(errors).toEqual([]);
});

test('review and merge local duplicates with confirmation, keeping the surviving record', async ({ browserName, page }, testInfo) => {
    const width = { chromium: 1440, firefox: 768, webkit: 320 }[browserName];
    await page.setViewportSize({ width, height: 900 });
    await signIn(page, 'admin', '/admin/references');
    const { value: csrf } = (await page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');
    const create = async (kind, data) => {
        const response = await page.request.post('/api/v1/admin/references/' + kind, {
            headers: { ...sessionHeaders(page), 'X-XSRF-TOKEN': decodeURIComponent(csrf) }, data,
        });
        expect(response.status(), await response.text()).toBe(201);
        return (await response.json()).data;
    };
    const parent = await create('categories', { name: 'Cloud computing ' + browserName });
    const branch = await create('subcategories', { name: 'Storage services ' + browserName, parent_id: parent.registry_id });
    const fields = { parent_id: branch.registry_id, name: 'Storage engineer', code: 'storage-engineer-' + browserName };
    const main = await create('professions', fields);
    const duplicate = await create('professions', { ...fields, code: fields.code + '-copy', description_labels: { en: 'Plan capacity and maintain storage systems.' }, labels: { fr: 'Ingénieur stockage' } });
    await page.getByRole('tab', { name: 'Occupation tree' }).click();
    const search = page.getByRole('searchbox', { name: 'Search', exact: true });
    const openEditor = async (code) => {
        await search.fill(code);
        await page.locator('[data-taxonomy-code="' + code + '"]').getByRole('button', { name: 'Edit', exact: true }).click();
    };
    await openEditor(duplicate.code);
    const context = page.locator('[data-taxonomy-context]');
    await expect(context).toContainText('Edited by an administrator');
    await context.getByRole('button', { name: 'Check for duplicates' }).click();
    const target = context.getByRole('combobox', { name: 'Occupation to keep', exact: true });
    await target.selectOption(String(main.registry_id));
    await expect(target).toHaveValue(String(main.registry_id));
    await expect(context.getByRole('status')).toContainText('Storage engineer');
    await expect(context.getByRole('status')).not.toContainText(main.code);
    await expect(context.getByRole('status')).not.toContainText(duplicate.code);
    const apply = context.getByRole('button', { name: 'Merge occupations' });
    await expect(apply).toBeDisabled();
    const confirm = context.getByRole('checkbox', { name: /^These entries describe/ });
    await confirm.focus();
    await page.keyboard.press('Space');
    await expect(apply).toBeEnabled();
    await expect(page.locator('form[aria-labelledby="reference-title"]')).toHaveAttribute('inert');
    await target.scrollIntoViewIfNeeded();
    expect(await horizontalOverflow(page)).toBe(0);
    await page.screenshot({ path: testInfo.outputPath('admin-merge-' + width + '.png') });
    const merging = page.waitForResponse((response) => response.request().method() === 'POST' && response.url().endsWith('/merge'));
    await apply.click();
    expect((await (await merging).json()).data.canonical_id).toBe(main.registry_id);
    await expect(context).not.toBeVisible();
    await openEditor(main.code);
    await expect(context).toContainText('Edited by an administrator');
    await expect(page.locator('textarea[name="labels.fr"]')).toHaveValue('Ingénieur stockage');
    expect(await horizontalOverflow(page)).toBe(0);
});
