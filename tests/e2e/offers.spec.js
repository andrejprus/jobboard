import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { expectPageReadyForContrast, signIn } from './helpers';
import { anonymousJob, jsonFrom, publishFixtureVacancy, responseFor } from './employer-helpers';

test('company sends an approved offer and the applicant accepts it from the mobile dashboard', async ({ page, browser, request, baseURL }) => {
    const vacancy = 'Offer Workflow Browser Vacancy';
    const title = 'Platform Engineer Offer';
    const terms = 'Permanent role with a flexible schedule and an agreed start date.';
    await signIn(page, 'employer', '/employer/pipeline');
    const job = await publishFixtureVacancy(page, vacancy);
    const published = await anonymousJob(request, vacancy);

    const candidate = await browser.newContext({ baseURL, viewport: { width: 390, height: 844 } });
    try {
        const applicant = await candidate.newPage();
        await signIn(applicant, 'seeker', `/jobs/${published.slug}?action=apply`);
        const applied = responseFor(applicant, 'POST', `/api/v1/candidate/jobs/${job.id}/apply`);
        await applicant.getByRole('checkbox', { name: 'I confirm that these details can be sent to this employer.' }).check();
        await applicant.getByRole('button', { name: 'Submit application' }).click();
        const { application } = await jsonFrom(await applied, 201);
        await page.goto(`/employer/applications/${application.id}`);

        await page.getByRole('button', { name: 'Create offer' }).click();
        await page.getByLabel('Offer title').fill(title);
        const termsEditor = page.getByRole('textbox', { name: 'Employment terms' });
        await termsEditor.fill(terms);
        await termsEditor.press('ControlOrMeta+a');
        await page.locator('.form-field').filter({ has: termsEditor }).getByRole('button', { name: 'Bold', exact: true }).click();
        const deadline = new Date(Date.now() + 7 * 86400 * 1000).toISOString().slice(0, 10);
        await page.getByLabel('Response deadline').fill(deadline);
        const discard = page.getByRole('alertdialog', { name: 'Discard changes?' });
        await page.locator('#job-offers').getByRole('button', { name: 'Cancel' }).click();
        await expect(discard).toContainText(title);
        await page.keyboard.press('Escape');
        await page.getByLabel('New note').fill('Offer draft is still being prepared.');
        await page.getByRole('button', { name: 'Add note', exact: true }).click();
        await expect(page.getByText('Internal note added.', { exact: true })).toBeVisible();
        await page.getByRole('main').getByRole('link', { name: 'Interviews', exact: true }).click();
        await expect(discard.getByRole('button', { name: 'Cancel' })).toBeFocused();
        await page.keyboard.press('Escape');
        await expect(page.getByLabel('Offer title')).toHaveValue(title);
        await expect(termsEditor.locator('strong')).toHaveText(terms);
        await expect(page.getByLabel('Response deadline')).toHaveValue(deadline);
        await page.getByRole('button', { name: 'Save draft' }).click();

        await applicant.goto('/candidate/applications');
        const applicationCard = applicant.getByRole('listitem').filter({ has: applicant.getByRole('link', { name: vacancy, exact: true }) });
        await applicationCard.getByRole('button', { name: 'Job offers' }).click();
        await expect(applicationCard.getByText('No job offers yet')).toBeVisible();

        await page.getByRole('button', { name: 'Request approval' }).click();
        await page.getByRole('button', { name: 'Approve offer' }).click();
        await page.getByRole('button', { name: 'Send offer' }).click();
        await page.getByRole('alertdialog').getByRole('button', { name: 'Confirm' }).click();
        await expect(page.getByText('Awaiting response', { exact: true })).toBeVisible();
        await page.goto('/employer/offers');
        await page.getByRole('link', { name: title, exact: true }).click();
        await expect(page).toHaveURL(`/employer/applications/${application.id}/_/panel/offers`);
        await expect(page.locator('#job-offers')).toBeFocused();

        await applicant.goto('/candidate');
        const main = applicant.getByRole('main');
        const offer = main.getByRole('link', { name: title, exact: true });
        await expect(offer).toBeVisible();
        await expect(main.getByRole('link', { name: /offers awaiting response/i })).toBeVisible();
        await expect(main.getByRole('heading', { name: 'Notifications' })).toBeVisible();
        await expect(main.getByText('New job offer', { exact: true })).toBeVisible();
        for (const stage of ['dashboard', 'offer']) {
            if (stage === 'offer') {
                await offer.click();
                await expect(applicant).toHaveURL(/\/candidate\/offers\/_\/offer_id\/\d+$/);
                await expect(main.locator('.rich-text strong')).toHaveText(terms);
            }
            await expectPageReadyForContrast(applicant);
            const axe = await new AxeBuilder({ page: applicant }).include('main')
                .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
            expect(axe.violations.map(({ id, nodes }) => ({ id, targets: nodes.map(({ target }) => target) }))).toEqual([]);
        }
        const offerUrl = applicant.url();
        await applicant.goto('/candidate/applications');
        await applicationCard.getByRole('button', { name: 'Job offers' }).click();
        await applicationCard.getByRole('button', { name: 'Accept offer' }).focus();
        await applicant.keyboard.press('Enter');
        await applicant.getByRole('alertdialog').getByRole('button', { name: 'Accept offer' }).click();
        await expect(main.getByText('Response saved.')).toBeVisible();
        await expect(main.getByRole('button', { name: 'Accept offer' })).toHaveCount(0);
        await expect(applicationCard.getByTestId('status-badge').filter({ hasText: /^Offer accepted$/ })).toBeVisible();
        await expect(applicationCard.getByRole('button', { name: 'Withdraw application' })).toHaveCount(0);
        await applicant.goto(offerUrl);
        await main.getByRole('link', { name: 'All job offers', exact: true }).click();
        await expect(main.getByRole('link', { name: title, exact: true })).toBeVisible();
        await expect(main.getByText('Accepted', { exact: true }).first()).toBeVisible();
        await applicant.getByRole('button', { name: 'More', exact: true }).click();
        await applicant.getByRole('link', { name: 'Statistics', exact: true }).click();
        await expect(applicant).toHaveURL('/candidate/statistics');
        await expect(main.getByText('Resume previews', { exact: true })).toBeVisible();
        const layout = await applicant.locator('body').evaluate((body) => ({
            width: document.documentElement.scrollWidth,
            availableWidth: document.documentElement.clientWidth,
            overflowing: [...body.querySelectorAll('*')]
                .filter((element) => element.getBoundingClientRect().right > document.documentElement.clientWidth)
                .slice(0, 10).map((element) => element.outerHTML.slice(0, 160)),
        }));
        expect(layout.width, JSON.stringify(layout.overflowing)).toBeLessThanOrEqual(layout.availableWidth);

        await page.reload();
        await expect(page.getByText('Accepted', { exact: true })).toBeVisible();
    } finally {
        await candidate.close();
    }
});
