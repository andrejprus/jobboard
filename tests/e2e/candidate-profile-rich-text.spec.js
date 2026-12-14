import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { chooseCountry, currentAccount, fixturePng, pdfDocument, registerCandidate, sessionHeaders, signIn, horizontalOverflow, selectInterfaceLanguage, expectPageReadyForContrast } from './helpers';
import { jsonFrom, responseFor } from './employer-helpers';

async function enterBold(page, label, value) {
    const editor = page.getByRole('textbox', { name: label, exact: true });
    await editor.fill(value);
    await editor.press('ControlOrMeta+a');
    await page.locator('.form-field').filter({ has: editor }).getByRole('button', { name: 'Bold', exact: true }).click();
    await expect(editor.locator('strong')).toHaveText(value);
}

test('the mobile profile connects its summary, work preferences, resumes and privacy', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await registerCandidate(page, 'profile-overview@example.test');
    await page.goto('/candidate/profile');
    const main = page.getByRole('main');
    const summary = main.locator('[aria-labelledby="candidate-profile-name"]');
    const sections = main.getByRole('navigation', { name: 'Profile sections' });
    const completeness = summary.getByRole('progressbar', { name: 'Profile completeness' });
    await expect(summary.getByRole('heading', { name: 'Aistė Jonaitė' })).toBeVisible();
    await expect(summary.getByText('Lithuania', { exact: true })).toBeVisible();
    await expect(completeness).toHaveAttribute('value', '0');
    await sections.getByRole('link', { name: 'Professional profile', exact: true }).click();
    await summary.getByRole('button', { name: 'Edit profile' }).click();
    await expect(main.getByLabel('First name', { exact: true })).toBeFocused();

    await sections.getByRole('link', { name: 'Professional profile', exact: true }).click();
    await main.getByLabel('Professional headline', { exact: true }).fill('Accessibility engineer');
    await main.getByRole('button', { name: 'Save changes', exact: true }).click();
    await expect(summary.getByText('Accessibility engineer', { exact: true })).toBeVisible();
    await expect(completeness).toHaveAttribute('value', '11');

    await sections.getByRole('link', { name: 'Work preferences', exact: true }).click();
    await main.getByLabel('Desired job title').fill('Frontend engineer');
    await main.getByLabel('Job search status', { exact: true }).selectOption('open_to_offers');
    await main.getByRole('button', { name: 'Save preferences' }).click();
    await expect(summary.getByText('Open to offers', { exact: true })).toBeVisible();
    await expect(completeness).toHaveAttribute('value', '22');

    await sections.getByRole('link', { name: 'My resumes', exact: true }).click();
    await expect(main.getByRole('heading', { name: 'My resumes', exact: true })).toBeVisible();
    await main.getByRole('button', { name: 'Add resume', exact: true }).click();
    const upload = page.getByRole('dialog', { name: 'Add resume' });
    await upload.locator('#candidate-resume-title').fill('Frontend resume');
    await upload.locator('#candidate-resume-file').setInputFiles({ name: 'frontend.pdf', mimeType: 'application/pdf', buffer: pdfDocument() });
    await upload.getByRole('button', { name: 'Save resume', exact: true }).click();
    await expect(completeness).toHaveAttribute('value', '33');

    await sections.getByRole('link', { name: 'Privacy', exact: true }).click();
    await main.getByLabel('Profile audience').selectOption('private');
    await main.getByRole('button', { name: 'Save privacy settings', exact: true }).click();
    await expect(summary.getByText('Open to offers', { exact: true })).toBeVisible();
    await expect(sections.getByRole('link', { name: 'Privacy', exact: true })).toHaveAttribute('aria-current', 'page');
    expect(await horizontalOverflow(page)).toBe(0);
    await expectPageReadyForContrast(page);
    const audit = await new AxeBuilder({ page }).include('main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(audit.violations).toEqual([]);
});

test('candidate narrative format survives reload and appears in a public profile', async ({ page, browser, baseURL }) => {
    const summary = 'Developer of accessible hiring tools';
    const achievements = 'Improved accessibility in recruitment';
    const recommendations = 'Recommended for collaborative leadership';
    const description = 'Built tools to support hiring';
    const responsibilities = 'Led design reviews';
    await signIn(page, 'seeker', '/candidate/profile?section=professional');
    await enterBold(page, 'Professional summary', summary);
    await enterBold(page, 'Achievements', achievements);
    await enterBold(page, 'Professional recommendations', recommendations);
    const profileSaved = responseFor(page, 'PATCH', '/api/v1/candidate/profile');
    await page.getByRole('button', { name: 'Save changes', exact: true }).click();
    expect((await jsonFrom(await profileSaved)).data.profile.professional_summary).toBe(summary);
    await page.reload();
    await expect(page.getByRole('textbox', { name: 'Professional summary', exact: true }).locator('strong')).toHaveText(summary);

    await page.getByRole('link', { name: 'Work history', exact: true }).click();
    await page.getByRole('button', { name: 'Add position', exact: true }).click();
    await page.getByRole('textbox', { name: 'Company name', exact: true }).fill('Browser fixture company');
    await page.getByRole('combobox', { name: 'Job title', exact: true }).fill('Accessible software developer');
    await page.getByLabel(/Start date/).fill('2020-03-01');
    await enterBold(page, 'Description', description);
    await enterBold(page, 'Responsibilities', responsibilities);
    const workSaved = responseFor(page, 'POST', '/api/v1/candidate/profile/entries');
    await page.getByRole('button', { name: 'Save position', exact: true }).click();
    expect((await jsonFrom(await workSaved, 201)).data.details.responsibilities).toBe(responsibilities);
    await expect(page.locator('.rich-text strong', { hasText: description })).toBeVisible();
    await expect(page.locator('.rich-text strong', { hasText: responsibilities })).toBeVisible();

    const account = await currentAccount(page);
    await page.goto('/candidate/privacy');
    await page.getByLabel('Profile audience').selectOption('public');
    await page.getByLabel('Work history').selectOption('public');
    const privacySaved = responseFor(page, 'PATCH', '/api/v1/candidate/privacy');
    await page.getByRole('button', { name: 'Save privacy settings', exact: true }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Save privacy settings', exact: true }).click();
    await jsonFrom(await privacySaved);

    const guest = await browser.newContext({ baseURL });
    try {
        const visitor = await guest.newPage();
        await visitor.goto(`/candidates/${account.id}`);
        for (const text of [summary, achievements, recommendations, description, responsibilities]) {
            await expect(visitor.locator('.rich-text strong', { hasText: text })).toBeVisible();
        }
        await expect(visitor.getByRole('heading', { name: 'Description', exact: true })).toBeVisible();
        await expect(visitor.getByRole('heading', { name: 'Responsibilities', exact: true })).toBeVisible();
        await expect(visitor.getByRole('heading', { name: 'Professional recommendations', exact: true })).toBeVisible();

        await signIn(visitor, 'employer', `/employer/candidates/${account.id}`);
        await expect(visitor.locator('.rich-text strong', { hasText: description })).toBeVisible();
        await expect(visitor.locator('.rich-text strong', { hasText: responsibilities })).toBeVisible();

        const { data: [company] } = await jsonFrom(await visitor.request.get('/api/v1/employer/companies', { headers: sessionHeaders(visitor) }));
        await page.setViewportSize({ width: 390, height: 844 });
        await page.getByLabel('Work history').selectOption('private');
        const companySearch = page.getByLabel('Find a company');
        await companySearch.fill(company.name);
        await companySearch.press('Enter');
        await page.getByRole('button', { name: `Hide from ${company.name}`, exact: true }).click();
        const marketing = page.getByRole('checkbox', { name: 'Email me Portal Fixture updates and offers (optional)' });
        await marketing.check();
        const restricted = responseFor(page, 'PATCH', '/api/v1/candidate/privacy');
        await page.getByRole('button', { name: 'Save privacy settings', exact: true }).click();
        expect((await jsonFrom(await restricted)).data).toMatchObject({
            field_visibility: { work_history: 'private' }, hidden_company_ids: [company.id], marketing_opt_in: true,
        });
        await visitor.reload();
        await expect(visitor.getByText('Profile unavailable', { exact: true })).toBeVisible();
        await visitor.goto(`/candidates/${account.id}`);
        await expect(visitor.getByText('Profile unavailable', { exact: true })).toBeVisible();

        await expectPageReadyForContrast(page);
        const audit = await new AxeBuilder({ page }).include('main')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        expect(audit.violations).toEqual([]);
        expect(await horizontalOverflow(page)).toBe(0);

        await page.getByRole('button', { name: `${company.name} Remove from hidden companies`, exact: true }).click();
        await page.getByLabel('Work history').selectOption('public');
        await marketing.uncheck();
        const restored = responseFor(page, 'PATCH', '/api/v1/candidate/privacy');
        await page.getByRole('button', { name: 'Save privacy settings', exact: true }).click();
        await page.getByRole('alertdialog').getByRole('button', { name: 'Save privacy settings', exact: true }).click();
        await jsonFrom(await restored);
        await visitor.goto(`/employer/candidates/${account.id}`);
        await expect(visitor.locator('.rich-text strong', { hasText: description })).toBeVisible();
    } finally {
        await guest.close();
    }
});

test('candidate edits personal, contact and regional settings from a mobile profile', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'seeker', '/candidate/profile');
    const main = page.getByRole('main');
    const save = main.getByRole('button', { name: 'Save changes', exact: true });
    const errors = main.getByRole('alert', { name: 'Please check the form and try again.' });
    await main.getByLabel('First name', { exact: true }).fill('Aistė');
    await main.getByLabel('Last name', { exact: true }).fill('Jonaitė');
    const identify = responseFor(page, 'PATCH', '/api/v1/candidate/profile');
    await save.click();
    expect((await jsonFrom(await identify)).data.profile).toMatchObject({ first_name: 'Aistė', last_name: 'Jonaitė' });
    await expect(main.getByRole('status')).toHaveText('Profile saved.');
    await main.getByLabel('Profile photo', { exact: true }).setInputFiles({
        name: 'portrait.png', mimeType: 'image/png',
        buffer: fixturePng,
    });
    const uploaded = responseFor(page, 'POST', '/api/v1/candidate/profile/avatar');
    await page.getByRole('dialog', { name: 'Edit selected image' }).getByRole('button', { name: 'Use edited image' }).click();
    expect((await jsonFrom(await uploaded)).data.profile.avatar).toBe('/api/v1/candidate/profile/avatar');
    await expect(main.getByRole('img', { name: 'Your profile photo' })).toBeVisible();
    const avatar = main.locator('[aria-labelledby="candidate-profile-name"] img[src*="/profile/avatar"]');
    await expect(avatar).toHaveAttribute('src', '/api/v1/candidate/profile/avatar?v=1&w=96');
    await avatar.scrollIntoViewIfNeeded();
    await expect.poll(() => avatar.evaluate((image) => image.complete && image.naturalWidth > 0)).toBe(true);

    await main.getByRole('link', { name: 'Professional profile', exact: true }).click();
    await expect(main.getByRole('combobox', { name: 'Professional headline' }))
        .toHaveAccessibleDescription('Use 150 characters or fewer.');
    const summary = main.getByRole('textbox', { name: 'Professional summary', exact: true });
    await summary.fill('a'.repeat(5001));
    await save.click();
    await expect(errors).toContainText('Use 5000 characters or fewer.');
    await errors.getByRole('button', { name: 'Use 5000 characters or fewer.' }).click();
    await expect(summary).toBeFocused();
    await summary.fill('Platform engineer working on hiring software');
    const professional = responseFor(page, 'PATCH', '/api/v1/candidate/profile');
    await save.click();
    await jsonFrom(await professional);

    await main.getByRole('link', { name: 'Contacts and links', exact: true }).click();
    const phone = main.getByLabel('International phone', { exact: true });
    const github = main.getByLabel('GitHub', { exact: true });
    await main.getByLabel('Professional email', { exact: true }).fill('professional@example.test');
    await phone.fill('+370 600 00000');
    await github.fill('https://github.com.example.test/aiste');
    await expect(github).toHaveAttribute('aria-invalid', 'true');
    await expect(main.locator('#candidate-profile-github_url-error')).toHaveText('Use an address on github.com.');
    await save.click();
    await errors.getByRole('button', { name: /github\.com/i }).click();
    await expect(github).toBeFocused();
    await expect(phone).toHaveValue('+370 600 00000');
    const cookie = (await page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');
    const rejected = await page.request.patch('/api/v1/candidate/profile', {
        headers: { ...sessionHeaders(page), 'X-XSRF-TOKEN': decodeURIComponent(cookie.value) },
        data: { github_url: await github.inputValue() },
    });
    expect(rejected.status()).toBe(422);
    await github.fill('https://github.com/aiste');
    const contacts = responseFor(page, 'PATCH', '/api/v1/candidate/profile');
    await save.click();
    expect((await jsonFrom(await contacts)).data.profile).toMatchObject({
        email: 'professional@example.test', phone: '+37060000000', github_url: 'https://github.com/aiste',
    });

    await main.getByRole('link', { name: 'Location and localization', exact: true }).click();
    await chooseCountry(main, 'Country', 'Lithuania');
    await chooseCountry(main, 'Region', 'Vilnius County');
    await chooseCountry(main, 'City', 'Vilnius');
    await main.getByLabel('Preferred language', { exact: true }).selectOption('lt');
    const localized = responseFor(page, 'PATCH', '/api/v1/candidate/profile');
    await save.click();
    expect((await jsonFrom(await localized)).data.profile).toMatchObject({
        country_code: 'LT', region_id: expect.any(Number), city_id: expect.any(Number), preferred_locale: 'lt',
    });
    await expect(page.locator('html')).toHaveAttribute('lang', 'lt');
    await expect(main.getByRole('heading', { name: 'Vieta ir kalba', exact: true })).toBeVisible();
    await page.reload();
    try {
        await expect(page.locator('html')).toHaveAttribute('lang', 'lt');
        await expect(main.getByRole('heading', { name: 'Vieta ir kalba', exact: true })).toBeVisible();
        await expectPageReadyForContrast(page);
        const audit = await new AxeBuilder({ page }).include('main')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
        expect(audit.violations).toEqual([]);
        expect(await horizontalOverflow(page)).toBe(0);
    } finally {
        await selectInterfaceLanguage(page.getByTestId('interface-language'), 'en');
        await expect(page.locator('html')).toHaveAttribute('lang', 'en');
    }
});

test('a portfolio upload carries its formatted description with the attachment', async ({ page }) => {
    const description = 'An offline accessible design project';
    await signIn(page, 'seeker', '/candidate/profile?section=portfolio');
    await page.getByRole('button', { name: 'Add project', exact: true }).click();
    await page.getByRole('textbox', { name: 'Project title', exact: true }).fill('Portfolio browser fixture');
    await enterBold(page, 'Project description', description);
    await page.locator('input[type="file"][multiple]').setInputFiles({
        name: 'portfolio.pdf', mimeType: 'application/pdf', buffer: pdfDocument(),
    });
    const saved = responseFor(page, 'POST', '/api/v1/candidate/profile/entries');
    await page.getByRole('button', { name: 'Save project', exact: true }).click();
    const { data } = await jsonFrom(await saved, 201);
    expect(data.details.description).toBe(description);
    expect(data.assets[0].name).toBe('portfolio.pdf');
    await expect(page.locator('.rich-text strong', { hasText: description })).toBeVisible();
    await expect(page.getByRole('link', { name: 'portfolio.pdf', exact: true })).toBeVisible();
});

test('candidate replaces a profile cover without discarding identity edits', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await registerCandidate(page, 'profile-cover@example.test');
    await page.goto('/candidate/profile');
    const main = page.getByRole('main');
    const name = main.getByLabel('First name', { exact: true });
    const hero = main.locator('[aria-labelledby="candidate-profile-name"] img[src*="/profile/cover"]');
    const url = '/api/v1/candidate/profile/cover';
    await name.fill('Milda');
    for (const [index, file] of ['architecture-planning', 'aviation-aerospace'].entries()) {
        await main.getByLabel('Profile cover', { exact: true }).setInputFiles('database/data/media/studio/images/' + file + '.webp');
        const uploaded = responseFor(page, 'POST', url);
        await page.getByRole('dialog', { name: 'Edit selected image' }).getByRole('button', { name: 'Use edited image' }).click();
        expect((await jsonFrom(await uploaded)).data.profile.cover_url).toBe(url);
        await expect(hero).toHaveAttribute('src', url + '?v=' + (index + 1) + '&w=320');
        await expect.poll(() => hero.evaluate((image) => image.complete && image.naturalWidth >= 320)).toBe(true);
        await expect(name).toHaveValue('Milda');
    }
    await selectInterfaceLanguage(page.getByTestId('interface-language'), 'lt');
    await expect(hero).toBeVisible();
    await expect(name.or(page.locator('#candidate-profile-first_name'))).toHaveValue('Milda');
    await selectInterfaceLanguage(page.getByTestId('interface-language'), 'en');
    await expect(name).toHaveValue('Milda');
    expect(await horizontalOverflow(page)).toBe(0);
    await page.reload();
    await expect(hero).toBeVisible();
    const deleted = responseFor(page, 'DELETE', url);
    await main.getByRole('button', { name: 'Remove cover', exact: true }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Remove', exact: true }).click();
    expect((await jsonFrom(await deleted)).data.profile).not.toHaveProperty('cover_url');
    await expect(hero).toHaveCount(0);
    await page.reload();
    await expect(name).toBeVisible();
    await expect(hero).toHaveCount(0);
});
