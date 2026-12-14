import { readFile } from 'node:fs/promises';
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { expectPageReadyForContrast, chooseCountry, pdfDocument, registerCandidate, signIn, horizontalOverflow, selectInterfaceLanguage } from './helpers';
import { matchesPage } from './page-address';

const wcag = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];
const widths = [320, 360, 375, 390, 414, 480, 640, 768, 1024, 1280, 1440, 1920, 2560];
const candidateEmail = 'candidate-onboarding@example.test';
const candidatePassword = 'Candidate browser verification fixture';

function step(page, name) {
    return page.getByRole('main').getByRole('navigation', { name: 'Getting started', exact: true })
        .getByRole('button', { name, exact: true });
}

function activity(button) {
    return button.locator('..');
}

test('a candidate continues from registration, edits the real profile and resumes in another session', async ({ browser, page }, testInfo) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await registerCandidate(page, candidateEmail);
    await page.getByRole('link', { name: 'Continue to your workspace', exact: true }).click();
    await expect(page).toHaveURL(/\/candidate\/onboarding$/);
    const main = page.getByRole('main');
    await expect(main.getByRole('heading', { name: 'Getting started', level: 1 })).toBeVisible();
    await expect(main.getByRole('progressbar', { name: 'Setup progress' })).toBeVisible();
    await expect(activity(step(page, 'Location'))).toContainText('Done');
    await expect(step(page, 'Main profession')).toHaveAttribute('aria-current', 'step');

    await main.getByRole('link', { name: 'Open settings' }).click();
    await expect(page).toHaveURL(matchesPage(({ pathname, searchParams }) => pathname === '/candidate/profile' && searchParams.get('section') === 'professional'));
    await main.getByLabel('Main profession', { exact: true }).fill('Accessibility engineer');
    const saved = page.waitForResponse((response) =>
        response.url().endsWith('/api/v1/candidate/profile') && response.request().method() === 'PATCH');
    await main.getByRole('button', { name: 'Save changes', exact: true }).click();
    expect((await saved).ok()).toBe(true);
    await main.getByRole('link', { name: 'Return to setup' }).click();
    await expect(activity(step(page, 'Main profession'))).toContainText('Done');
    await step(page, 'Skills').focus();
    await page.keyboard.press('Enter');
    await expect(step(page, 'Skills')).toHaveAttribute('aria-current', 'step');
    await main.getByRole('button', { name: 'Skip this step' }).click();
    await expect(activity(step(page, 'Skills'))).toContainText('Skipped');
    await expect(step(page, 'Work preferences')).toHaveAttribute('aria-current', 'step');
    expect(await horizontalOverflow(page)).toBe(0);
    await expectPageReadyForContrast(page);
    expect((await new AxeBuilder({ page }).include('main').withTags(wcag).analyze()).violations).toEqual([]);
    await page.screenshot({ path: testInfo.outputPath('candidate-320.png'), fullPage: true });

    const other = await browser.newContext();
    try {
        const resumed = await other.newPage();
        await resumed.goto('/login?redirect=%2Fcandidate%2Fonboarding');
        await resumed.getByLabel('Email address').fill(candidateEmail);
        await resumed.locator('#password').fill(candidatePassword);
        await resumed.getByRole('button', { name: 'Sign in', exact: true }).click();
        await expect(step(resumed, 'Work preferences')).toHaveAttribute('aria-current', 'step');
        await expect(activity(step(resumed, 'Main profession'))).toContainText('Done');
        await expect(activity(step(resumed, 'Skills'))).toContainText('Skipped');
        await step(resumed, 'Privacy').click();
        await resumed.getByRole('main').getByRole('link', { name: 'Open settings' }).click();
        await expect(resumed).toHaveURL('/candidate/privacy/_/setup/1');
        await resumed.getByRole('main').getByRole('link', { name: 'Return to setup' }).click();
        await resumed.getByRole('button', { name: 'I reviewed my privacy settings' }).click();
        await expect(activity(step(resumed, 'Privacy'))).toContainText('Done');
        for (const optional of ['Work preferences', 'Expected salary', 'My resumes']) {
            await step(resumed, optional).click();
            await expect(step(resumed, optional)).toHaveAttribute('aria-current', 'step');
            await resumed.getByRole('button', { name: 'Skip this step' }).click();
            await expect(activity(step(resumed, optional))).toContainText('Skipped');
        }
        await resumed.getByRole('button', { name: 'Finish setup' }).click();
        await expect(resumed.getByRole('heading', { name: 'Setup complete' })).toBeVisible();
        await resumed.reload();
        await expect(resumed.getByRole('heading', { name: 'Setup complete' })).toBeVisible();
    } finally {
        await other.close();
    }
});

test('employer setup opens the company forms and submits a document without granting verification', async ({ page }, testInfo) => {
    await signIn(page, 'team-employer', '/employer/onboarding');
    await page.setViewportSize({ width: 1440, height: 900 });
    const main = page.getByRole('main');
    await expect(main.getByRole('heading', { name: 'Getting started', level: 1 })).toBeVisible();
    await expect(activity(step(page, 'Public identity'))).toContainText('Done');
    const details = step(page, 'Company details');
    await expect(details.locator('svg')).toBeVisible();
    await details.focus();
    await page.keyboard.press('ArrowDown');
    await expect(step(page, 'Location')).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(step(page, 'Location')).toHaveAttribute('aria-current', 'step');
    await page.reload();
    await expect(step(page, 'Location')).toHaveAttribute('aria-current', 'step');
    await main.getByRole('link', { name: 'Open settings' }).click();
    await expect(page.locator('#company-location')).toBeFocused();
    await main.getByRole('link', { name: 'Return to setup' }).click();
    await details.click();
    await main.getByRole('link', { name: 'Open settings' }).click();
    await expect(page).toHaveURL(matchesPage(({ pathname, searchParams }) => pathname === '/employer/company' && searchParams.get('focus') === 'legal'));
    await expect(page.locator('#company-legal-details')).toBeFocused();
    await page.getByLabel('Legal name', { exact: true }).fill('Recruiting Browser Company Ltd');
    await chooseCountry(page, 'Country', 'Lithuania');
    const companySaved = page.waitForResponse((response) =>
        /\/api\/v1\/employer\/company\?/.test(response.url()) && response.request().method() === 'PATCH');
    await page.getByRole('button', { name: 'Save company profile', exact: true }).click();
    expect((await companySaved).ok()).toBe(true);
    await main.getByRole('link', { name: 'Return to setup' }).click();
    await expect(activity(step(page, 'Company details'))).toContainText('Done');
    await step(page, 'Verification documents').click();
    await main.getByRole('link', { name: 'Open settings' }).click();

    const document = { name: 'onboarding-verification.pdf', mimeType: 'application/pdf', buffer: pdfDocument() };
    await page.locator('#company-verification-documents input[type=file]').setInputFiles(document);
    const uploaded = page.waitForResponse((response) =>
        response.url().includes('/verification-documents') && response.request().method() === 'POST');
    await page.getByRole('button', { name: 'Upload file', exact: true }).click();
    expect((await uploaded).ok()).toBe(true);
    await expect(page.getByText('onboarding-verification.pdf', { exact: true })).toBeVisible();
    await main.getByRole('link', { name: 'Return to setup' }).click();
    await expect(activity(step(page, 'Verification documents'))).toContainText('Documents submitted');
    await expect(activity(step(page, 'Verification documents'))).not.toContainText('Verified');
    await page.setViewportSize({ width: 360, height: 760 });
    await step(page, 'First vacancy').click();
    await expect(main.getByRole('heading', { name: 'First vacancy' })).toBeInViewport();
    await page.screenshot({ path: testInfo.outputPath('employer-360.png') });
    await page.setViewportSize({ width: 1440, height: 900 });
    await expect(main.getByRole('link', { name: 'Post a job', exact: true })).toHaveAttribute('href', /\/employer\/jobs\/new\/_\/setup\/1\/company_id\/\d+$/);
    expect(await horizontalOverflow(page)).toBe(0);
    await expectPageReadyForContrast(page);
    expect((await new AxeBuilder({ page }).include('main').withTags(wcag).analyze()).violations).toEqual([]);
    await page.screenshot({ path: testInfo.outputPath('employer-1440.png'), fullPage: true });
});

test('both onboarding layouts fit the supported widths and render active locales', async ({ browser, baseURL }) => {
    for (const [role, account] of [['candidate', 'seeker'], ['employer', 'team-employer']]) {
        const context = await browser.newContext({ baseURL });
        try {
            const page = await context.newPage();
            await signIn(page, account, `/${role}/onboarding`);
            const heading = page.getByRole('main').getByRole('heading', { level: 1 });
            await expect(heading).toHaveText('Getting started');
            await expect(page.getByRole('progressbar', { name: 'Setup progress' })).toBeVisible();
            for (const width of widths) {
                await page.setViewportSize({ width, height: 900 });
                await expect.poll(() => horizontalOverflow(page)).toBe(0);
            }

            const response = await page.request.get('/api/v1/public/languages');
            expect(response.ok()).toBe(true);
            const { data: languages } = await response.json();
            expect(languages.length).toBeGreaterThanOrEqual(12);
            await page.setViewportSize({ width: 320, height: 900 });
            for (const { code } of languages) {
                const catalog = JSON.parse(await readFile(new URL(`../../resources/js/localization/locales/${code}.json`, import.meta.url), 'utf8'));
                await selectInterfaceLanguage(page.getByTestId('interface-language'), code);
                await expect(page.locator('html')).toHaveAttribute('lang', code);
                await expect(heading).toHaveText(catalog['onboarding.title']);
                await expect(page.getByRole('progressbar', { name: catalog['onboarding.progress'] })).toBeVisible();
                await expect.poll(() => horizontalOverflow(page)).toBe(0);
            }
        } finally {
            await context.close();
        }
    }
});
