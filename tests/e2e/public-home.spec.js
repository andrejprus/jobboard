import { expect, test } from '@playwright/test';

test('the public home searches by all selected filters and provides real shortcuts at narrow widths', async ({ page }) => {
    const outcome = await page.request.get('/api/v1/public/jobs?q=Platform%20Engineer%20E2E');
    expect(outcome.ok()).toBe(true);
    const { data: [job] } = await outcome.json();
    const totals = await page.request.get('/api/v1/public/home');
    expect(totals.ok()).toBe(true);
    const { data: home } = await totals.json();

    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/');
    await expect(page.getByRole('heading', { name: 'Latest vacancies' })).toBeVisible();
    await expect(page.getByRole('heading', { name: 'Companies hiring now' })).toBeVisible();
    await expect(page.getByText(`${home.total_jobs} open vacancies`, { exact: true }).first()).toBeVisible();

    const faq = page.getByRole('button', { name: 'Can I browse without an account?' });
    await faq.focus();
    await page.keyboard.press('Enter');
    await expect(faq).toHaveAttribute('aria-expanded', 'true');
    await expect(page.getByText('Public vacancies and company pages are available without signing in.')).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(390);

    const form = page.getByRole('form', { name: 'Vacancy search' });
    await form.getByLabel('Profession or skill').fill('Platform Engineer E2E');
    const location = form.getByRole('combobox', { name: 'Location' });
    await location.fill('Vilnius');
    await expect(form.getByRole('option', { name: /^Vilnius,/ })).toBeVisible();
    await form.getByRole('option', { name: /^Vilnius,/ }).click();
    await expect(form.getByLabel('Category', { exact: true })).toBeHidden();
    await form.getByRole('button', { name: 'Search filters' }).click();
    await form.getByLabel('Category', { exact: true }).selectOption(String(job.category_id));
    await form.getByLabel('Job Type').selectOption(String(job.job_type_id));
    await form.getByLabel('Work format').selectOption('hybrid');
    await form.getByRole('button', { name: 'Browse jobs' }).click();
    await expect(page).toHaveURL(/\/jobs\?/);
    const parameters = new URL(page.url()).searchParams;
    expect(Object.fromEntries(parameters)).toMatchObject({
        q: 'Platform Engineer E2E', country_code: 'LT', category_id: String(job.category_id),
        employment_type: String(job.job_type_id), work_mode: 'hybrid',
    });
    expect(Number(parameters.get('city_id'))).toBeGreaterThan(0);
    await expect(page.getByRole('heading', { name: job.title, exact: true })).toBeVisible();

    await page.goto('/');
    await page.getByRole('link', { name: /^Vilnius, LT/ }).click();
    await expect(page.getByRole('heading', { name: job.title, exact: true })).toBeVisible();
});
