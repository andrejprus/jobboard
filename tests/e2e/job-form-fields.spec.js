import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { chooseCountry, expectPageReadyForContrast, signIn, horizontalOverflow } from './helpers';
import { audienceGet, jobFormPath, jsonFrom, responseFor } from './employer-helpers';
import { pickJobCategory } from './job-picker';
import { pageAddress } from './page-address';

test.use({ timezoneId: 'Europe/Vilnius' });

function daysFromNow(days) {
    const date = new Date();
    date.setUTCDate(date.getUTCDate() + days);
    return date.toISOString().slice(0, 10);
}

test('job editor keeps location and working conditions through preview, publication and duplication', async ({ page, request }, testInfo) => {
    test.setTimeout(75_000);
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
    await pickJobCategory(page, options.references.categories[0].name);
    await expect(page.locator('#job-form-category_id')).toHaveAttribute('value', String(options.references.categories[0].id));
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

    await page.getByRole('button', { name: 'Add workplace', exact: true }).click();
    const additional = page.getByRole('group', { name: 'Additional workplace 1', exact: true });
    await expect(additional.getByRole('combobox', { name: 'Country', exact: true })).toBeFocused();
    await chooseCountry(additional, 'Country', 'Lithuania');
    await chooseCountry(additional, 'Region', 'Šiauliai County');
    await chooseCountry(additional, 'City', 'Šiauliai');
    await page.getByLabel('Minimum salary', { exact: true }).fill('3500.25');
    await page.getByLabel('Maximum salary', { exact: true }).fill('4900.75');
    await page.getByLabel('Currency', { exact: true }).selectOption('EUR');
    await page.getByLabel('Pay period', { exact: true }).selectOption('monthly');
    await page.getByLabel('Gross or net', { exact: true }).selectOption('gross');

    await page.getByRole('button', { name: 'Working conditions', exact: true }).click();
    await page.getByLabel('Schedule type', { exact: true }).selectOption('flexible');
    await page.getByLabel('Application deadline', { exact: true }).fill(deadline);
    await page.getByLabel('Publication ends on', { exact: true }).fill(expiry);
    await page.getByLabel('Probation period', { exact: true }).fill('6');
    await page.getByLabel('Probation unit', { exact: true }).selectOption('weeks');
    await page.getByLabel('Business travel required').check();
    await page.getByLabel('Travel requirement (%)').fill('15');
    await expect(page.getByTestId('job-draft-status')).toHaveText('Draft saved');
    const draftId = pageAddress(page.url()).searchParams.get('draft_id');
    await page.reload();
    await expect(page.locator('[data-editor-mode]')).toHaveAttribute('data-editor-mode', 'draft');
    await page.getByRole('button', { name: 'Working conditions', exact: true }).click();
    await expect(page.getByLabel('Application deadline', { exact: true })).toHaveValue(deadline);
    await expect(page.getByLabel('Publication ends on', { exact: true })).toHaveValue(expiry);
    await expectPageReadyForContrast(page);
    const accessibility = await new AxeBuilder({ page }).include('main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(accessibility.violations).toEqual([]);
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    const preview = page.getByRole('article');
    await expect(preview.getByText(address, { exact: true })).toBeVisible();
    await expect(preview.getByRole('listitem').filter({ hasText: /^Šiauliai, Lithuania$/ })).toBeVisible();
    await expect(preview.getByText('6 Weeks', { exact: true })).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);
    await page.setViewportSize({ width: 1440, height: 900 });
    const previewSizes = page.getByRole('group', { name: 'Preview width' });
    const desktopWidth = (await preview.boundingBox()).width;
    await previewSizes.getByRole('button', { name: 'Phone view' }).click();
    await expect(preview).toHaveAttribute('data-preview-size', 'phone');
    expect((await preview.boundingBox()).width).toBeLessThan(desktopWidth);
    await previewSizes.getByRole('button', { name: 'Tablet view' }).click();
    await expect(preview).toHaveAttribute('data-preview-size', 'tablet');
    await expect(preview.getByText(address, { exact: true })).toBeVisible();
    await page.setViewportSize({ width: 390, height: 844 });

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

    await page.getByRole('button', { name: 'Description', exact: true }).click();
    await description.fill('Short description.');
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    const invalidDescription = responseFor(page, 'POST', `${jobFormPath}/drafts/${draftId}/publish`);
    await page.getByRole('button', { name: 'Publish vacancy', exact: true }).click();
    expect((await invalidDescription).status()).toBe(422);
    await expect(description).toBeFocused();
    await expect(description).toHaveAttribute('aria-invalid', 'true');
    await expect(description).toHaveText('Short description.');
    await description.fill('Build and maintain reliable recruitment services and documentation with the engineering team.');
    await page.getByRole('button', { name: 'Preview', exact: true }).click();

    const publication = responseFor(page, 'POST', `${jobFormPath}/drafts/${draftId}/publish`);
    await page.getByRole('button', { name: 'Publish vacancy', exact: true }).click();
    const { data: { published_job: job } } = await jsonFrom(await publication);
    const { data: detail } = await jsonFrom(await request.get('/api/v1/public/jobs/' + job.slug));
    expect(detail.form).toMatchObject({
        summary: 'Build recruitment services.',
        salary: { min: '3500.25', max: '4900.75', currency: 'EUR', period: 'monthly', basis: 'gross' },
        responsibilities: ['Maintain services', 'Document changes'],
        preferred_qualifications: ['Experience with documentation'],
        location: { address, postal_code: '01119', country: 'LT' },
        additional_locations: [{ city_name: 'Šiauliai', country: 'LT' }],
        conditions: {
            schedule_type: 'flexible', application_deadline: deadlineTimestamp, probation_period: 6,
            probation_period_unit: 'weeks', business_travel_required: true, travel_percent: 15,
        },
    });
    expect(detail.form.description.content[0].content.some((node) => node.marks?.some((mark) => mark.type === 'bold'))).toBe(true);

    const visitor = await page.context().newPage();
    try {
        await visitor.setViewportSize({ width: 320, height: 800 });
        await visitor.goto('/jobs/' + job.slug);
        const workplaces = visitor.getByRole('region', { name: 'Workplace', exact: true });
        await expect(workplaces.getByRole('listitem').filter({ hasText: /^Šiauliai, Lithuania$/ })).toBeVisible();
        const layout = await visitor.evaluate(() => ({
            width: document.documentElement.scrollWidth,
            availableWidth: document.documentElement.clientWidth,
            overflow: [...document.querySelectorAll('body *')]
                .filter(element => element.getBoundingClientRect().right > document.documentElement.clientWidth + 1)
                .slice(0, 12).map(element => ({ element: element.tagName, class: element.getAttribute('class') })),
        }));
        const screenshot = testInfo.outputPath('additional-workplaces-320.png');
        await workplaces.screenshot({ path: screenshot, animations: 'disabled' });
        await testInfo.attach('additional-workplaces-320', { path: screenshot, contentType: 'image/png' });
        expect(layout.width, JSON.stringify(layout.overflow)).toBeLessThanOrEqual(layout.availableWidth);
    } finally {
        await visitor.close();
    }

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
        form: { expires_on: null, location: { address }, additional_locations: [{ city_name: 'Šiauliai', country: 'LT' }],
            conditions: { application_deadline: null, probation_period: 6 } },
    });
    await expect(page.getByRole('heading', { name: 'Duplicate vacancy' })).toBeVisible();
    await expect(page.locator('[data-editor-mode]')).toHaveAttribute('data-editor-mode', 'duplication');
    await page.getByRole('button', { name: 'Location and pay', exact: true }).click();
    const removal = responseFor(page, 'PATCH', `${jobFormPath}/drafts/${copy.id}`);
    await page.getByRole('button', { name: 'Remove Additional workplace 1', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Add workplace', exact: true })).toBeFocused();
    expect((await jsonFrom(await removal)).data.form.additional_locations).toEqual([]);
    await expect(page.getByRole('group', { name: 'Additional workplace 1', exact: true })).toHaveCount(0);

    await page.getByLabel('Minimum salary', { exact: true }).fill('');
    await page.getByLabel('Maximum salary', { exact: true }).fill('');
    await page.getByLabel('Negotiable salary', { exact: true }).check();
    await page.getByRole('button', { name: 'Preview', exact: true }).click();
    const copyPublication = responseFor(page, 'POST', `${jobFormPath}/drafts/${copy.id}/publish`);
    await page.getByRole('button', { name: 'Publish vacancy', exact: true }).click();
    const { data: { published_job: publishedCopy } } = await jsonFrom(await copyPublication);
    const { data: copyDetail } = await jsonFrom(await request.get(`/api/v1/public/jobs/${publishedCopy.slug}`));
    expect(copyDetail).toMatchObject({ salary_range: null, form: { salary: { negotiable: true } } });
    await page.goto(`/jobs/${publishedCopy.slug}`);
    await expect(page.getByTestId('job-salary')).toHaveText('Negotiable salary');
});

test('job editor keeps section feedback and preserves changes when another tab saves first', async ({ page, context }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await signIn(page, 'employer', '/employer/jobs/new');
    const navigation = page.getByRole('navigation', { name: 'Progress' });
    const basics = navigation.getByRole('button', { name: 'Vacancy details', exact: true });
    const description = navigation.getByRole('button', { name: 'Description', exact: true });
    const title = page.getByRole('combobox', { name: 'Job title', exact: true });
    await page.getByRole('button', { name: 'Continue', exact: true }).click();
    await expect(title).toBeFocused();
    await expect(basics).toHaveAccessibleDescription(/Fields to review/);
    await basics.focus();
    await page.keyboard.press('ArrowDown');
    await expect(description).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(description).toHaveAttribute('aria-current', 'step');
    await expect(basics).toHaveAccessibleDescription(/Fields to review/);
    await expect(page.getByRole('region', { name: 'Description', exact: true })).toBeFocused();
    await expect(page.getByRole('button', { name: 'Back', exact: true })).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);

    await basics.click();
    await title.fill('Initial draft title');
    await expect(page.getByTestId('job-draft-status')).toHaveText('Draft saved');
    const savedTime = page.getByTestId('job-draft-saved-at');
    await expect(savedTime).toHaveAttribute('datetime', /^\d{4}-\d{2}-\d{2}T/);
    const draftId = pageAddress(page.url()).searchParams.get('draft_id');
    expect(draftId).toBeTruthy();

    const second = await context.newPage();
    try {
        await second.goto(page.url());
        await second.getByRole('combobox', { name: 'Job title', exact: true }).fill('Change saved in the second tab');
        await expect(second.getByTestId('job-draft-status')).toHaveText('Draft saved');

        await page.setViewportSize({ width: 1440, height: 900 });
        const staleWrite = responseFor(page, 'PATCH', `${jobFormPath}/drafts/${draftId}`);
        await title.fill('Unsaved change in this tab');
        expect((await staleWrite).status()).toBe(409);
        const reload = page.getByTestId('job-draft-reload');
        await expect(reload).toBeVisible();
        await expect(page.getByRole('button', { name: 'Save draft', exact: true })).toBeDisabled();
        await expect(title).toHaveValue('Unsaved change in this tab');

        await reload.click();
        const prompt = page.getByRole('alertdialog');
        await expect(prompt.getByRole('button', { name: 'Cancel' })).toBeFocused();
        await page.keyboard.press('Escape');
        await expect(title).toHaveValue('Unsaved change in this tab');
        await reload.click();
        await prompt.getByRole('button', { name: 'Discard changes', exact: true }).click();
        await expect(title).toHaveValue('Change saved in the second tab');
        await expect(reload).toHaveCount(0);
        await expect(basics).toHaveAccessibleDescription('Section saved');
        const panel = await page.getByRole('region', { name: 'Vacancy details', exact: true }).boundingBox();
        const rail = await navigation.boundingBox();
        expect(panel.x).toBeGreaterThan(rail.x + rail.width);
    } finally {
        await second.close();
    }
});
