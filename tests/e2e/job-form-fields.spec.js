import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { chooseCountry, signIn } from './helpers';
import { audienceGet, jobFormPath, jsonFrom, responseFor } from './employer-helpers';

test.use({ timezoneId: 'Europe/Vilnius' });

function daysFromNow(days) {
    const date = new Date();
    date.setUTCDate(date.getUTCDate() + days);
    return date.toISOString().slice(0, 10);
}

test('job editor keeps location and working conditions through preview, publication and duplication', async ({ page, request }) => {
    const deadline = daysFromNow(3) + 'T14:35';
    const deadlineTimestamp = await page.evaluate((value) => new Date(value).toISOString(), deadline);
    const expiry = daysFromNow(5);
    const address = 'Vilniaus g. 21';
    await page.setViewportSize({ width: 390, height: 844 });
    await signIn(page, 'employer', '/employer/jobs/new');
    const { data: options } = await jsonFrom(await audienceGet(page, jobFormPath + '/options'));
    await expect(page.getByLabel('Your company')).toHaveValue(String(options.company.id));
    await expect(page.locator('[data-editor-mode]')).toHaveAttribute('data-editor-mode', 'creation');
    await page.locator('#job-form-title').fill('Structured Vacancy Browser');
    await page.getByLabel('Professional category').selectOption(String(options.references.categories[0].id));
    await page.getByLabel('Employment type').selectOption(String(options.references.employment_types[0].id));
    await page.getByLabel('Work format').selectOption('remote');
    await page.getByLabel('Career level').selectOption('senior');
    await page.getByRole('button', { name: 'Continue', exact: true }).click();
    const description = page.getByRole('textbox', { name: /Detailed description/ });
    await description.fill(
        'Build and maintain reliable recruitment services and documentation with the engineering team.',
    );
    await description.press('ControlOrMeta+a');
    await description.press('ControlOrMeta+b');
    await expect(description.locator('strong')).toContainText('Build and maintain');
    await page.getByLabel('Summary', { exact: true }).fill('Build recruitment services.');
    await page.getByLabel('Responsibilities', { exact: true }).fill('Maintain services\nDocument changes');
    await page.getByLabel('Preferred qualifications', { exact: true }).fill('Experience with documentation');
    await page.getByRole('button', { name: 'Continue', exact: true }).click();
    await chooseCountry(page, 'Workplace country', 'Lithuania');
    await page.getByLabel('Work address').fill(address);
    const postal = page.getByLabel('Postal code');
    await postal.fill('SW1A 1AA');
    await page.getByRole('button', { name: /^Save(?: (?:as )?draft)?$/ }).click();
    await expect(postal).toBeFocused();
    await expect(page.getByText('Enter a postal code in the format used by the selected country.').first()).toBeVisible();
    await postal.fill('01119');

    await page.getByRole('button', { name: 'Working conditions', exact: true }).click();
    await page.getByLabel('Schedule type', { exact: true }).selectOption('flexible');
    await page.getByLabel('Application deadline', { exact: true }).fill(deadline);
    await page.getByLabel('Publication ends on', { exact: true }).fill(expiry);
    await page.getByLabel('Probation period', { exact: true }).fill('6');
    await page.getByLabel('Probation unit', { exact: true }).selectOption('weeks');
    await page.getByLabel('Business travel required').check();
    await page.getByLabel('Travel requirement (%)').fill('15');
    await expect(page.getByTestId('job-draft-status')).toHaveText('Draft saved');
    const draftId = new URL(page.url()).searchParams.get('draft_id');
    await page.reload();
    await expect(page.locator('[data-editor-mode]')).toHaveAttribute('data-editor-mode', 'draft');
    await page.getByRole('button', { name: 'Working conditions', exact: true }).click();
    await expect(page.getByLabel('Application deadline', { exact: true })).toHaveValue(deadline);
    await expect(page.getByLabel('Publication ends on', { exact: true })).toHaveValue(expiry);
    const accessibility = await new AxeBuilder({ page }).include('main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(accessibility.violations).toEqual([]);
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    const preview = page.getByRole('article');
    await expect(preview.getByText(address, { exact: true })).toBeVisible();
    await expect(preview.getByText('6 Weeks', { exact: true })).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBe(390);

    await page.getByRole('button', { name: 'Working conditions', exact: true }).click();
    const deadlineField = page.getByLabel('Application deadline', { exact: true });
    await deadlineField.fill(daysFromNow(-1) + 'T14:35');
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    const rejected = responseFor(page, 'POST', `${jobFormPath}/drafts/${draftId}/publish`);
    await page.getByRole('button', { name: 'Publish vacancy', exact: true }).click();
    expect((await rejected).status()).toBe(422);
    await expect(deadlineField).toBeFocused();
    await expect(page.getByText('The application deadline must not be before publication.').first()).toBeVisible();
    await deadlineField.fill(deadline);
    await page.getByRole('button', { name: 'Preview', exact: true }).click();

    const publication = responseFor(page, 'POST', `${jobFormPath}/drafts/${draftId}/publish`);
    await page.getByRole('button', { name: 'Publish vacancy', exact: true }).click();
    const { data: { published_job: job } } = await jsonFrom(await publication);
    const { data: detail } = await jsonFrom(await request.get('/api/v1/public/jobs/' + job.slug));
    expect(detail.form).toMatchObject({
        summary: 'Build recruitment services.',
        responsibilities: ['Maintain services', 'Document changes'],
        preferred_qualifications: ['Experience with documentation'],
        location: { address, postal_code: '01119', country: 'LT' },
        conditions: {
            schedule_type: 'flexible', application_deadline: deadlineTimestamp, probation_period: 6,
            probation_period_unit: 'weeks', business_travel_required: true, travel_percent: 15,
        },
    });
    expect(detail.form.description.content[0].content.some((node) => node.marks?.some((mark) => mark.type === 'bold'))).toBe(true);

    await page.getByRole('link', { name: 'Edit vacancy' }).click();
    await expect(page.locator('[data-editor-mode]')).toHaveAttribute('data-editor-mode', 'editing');
    await expect(page.getByLabel('Your company')).toBeDisabled();
    await page.getByLabel('Job title').fill('Updated structured vacancy');
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    await expect(page.getByRole('article').getByText('Updated structured vacancy', { exact: true })).toBeVisible();
    await page.getByRole('button', { name: 'Save vacancy', exact: true }).click();
    await expect(page.getByRole('heading', { name: /Updated structured vacancy/ })).toBeVisible();
    await expect(page.getByRole('combobox', { name: 'Action', exact: true })).toBeVisible();

    await page.getByRole('combobox', { name: 'Action', exact: true }).selectOption('copy');
    const duplication = responseFor(page, 'POST', `${jobFormPath}/jobs/${job.id}/duplicate`);
    await page.getByRole('button', { name: 'Apply action' }).click();
    const { data: copy } = await jsonFrom(await duplication, 201);
    expect(copy).toMatchObject({
        copied_from_id: job.id, job_id: null, status: 'draft',
        form: { expires_on: null, location: { address }, conditions: { application_deadline: null, probation_period: 6 } },
    });
    await expect(page.getByRole('heading', { name: 'Duplicate vacancy' })).toBeVisible();
    await expect(page.locator('[data-editor-mode]')).toHaveAttribute('data-editor-mode', 'duplication');
});
