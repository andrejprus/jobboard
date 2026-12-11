import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { horizontalOverflow, signIn } from './helpers';

test('employer can look up a certificate outside the suggested list and review qualification requirements', async ({ browserName, page }, testInfo) => {
    const sizes = {
        chromium: { width: 1440, height: 900 },
        firefox: { width: 768, height: 1024 },
        webkit: { width: 390, height: 844 },
    };
    await page.setViewportSize(sizes[browserName]);
    await signIn(page, 'employer', '/employer/jobs/new');
    await page.getByRole('textbox', { name: 'Job title', exact: true }).fill('Senior building architect');
    await page.getByRole('combobox', { name: 'Professional category', exact: true }).selectOption({ label: 'Architecture and planning' });
    await page.getByLabel('Subcategory', { exact: true }).selectOption({ label: 'Building architecture' });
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
    if (browserName !== 'firefox') {
        const audit = await new AxeBuilder({ page }).include('main')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        expect(audit.violations.map(({ id, nodes }) => ({ id, targets: nodes.map(({ target }) => target) }))).toEqual([]);
    }
    await page.getByRole('heading', { name: 'Qualifications', exact: true }).scrollIntoViewIfNeeded();
    await page.screenshot({ path: testInfo.outputPath('occupation-qualifications.png') });
    await tag('Required certifications').scrollIntoViewIfNeeded();
    await page.screenshot({ path: testInfo.outputPath('occupation-certifications.png') });
});

test('administrator edits an additional occupation branch and sees it after reload', async ({ page }) => {
    await signIn(page, 'admin', '/admin/references');
    const branch = 'Open source development · Software development';
    const locateEditor = async () => {
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.getByRole('combobox', { name: 'Reference list' }).selectOption('professions');
        await page.getByRole('searchbox', { name: 'Search', exact: true }).fill('backend-developer');
        await page.getByRole('row').filter({
            has: page.getByRole('cell', { name: 'backend-developer', exact: true }),
        }).getByRole('button', { name: 'Edit', exact: true }).click();
        await page.getByRole('button', { name: 'Occupation links', exact: true }).click();
        await page.setViewportSize({ width: 440, height: 900 });
    };

    await locateEditor();
    const search = page.getByRole('combobox', { name: 'Find linked entries', exact: true });
    const save = page.getByRole('button', { name: 'Save links', exact: true });
    await expect(save).toBeDisabled();
    await search.fill('Open source development');
    await page.getByRole('option', { name: branch, exact: true }).click();
    await save.click();
    await expect(page.getByText('Links saved', { exact: true })).toBeVisible();
    await page.reload();
    await locateEditor();
    await page.getByRole('button', { name: `Remove ${branch}`, exact: true }).click();
    await save.click();
    await expect(page.getByText('Links saved', { exact: true })).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);
});

test('occupation tree clears dependent selections and keeps independently selected skills', async ({ browserName, page }, testInfo) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'employer', '/employer/jobs/new');
    await page.getByRole('textbox', { name: 'Job title', exact: true }).fill('Senior server engineer');
    const category = page.getByRole('combobox', { name: 'Professional category', exact: true });
    const branch = page.getByLabel('Subcategory', { exact: true });
    const occupation = page.getByRole('combobox', { name: 'Profession', exact: true });
    const specialization = page.getByRole('combobox', { name: 'Specialization', exact: true });
    await expect(occupation).toBeDisabled();
    await category.selectOption({ label: 'Software development' });
    await branch.selectOption({ label: 'Backend development' });
    await occupation.fill('Backend');
    await page.getByRole('option', { name: 'Backend developer', exact: true }).click();
    await specialization.fill('Laravel');
    await page.getByRole('option', { name: 'Laravel developer', exact: true }).click();
    await expect(page.getByTestId('job-draft-status')).toHaveText('Draft saved');
    // The local Firefox runner crashes while evaluating axe. Keep its interaction checks in the same fixture.
    if (browserName !== 'firefox') {
        const audit = await new AxeBuilder({ page }).include('main')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        expect(audit.violations.map(({ id, nodes }) => ({ id, targets: nodes.map(({ target }) => target) }))).toEqual([]);
    }
    await page.screenshot({ path: testInfo.outputPath('occupation-tree-mobile.png') });
    await page.reload();
    await expect(occupation).toHaveValue('Backend developer');
    await expect(specialization).toHaveValue('Laravel developer');

    await page.getByRole('button', { name: 'Qualifications', exact: true }).click();
    await page.getByText('Suggested skills', { exact: true }).click();
    await page.getByRole('button', { name: 'PHP', exact: true }).click();
    const certificate = page.getByRole('combobox', { name: 'Required certifications', exact: true });
    await certificate.fill('Kubernetes');
    await page.getByRole('option', { name: 'Certified Kubernetes Application Developer', exact: true }).click();

    await page.getByRole('button', { name: 'Vacancy details', exact: true }).click();
    await branch.selectOption({ label: 'Frontend development' });
    await expect(occupation).toHaveValue('');
    await expect(specialization).toBeDisabled();
    await occupation.fill('Frontend');
    await page.getByRole('option', { name: 'Frontend developer', exact: true }).click();
    await page.locator('.form-field').filter({ has: category }).locator('button[data-input-action=clear]').press('Enter');
    await expect(category).toBeFocused();
    await expect(branch).toBeDisabled();
    await expect(occupation).toBeDisabled();
    await expect(specialization).toBeDisabled();

    await page.getByRole('button', { name: 'Qualifications', exact: true }).click();
    await expect(page.getByText('The occupation changed. Review the skills you selected.', { exact: true })).toBeVisible();
    await expect(page.getByText('PHP', { exact: true })).toBeVisible();
    await expect(page.getByRole('button', { name: 'Remove Certified Kubernetes Application Developer', exact: true })).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);

    await page.setViewportSize({ width: 1440, height: 900 });
    await page.getByRole('button', { name: 'Vacancy details', exact: true }).click();
    await category.selectOption({ label: 'Software development' });
    await branch.selectOption({ label: 'Frontend development' });
    await occupation.fill('Frontend');
    await page.getByRole('option', { name: 'Frontend developer', exact: true }).click();
    expect(await horizontalOverflow(page)).toBe(0);
    await page.screenshot({ path: testInfo.outputPath('occupation-tree-desktop.png') });
});
