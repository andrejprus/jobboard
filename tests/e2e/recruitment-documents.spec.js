import { readFileSync } from 'node:fs';
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { anonymousJob, audienceGet, jsonFrom, publishFixtureVacancy, responseFor } from './employer-helpers';
import { horizontalOverflow, pdfDocument, selectInterfaceLanguage, sessionHeaders, signIn } from './helpers';

const panelSelector = '[data-test="recruitment-documents"][data-subject="job"]';

test.use({ serviceWorkers: 'block' });

async function roleFixture(page) {
    const { data } = await jsonFrom(await page.request.get('/api/v1/public/jobs?q=Platform+Engineer+E2E'));
    const record = data.find((job) => job.title === 'Platform Engineer E2E');
    expect(record).toBeTruthy();
    return record;
}

async function accessibility(page, selector) {
    await page.locator(selector).scrollIntoViewIfNeeded();
    await page.evaluate(() => document.fonts.ready.then(() => undefined));
    const audit = await new AxeBuilder({ page }).include(selector)
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(audit.violations).toEqual([]);
    await expect(page.locator(selector).locator('iframe')).toHaveCount(0);
    await expect(page.locator('form form')).toHaveCount(0);
    expect(await horizontalOverflow(page)).toBe(0);
}

// Browser fixtures use production settings. Attach ordinary documents through
// the employer API here and verify that seeded demonstration files stay hidden.
async function attach(page, url, purpose, name) {
    const csrf = (await page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');
    const response = await page.request.post(url, {
        headers: { ...sessionHeaders(page), 'X-XSRF-TOKEN': decodeURIComponent(csrf.value) },
        multipart: { name, purpose, file: { name: 'brief.pdf', mimeType: 'application/pdf', buffer: pdfDocument() } },
    });
    return (await jsonFrom(response, 201)).data;
}

test('employer can inspect an accessible attachment list and cancel the upload dialog', async ({ browser, baseURL }, testInfo) => {
    const isolated = await browser.newContext({ baseURL, viewport: testInfo.project.use.viewport, serviceWorkers: 'block' });
    try {
        const page = await isolated.newPage();
        const job = await roleFixture(page);
        await signIn(page, 'employer', '/employer/jobs/' + job.id);
        const url = '/api/v1/auth/recruitment-documents/job/' + job.id;
        await attach(page, url, 'screening_questions', 'Questions for reviewers');
        const panel = page.locator(panelSelector);
        await panel.getByRole('button', { name: 'View documents' }).press('Enter');
        const add = panel.getByRole('button', { name: 'Add document' });
        await add.waitFor();
        await accessibility(page, panelSelector);
        await expect(panel.getByRole('link', { name: 'Download · Questions for reviewers' })).toBeVisible();
        await add.press('Enter');
        const dialog = page.getByRole('dialog', { name: 'Add document' });
        await expect(dialog.getByRole('textbox', { name: 'Document name' })).toBeFocused();
        await accessibility(page, '[role="dialog"]');
        await page.keyboard.press('Escape');
        await expect(add).toBeFocused();
    } finally {
        await isolated.close();
    }
});

test('published job exposes two uploaded PDFs and keeps screening material private', async ({ page, browser, baseURL }) => {
    const job = await roleFixture(page);
    const url = '/api/v1/public/jobs/' + job.id + '/documents';
    const owner = await browser.newContext({ baseURL });
    let internal;
    try {
        const editor = await owner.newPage();
        await signIn(editor, 'employer', '/employer/jobs/' + job.id);
        const privateUrl = '/api/v1/auth/recruitment-documents/job/' + job.id;
        const existing = await jsonFrom(await audienceGet(editor, privateUrl));
        expect(existing.data.some((item) => item.is_sample)).toBe(false);
        await attach(editor, privateUrl, 'job_description', 'Role summary');
        await attach(editor, privateUrl, 'test_assignment', 'Practical exercise');
        internal = await attach(editor, privateUrl, 'screening_questions', 'Questions for reviewers');
    } finally {
        await owner.close();
    }
    const response = responseFor(page, 'GET', url);
    await page.goto('/jobs/' + job.slug);
    const list = await jsonFrom(await response);
    expect(list.meta.purposes).toEqual([]);
    expect(list.data.map((item) => item.purpose).sort()).toEqual(['job_description', 'test_assignment']);
    const panel = page.locator(panelSelector);
    await expect(panel.getByRole('heading', { name: 'Attached documents' })).toBeVisible();
    await expect(panel.getByRole('button')).toHaveCount(0);
    await expect(panel.getByRole('link', { name: /Download/ })).toHaveCount(2);
    await expect(panel.getByText('Screening questions')).toHaveCount(0);
    await accessibility(page, panelSelector);
    for (const document of list.data) {
        expect(document).toMatchObject({ is_sample: false, mime: 'application/pdf', can_update: false, can_delete: false });
        const link = panel.getByRole('link', { name: 'Download · ' + document.name });
        await expect(link).toHaveAttribute('href', document.download_url);
        const [download] = await Promise.all([page.waitForEvent('download'), link.click()]);
        expect(download.suggestedFilename()).toMatch(/\.pdf$/i);
        expect(await download.failure()).toBeNull();
        const file = await page.request.get(document.download_url);
        expect(file.headers()['content-type']).toBe('application/pdf');
        expect((await file.body()).subarray(0, 5).toString()).toBe('%PDF-');
    }
    expect((await page.request.get(url + '/' + internal.id + '/download')).status()).toBe(404);
});

test('employer can upload, rename, re-read and remove a private document with keyboard validation', async ({ page, browser, baseURL }) => {
    test.setTimeout(75_000);
    const job = await roleFixture(page);
    const url = '/api/v1/auth/recruitment-documents/job/' + job.id;
    const publicUrl = '/api/v1/public/jobs/' + job.id + '/documents';
    await signIn(page, 'employer', '/employer/jobs/' + job.id);
    const panel = page.locator(panelSelector);
    const toggle = panel.getByRole('button', { name: 'View documents' });
    await toggle.press('Enter');
    const add = panel.getByRole('button', { name: 'Add document' });
    await expect(add).toBeVisible();
    const initialPublic = await jsonFrom(await page.request.get(publicUrl));
    const bytes = Buffer.concat([pdfDocument(), Buffer.from('\n')]);

    await add.press('Enter');
    const dialog = page.getByRole('dialog', { name: 'Add document' });
    const name = dialog.getByRole('textbox', { name: 'Document name' });
    const save = dialog.getByRole('button', { name: 'Save changes' });
    const picker = dialog.locator('input[type="file"]');
    await expect(name).toBeFocused();
    await save.press('Enter');
    await expect(name).toHaveAttribute('aria-invalid', 'true');
    await name.fill('Screening exercise');
    await expect(name).not.toHaveAttribute('aria-invalid', 'true');
    await expect(dialog.getByLabel('Document type')).toHaveValue('screening_questions');
    await dialog.getByLabel('Document type').selectOption('job_description');
    await expect(dialog.getByText('Visitors can download this file when the job is published and active.')).toBeVisible();
    await dialog.getByLabel('Document type').selectOption('screening_questions');
    await expect(dialog.getByText('Only people with access to this record can download the file.')).toBeVisible();
    await picker.setInputFiles({ name: 'wrong.txt', mimeType: 'text/plain', buffer: Buffer.from('text') });
    await expect(dialog.locator('p').filter({ hasText: /wrong\.txt/ })).toBeVisible();
    await picker.setInputFiles({ name: 'brief.pdf', mimeType: 'application/pdf', buffer: bytes });
    await expect(dialog.getByText(/wrong\.txt/)).toHaveCount(0);
    expect(await horizontalOverflow(page)).toBe(0);
    const created = responseFor(page, 'POST', url);
    await save.press('Enter');
    const { data: item } = await jsonFrom(await created, 201);
    await expect(dialog).toHaveCount(0);
    await expect(panel.getByText('Document saved.')).toBeVisible();
    expect(item.purpose).toBe('screening_questions');
    const guest = await browser.newContext({ baseURL });
    try {
        expect((await guest.request.get(item.download_url, { headers: { Accept: 'application/json' } })).status()).toBe(401);
        expect((await guest.request.get(publicUrl + '/' + item.id + '/download')).status()).toBe(404);
        expect((await jsonFrom(await guest.request.get(publicUrl))).data).toEqual(initialPublic.data);
    } finally {
        await guest.close();
    }

    await panel.getByRole('button', { name: 'Rename document · Screening exercise' }).click();
    const rename = panel.locator('[data-document="' + item.id + '"]');
    await rename.getByRole('textbox', { name: 'Document name' }).fill('Revised exercise');
    const updated = responseFor(page, 'PATCH', url + '/' + item.id);
    await rename.getByRole('button', { name: 'Save changes' }).click();
    expect((await jsonFrom(await updated)).data.name).toBe('Revised exercise');
    await expect(rename.getByRole('textbox')).toHaveCount(0);
    await expect(rename.getByRole('button', { name: 'Rename document · Revised exercise' })).toBeVisible();
    await page.reload();
    await panel.getByRole('button', { name: 'View documents' }).click();
    const link = panel.getByRole('link', { name: 'Download · Revised exercise' });
    await expect(link).toHaveAttribute('href', item.download_url);
    const [download] = await Promise.all([page.waitForEvent('download'), link.click()]);
    expect(download.suggestedFilename()).toBe('Revised exercise.pdf');
    const remove = panel.getByRole('button', { name: 'Remove document · Revised exercise' });
    await remove.click();
    const confirm = page.getByRole('alertdialog', { name: 'Remove document' });
    await confirm.getByRole('button', { name: 'Cancel' }).click();
    await expect(remove).toBeFocused();
    await remove.press('Enter');
    const removed = responseFor(page, 'DELETE', url + '/' + item.id);
    await confirm.getByRole('button', { name: 'Remove document' }).press('Enter');
    expect((await removed).status()).toBe(204);
    await expect(panel.getByText('Document removed.')).toBeVisible();
    await expect(link).toHaveCount(0);
    expect((await audienceGet(page, item.download_url)).status()).toBe(404);
});

test('candidate controls an application attachment and withdrawal revokes an employer download', async ({ browser, baseURL, page, request }, testInfo) => {
    test.setTimeout(75_000);
    const vacancy = 'Recruitment documents E2E ' + testInfo.project.name;
    await signIn(page, 'employer', '/employer/jobs');
    const job = await publishFixtureVacancy(page, vacancy);
    const published = await anonymousJob(request, vacancy);
    const candidate = await browser.newContext({ baseURL, viewport: { width: 390, height: 844 } });
    try {
        const applicant = await candidate.newPage();
        await signIn(applicant, 'seeker', '/jobs/' + published.slug + '?action=apply');
        const dialog = applicant.getByRole('dialog', { name: 'Apply for this job' });
        await dialog.getByRole('checkbox', { name: 'I confirm that these details can be sent to this employer.' }).check();
        const submission = responseFor(applicant, 'POST', '/api/v1/candidate/jobs/' + job.id + '/apply');
        await dialog.getByRole('button', { name: 'Submit application' }).click();
        const { application } = await jsonFrom(await submission, 201);
        const card = applicant.getByTestId('candidate-application').filter({ hasText: vacancy });
        await applicant.goto('/candidate/applications');
        const documents = card.getByTestId('recruitment-documents');
        await documents.getByRole('button', { name: 'View documents' }).click();
        await documents.getByRole('button', { name: 'Add document' }).click();
        const form = applicant.getByRole('dialog', { name: 'Add document' });
        await form.getByLabel('Document name').fill('Covering letter');
        await expect(form.getByLabel('Document type')).toHaveValue('cover_letter');
        await form.locator('input[type="file"]').setInputFiles({ name: 'letter.pdf', mimeType: 'application/pdf', buffer: pdfDocument() });
        const upload = responseFor(applicant, 'POST', '/api/v1/auth/recruitment-documents/application/' + application.id);
        await form.getByRole('button', { name: 'Save changes' }).click();
        const { data: item } = await jsonFrom(await upload, 201);
        await expect(documents.getByText('Document saved.')).toBeVisible();

        await page.goto('/employer/applications/' + application.id);
        const employer = page.locator('[data-test="recruitment-documents"][data-subject="application"]');
        await employer.getByRole('button', { name: 'View documents' }).click();
        const download = employer.getByRole('link', { name: 'Download · Covering letter' });
        await expect(download).toBeVisible();
        const link = await download.getAttribute('href');
        expect((await audienceGet(page, link)).status()).toBe(200);
        await expect(employer.getByRole('button', { name: 'Add document' })).toHaveCount(0);
        await expect(employer.getByRole('button', { name: /Rename|Remove/ })).toHaveCount(0);

        await card.getByRole('button', { name: 'Withdraw application' }).click();
        const withdrawal = responseFor(applicant, 'PATCH', '/api/v1/candidate/applications/' + application.id + '/withdraw');
        await applicant.getByRole('alertdialog').getByRole('button', { name: 'Confirm withdrawal' }).click();
        expect((await withdrawal).ok()).toBe(true);
        await expect(card.getByRole('button', { name: 'Withdraw application' })).toHaveCount(0);
        expect((await audienceGet(page, link)).status()).toBe(404);
        expect((await audienceGet(applicant, item.download_url)).status()).toBe(200);
        await page.reload();
        await expect(page.getByRole('link', { name: 'Download · Covering letter' })).toHaveCount(0);
    } finally {
        await candidate.close();
    }
});

test('attachment controls stay labelled and fit the phone in every active language', { tag: '@public-locale-sweep' }, async ({ page }) => {
    test.setTimeout(75_000);
    const job = await roleFixture(page);
    await page.setViewportSize({ width: 320, height: 820 });
    await signIn(page, 'employer', '/employer/jobs/' + job.id);
    const trigger = page.getByTestId('interface-language');
    const panel = page.locator(panelSelector);
    const { data: languages } = await jsonFrom(await page.request.get('/api/v1/public/languages'));
    expect(languages.length).toBeGreaterThanOrEqual(12);
    try {
        for (const { code } of languages) {
            const copy = JSON.parse(readFileSync(new URL('../../resources/js/localization/locales/' + code + '.json', import.meta.url), 'utf8'));
            if (await page.locator('html').getAttribute('lang') !== code) await selectInterfaceLanguage(trigger, code);
            await expect(page.locator('html')).toHaveAttribute('lang', code);
            const toggle = panel.getByRole('button', { name: copy['media.documents.open'], exact: true });
            await toggle.press('Enter');
            const add = panel.getByRole('button', { name: copy['media.documents.add'], exact: true });
            await add.press('Enter');
            const dialog = page.getByRole('dialog', { name: copy['media.documents.add'], exact: true });
            for (const field of ['name', 'purpose', 'file']) {
                await expect(dialog.locator('[name="' + field + '"]')).toHaveAccessibleName(copy['media.documents.' + field]);
            }
            await expect(dialog).toContainText(copy['media.documents.private']);
            await expect(dialog).toContainText(copy['media.documents.help']);
            await expect(dialog).toContainText(copy['media.documents.screening_questions']);
            expect(await horizontalOverflow(page), code).toBe(0);
            await page.keyboard.press('Escape');
            await expect(add).toBeFocused();
            await panel.getByRole('button', { name: copy['media.documents.close'], exact: true }).press('Enter');
            expect(await horizontalOverflow(page), code).toBe(0);
        }
    } finally {
        if (await page.locator('html').getAttribute('lang') !== 'en') await selectInterfaceLanguage(trigger, 'en');
    }
});
