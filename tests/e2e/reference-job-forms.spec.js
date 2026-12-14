import { expect, test } from '@playwright/test';
import { sessionHeaders, signIn, selectInterfaceLanguage } from './helpers';
import { anonymousJob, audienceGet, jobFormPath, jsonFrom } from './employer-helpers';
import { openJobPicker, pickJobCategory } from './job-picker';

test('a catalog change reaches vacancy filters, an open editor and the published detail', async ({ page, browser, baseURL, request }) => {
    const adminContext = await browser.newContext({ baseURL });
    const categoryLabel = 'Zoological field research';
    const careerLabel = 'Research field specialist';
    const careerTranslation = 'Lauko tyrimų specialistas';
    const careerCode = 'field-research-specialist';
    const benefitLabel = 'Research equipment budget';
    const benefitCode = 'research-equipment-budget';
    const professionLabel = 'Genetic catalog curator';
    const professionCode = 'genetic-catalog-curator';
    let category;
    try {
        const admin = await adminContext.newPage();
        await signIn(admin, 'admin', '/admin/references');
        const csrf = (await adminContext.cookies()).find(({ name }) => name === 'XSRF-TOKEN');
        const headers = { ...sessionHeaders(admin), 'X-XSRF-TOKEN': decodeURIComponent(csrf.value) };
        const add = async (kind, data) => (await jsonFrom(await admin.request.post(`/api/v1/admin/references/${kind}`, { headers, data }), 201)).data;
        category = await add('categories', { name: categoryLabel });
        await add('experience_levels', { code: careerCode, name: careerLabel, labels: { lt: careerTranslation } });
        await add('benefits', { code: benefitCode, name: benefitLabel });
        await add('professions', { code: professionCode, name: professionLabel });
    } finally {
        await adminContext.close();
    }

    await page.goto('/jobs');
    const trigger = page.getByTestId('occupation-filter-open').first();
    const drawer = page.locator('.job-filter-trigger button:visible');
    await expect(trigger.or(drawer).first()).toBeVisible();
    if (!await trigger.isVisible()) await drawer.click();
    const filter = await openJobPicker(page, trigger);
    await filter.getByRole('searchbox').fill(categoryLabel);
    await expect(filter.getByRole('checkbox', { name: categoryLabel, exact: true })).toHaveAttribute('data-occupation-id', String(category.id));
    await filter.getByTestId('occupation-filter-cancel').click();

    await signIn(page, 'employer', '/employer/jobs/new');
    const { data: options } = await jsonFrom(await audienceGet(page, jobFormPath + '/options'));
    const title = 'Catalog options research vacancy';
    const career = page.locator('#job-form-career_level');
    const language = page.getByTestId('interface-language');
    await page.locator('#job-form-title').fill(title);
    await pickJobCategory(page, categoryLabel);
    await page.getByLabel('Employment type').selectOption(String(options.references.employment_types[0].id));
    await page.getByLabel('Work format').selectOption('remote');
    await career.selectOption({ label: careerLabel });
    try {
        await selectInterfaceLanguage(language, 'lt');
        await expect(career.locator('option:checked')).toHaveText(careerTranslation);
        await expect(career).toHaveValue(careerCode);
        await expect(page.locator('#job-form-title')).toHaveValue(title);
    } finally {
        await selectInterfaceLanguage(language, 'en');
        await expect(page.locator('html')).toHaveAttribute('lang', 'en');
    }

    await page.getByRole('button', { name: 'Continue', exact: true }).click();
    await page.getByRole('textbox', { name: /Detailed description/ }).fill('Help advance ecological research through professional field studies and reliable data collection.');
    await page.getByRole('combobox', { name: 'Benefits', exact: true }).fill(benefitLabel);
    await page.getByRole('option', { name: benefitLabel, exact: true }).click();
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(page.getByRole('article').getByText(benefitLabel, { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Publish vacancy', exact: true }).click();
    await expect(page).toHaveURL(/\/employer\/jobs\/\d+(?:\/_\/|$)/);

    const vacancy = await anonymousJob(request, title);
    const { data: detail } = await jsonFrom(await request.get(`/api/v1/public/jobs/${vacancy.slug}`));
    expect(detail.form).toMatchObject({ career_level: careerCode, benefit_codes: [benefitCode] });
    await page.goto(`/jobs/${vacancy.slug}`);
    await expect(page.getByText(benefitLabel, { exact: true })).toBeVisible();

    await page.goto('/employer/candidate-search');
    await page.getByText('Advanced filters', { exact: true }).click();
    const profession = page.getByRole('combobox', { name: 'Standard profession', exact: true });
    const lookup = page.waitForRequest((call) => {
        const url = new URL(call.url());
        return url.pathname === '/api/v1/public/references/professions' && url.searchParams.get('q') === 'Genetic';
    });
    await profession.fill('Genetic');
    await lookup;
    await page.getByRole('option', { name: professionLabel, exact: true }).click();
    const search = page.waitForResponse((response) => {
        const url = new URL(response.url());
        return url.pathname === '/api/v1/employer/candidate-search' && url.searchParams.get('profession_code') === professionCode;
    });
    await page.getByRole('button', { name: 'Search Candidates', exact: true }).click();
    expect((await search).ok()).toBe(true);
});
