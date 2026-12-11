import { expect, test } from '@playwright/test';
import { horizontalOverflow, selectInterfaceLanguage, signIn } from './helpers';

test('a configured headline label and limit reach the candidate profile through the form registry', async ({ browser, page, baseURL }, testInfo) => {
    await signIn(page, 'admin', '/admin/settings');
    await page.getByLabel('Professional headline label').selectOption('profile_title');
    await page.getByLabel('Maximum length of the professional headline').fill('80');
    const updated = page.waitForResponse((response) => response.url().endsWith('/api/v1/admin/settings') && response.request().method() === 'PATCH');
    await page.getByRole('button', { name: 'Save settings', exact: true }).click();
    expect((await updated).status()).toBe(200);

    const candidate = await browser.newPage({ baseURL, viewport: { width: 390, height: 844 } });
    try {
        await signIn(candidate, 'seeker', '/candidate/profile?section=professional');
        const headline = candidate.getByRole('textbox', { name: 'Profile title' });
        await expect(headline).toHaveAccessibleDescription('Use 80 characters or fewer.');
        await headline.fill('a'.repeat(81));
        const save = candidate.getByRole('button', { name: 'Save changes', exact: true });
        await save.click();
        await expect(headline).toHaveAttribute('aria-invalid', 'true');
        await expect(headline).toBeFocused();

        const value = '🚲'.repeat(80);
        await headline.fill(value);
        const profile = candidate.waitForResponse((response) => response.url().endsWith('/api/v1/candidate/profile') && response.request().method() === 'PATCH');
        await save.click();
        expect((await profile).status()).toBe(200);
        await candidate.reload();
        await expect(headline).toHaveValue(value);
        expect(await horizontalOverflow(candidate)).toBe(0);
        await candidate.screenshot({ path: testInfo.outputPath('professional-form-mobile.png') });

        const languages = candidate.getByRole('banner').getByTestId('interface-language');
        await selectInterfaceLanguage(languages, 'lt');
        await expect(candidate.locator('html')).toHaveAttribute('lang', 'lt');
        await expect(candidate.getByRole('textbox', { name: 'Profilio antraštė' })).toHaveValue(value);
        expect(await horizontalOverflow(candidate)).toBe(0);
        await selectInterfaceLanguage(languages, 'en');
        await expect(headline).toHaveValue(value);
    } finally {
        await candidate.close();
    }
});

test('the configured clear action updates the candidate field without clearing its stored value', async ({ browser, page, baseURL }, testInfo) => {
    await signIn(page, 'admin', '/admin/settings');
    const showClear = page.getByRole('checkbox', { name: 'Show a clear button for the professional headline' });
    const saveSettings = page.getByRole('button', { name: 'Save settings', exact: true });

    async function setClearAction(enabled) {
        await showClear.setChecked(enabled);
        const updated = page.waitForResponse((response) =>
            response.url().endsWith('/api/v1/admin/settings') && response.request().method() === 'PATCH');
        await saveSettings.click();
        const response = await updated;
        expect(response.status()).toBe(200);
        expect((await response.json()).data.candidate_headline_clearable).toBe(enabled);
    }

    await page.getByLabel('Professional headline label').selectOption('headline');
    await setClearAction(false);
    await page.reload();
    await expect(showClear).toBeVisible();
    await expect(showClear).not.toBeChecked();

    const candidate = await browser.newPage({ baseURL, viewport: { width: 390, height: 844 } });
    try {
        await signIn(candidate, 'seeker', '/candidate/profile?section=professional');
        const headline = candidate.getByRole('textbox', { name: 'Professional headline' });
        const field = candidate.locator('.form-field').filter({ has: headline });
        const clear = field.getByRole('button', { name: 'Clear field' });
        const value = 'Senior data engineer';
        await headline.fill(value);
        await expect(clear).toHaveCount(0);
        const profile = candidate.waitForResponse((response) =>
            response.url().endsWith('/api/v1/candidate/profile') && response.request().method() === 'PATCH');
        await candidate.getByRole('button', { name: 'Save changes', exact: true }).click();
        expect((await profile).status()).toBe(200);
        await candidate.reload();
        await expect(headline).toHaveValue(value);
        await expect(clear).toHaveCount(0);

        await setClearAction(true);
        await candidate.reload();
        await expect(headline).toHaveValue(value);
        await expect(clear).toBeVisible();
        await clear.evaluate((button) => button.scrollIntoView({ block: 'center', inline: 'nearest' }));
        await candidate.screenshot({ path: testInfo.outputPath('configured-headline-clear.png') });
        await clear.press('Enter');
        await expect(headline).toHaveValue('');
        await expect(headline).toBeFocused();
        await candidate.reload();
        await expect(headline).toHaveValue(value);
        expect(await horizontalOverflow(candidate)).toBe(0);

        const languages = candidate.getByRole('banner').getByTestId('interface-language');
        await selectInterfaceLanguage(languages, 'lt');
        await expect(candidate.locator('html')).toHaveAttribute('lang', 'lt');
        const localizedHeadline = candidate.getByRole('textbox', { name: 'Profesinė antraštė' });
        await expect(localizedHeadline).toHaveValue(value);
        await expect(candidate.locator('.form-field').filter({ has: localizedHeadline })
            .getByRole('button', { name: 'Išvalyti lauką' })).toBeVisible();
        await selectInterfaceLanguage(languages, 'en');
    } finally {
        await candidate.close();
    }
});

test('configured professional actions appear in the preview and in the candidate editor', async ({ browser, browserName, page, baseURL }, testInfo) => {
    await signIn(page, 'admin', '/admin/settings');
    await page.getByLabel('Professional headline label').selectOption('headline');
    await page.getByRole('checkbox', { name: 'Show a clear button for the professional headline' }).setChecked(true);
    const area = page.getByText('Professional field actions', { exact: true });
    await expect(area).toBeVisible();
    await page.locator('#field-action-copy-headline').setChecked(true);
    await page.locator('#candidate-action-field').selectOption('profession');
    await page.locator('#field-action-clear-profession').setChecked(false);
    await page.locator('#field-action-copy-profession').setChecked(true);
    await page.locator('#candidate-action-field').selectOption('headline');
    await page.locator('#candidate-action-variant').selectOption('outline');
    await page.getByRole('checkbox', { name: 'Show copy before clear' }).setChecked(true);
    await page.locator('#candidate-action-field-variant').selectOption('ghost');
    await page.locator('#candidate-action-field-icon').selectOption('tabler:circle-x');
    await page.locator('#candidate-action-field-tooltip').selectOption('field');
    await page.locator('#candidate-action-field-order').selectOption('after');
    const preview = page.locator('details').filter({ has: page.getByText('Preview', { exact: true }) });
    await preview.locator('summary').click();
    await expect(preview.getByRole('button', { name: 'Copy', exact: true })).toBeVisible();
    const previewClear = preview.getByRole('button', { name: 'Clear field: Professional headline' });
    await expect(previewClear).toHaveAttribute('data-variant', 'ghost');
    await previewClear.focus();
    await expect(page.getByRole('tooltip')).toHaveText('Clear field: Professional headline');
    await expect(previewClear).toBeFocused();
    await preview.screenshot({ path: testInfo.outputPath('professional-field-actions-preview.png') });

    const updated = page.waitForResponse((response) => response.url().endsWith('/api/v1/admin/settings') && response.request().method() === 'PATCH');
    await page.getByRole('button', { name: 'Save settings', exact: true }).click();
    expect((await updated).status()).toBe(200);

    const context = await browser.newContext({ baseURL, viewport: { width: 390, height: 844 } });
    try {
        if (browserName === 'chromium') await context.grantPermissions(['clipboard-read', 'clipboard-write']);
        const candidate = await context.newPage();
        await signIn(candidate, 'seeker', '/candidate/profile?section=professional');
        const headline = candidate.getByRole('textbox', { name: 'Professional headline' });
        const profession = candidate.getByRole('textbox', { name: 'Main profession' });
        await headline.fill('Browser fixture headline');
        await profession.fill('Interaction designer');
        const headlineField = candidate.locator('.form-field').filter({ has: headline });
        const professionField = candidate.locator('.form-field').filter({ has: profession });
        const copy = professionField.getByRole('button', { name: 'Copy', exact: true });
        await expect(copy).toHaveAttribute('data-variant', 'outline');
        await expect(professionField.getByRole('button', { name: 'Clear field' })).toHaveCount(0);
        const headlineActions = headlineField.locator('button[data-input-action]');
        await expect(headlineActions).toHaveCount(2);
        await expect(headlineActions.nth(0)).toHaveAttribute('data-input-action', 'clear');
        await expect(headlineActions.nth(1)).toHaveAttribute('data-input-action', 'copy');
        const headlineClear = headlineField.getByRole('button', { name: 'Clear field: Professional headline' });
        await expect(headlineClear).toHaveAttribute('data-variant', 'ghost');
        await expect(headlineClear.locator('svg')).toHaveClass(/tabler-icon-circle-x/u);
        await copy.press('Space');
        if (browserName === 'chromium') {
            await expect.poll(() => candidate.evaluate(() => navigator.clipboard.readText())).toBe('Interaction designer');
        }
        await expect(profession).toHaveValue('Interaction designer');
        expect(await horizontalOverflow(candidate)).toBe(0);
        await profession.scrollIntoViewIfNeeded();
        await candidate.screenshot({ path: testInfo.outputPath('professional-field-actions.png') });
        const language = candidate.getByRole('banner').getByTestId('interface-language');
        await selectInterfaceLanguage(language, 'lt');
        const localizedClear = candidate.getByRole('button', { name: 'Išvalyti lauką „Profesinė antraštė“' });
        await expect(localizedClear).toBeVisible();
        await localizedClear.press('Enter');
        await expect(candidate.getByRole('textbox', { name: 'Profesinė antraštė' })).toBeFocused();
        await expect(candidate.getByRole('textbox', { name: 'Profesinė antraštė' })).toBeEmpty();
        await selectInterfaceLanguage(language, 'en');
    } finally {
        await context.close();
    }
});

test('vacancy input actions reach the preview and the employer editor', async ({ browser, browserName, page, baseURL }, testInfo) => {
    await signIn(page, 'admin', '/admin/settings');
    const section = page.locator('details').filter({ has: page.locator('summary').filter({ hasText: /^Vacancy field actions$/u }) });
    await section.locator(':scope > summary').click();
    await section.locator('#field-action-clear-title').uncheck();
    await section.locator('#field-action-copy-title').check();
    await section.locator('#job-action-variant').selectOption('outline');
    await section.locator('#job-clear-icon').selectOption('tabler:circle-x');
    await section.locator('#job-action-field-variant').selectOption('ghost');

    const preview = section.locator('details');
    await preview.locator('summary').click();
    await expect(preview.getByRole('button', { name: 'Copy', exact: true })).toBeVisible();
    await expect(preview.getByRole('button', { name: 'Clear field' })).toHaveCount(0);
    await section.getByLabel('Field to configure').selectOption('openings');
    await section.locator('#job-field-action-reset-openings').check();
    await section.locator('#job-action-field-tooltip').selectOption('field');
    await expect(preview.getByRole('button', { name: 'Clear field: Open positions' })).toBeVisible();
    await preview.getByRole('button', { name: 'Restore default' }).press('Enter');
    await expect(preview.getByRole('spinbutton', { name: 'Open positions' })).toHaveValue('1');

    const update = page.waitForResponse((response) =>
        response.url().endsWith('/api/v1/admin/settings') && response.request().method() === 'PATCH');
    await page.getByRole('button', { name: 'Save settings', exact: true }).click();
    expect((await update).ok()).toBe(true);

    const context = await browser.newContext({ baseURL, viewport: { width: 320, height: 900 } });
    try {
        if (browserName === 'chromium') await context.grantPermissions(['clipboard-read', 'clipboard-write']);
        const editor = await context.newPage();
        await signIn(editor, 'employer', '/employer/jobs/new');
        const title = editor.getByRole('textbox', { name: 'Job title' });
        const titleGroup = editor.locator('.form-field').filter({ has: title });
        await title.fill('Accessibility engineer');
        const copy = titleGroup.getByRole('button', { name: 'Copy', exact: true });
        await expect(copy).toHaveAttribute('data-variant', 'ghost');
        await expect(titleGroup.getByRole('button', { name: 'Clear field' })).toHaveCount(0);
        await copy.press('Space');
        if (browserName === 'chromium') {
            await expect.poll(() => editor.evaluate(() => navigator.clipboard.readText())).toBe('Accessibility engineer');
        }

        const openings = editor.getByRole('spinbutton', { name: 'Open positions' });
        const openingGroup = editor.locator('.form-field').filter({ has: openings });
        await openings.fill('8');
        const clear = openingGroup.getByRole('button', { name: 'Clear field: Open positions' });
        await expect(clear).toHaveAttribute('data-variant', 'outline');
        await expect(clear.locator('svg')).toHaveClass(/tabler-icon-circle-x/u);
        await openingGroup.getByRole('button', { name: 'Restore default' }).press('Enter');
        await expect(openings).toHaveValue('1');
        await expect(openings).toBeFocused();
        await expect(openingGroup.getByRole('button', { name: 'Restore default' })).toHaveCount(0);
        expect(await horizontalOverflow(editor)).toBe(0);
        await editor.screenshot({ path: testInfo.outputPath('vacancy-input-actions-320.png') });

        await expect(page.getByRole('status').filter({ hasText: 'Settings saved.' })).toBeVisible();
        await section.getByLabel('Field to configure').selectOption('title');
        await section.locator('#field-action-clear-title').check();
        await section.locator('#job-action-field-variant').selectOption('');
        const changed = page.waitForResponse((response) =>
            response.url().endsWith('/api/v1/admin/settings') && response.request().method() === 'PATCH');
        await page.getByRole('button', { name: 'Save settings', exact: true }).click();
        expect((await changed).ok()).toBe(true);

        await expect(editor.getByTestId('job-draft-status')).toHaveText('Draft saved');
        await editor.getByRole('link', { name: 'My vacancy drafts' }).click();
        await expect(editor).toHaveURL(/\/employer\/jobs\/drafts/u);
        await editor.goBack();
        await expect(title).toHaveValue('Accessibility engineer');
        await expect(titleGroup.getByRole('button', { name: 'Clear field' })).toBeVisible();
        await expect(copy).toHaveAttribute('data-variant', 'outline');
    } finally {
        await context.close();
    }
});
