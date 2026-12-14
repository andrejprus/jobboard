import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { currentAccount, signIn, horizontalOverflow, selectInterfaceLanguage, waitForContentArrival } from './helpers';
import { anonymousJob, jsonFrom, publishFixtureVacancy, responseFor } from './employer-helpers';

test('hiring views preserve the vacancy and apply the same allowed moves', async ({ page, browser, request, baseURL }, testInfo) => {
    const title = 'Pipeline Views Browser Vacancy';
    await signIn(page, 'employer', '/employer/pipeline');
    const job = await publishFixtureVacancy(page, title);
    const listing = await anonymousJob(request, title);
    const candidate = await browser.newContext({ baseURL });
    let application;
    let candidateName;
    try {
        const applicant = await candidate.newPage();
        await signIn(applicant, 'seeker', `/jobs/${listing.slug}?action=apply`);
        candidateName = (await currentAccount(applicant)).name;
        const send = responseFor(applicant, 'POST', `/api/v1/candidate/jobs/${job.id}/apply`);
        await applicant.getByRole('checkbox', { name: 'I confirm that these details can be sent to this employer.' }).check();
        await applicant.getByRole('button', { name: 'Submit application' }).click();
        ({ application } = await jsonFrom(await send, 201));
    } finally {
        await candidate.close();
    }

    await page.reload();
    const vacancy = page.getByRole('combobox', { name: 'Vacancy', exact: true });
    await vacancy.selectOption({ label: title });
    const main = page.getByRole('main');
    await expect(main.getByRole('button', { name: candidateName, exact: true })).toBeVisible();
    await page.screenshot({ path: testInfo.outputPath('pipeline-board.png') });
    const board = main.getByRole('tab', { name: 'Board' });
    await board.focus();
    await page.keyboard.press('ArrowRight');
    await expect(main.getByRole('tab', { name: 'Table' })).toHaveAttribute('aria-selected', 'true');
    await expect(page).toHaveURL(/\/view\/table(?:\/|$)/);
    await page.reload();
    await expect(vacancy).toHaveValue(String(job.id));
    const table = main.getByRole('table', { name: 'Recruitment pipeline' });
    const row = table.getByRole('row').filter({ hasText: candidateName });
    await expect(row).toContainText('New');
    await expect(row).toContainText(title);
    await page.screenshot({ path: testInfo.outputPath('pipeline-table.png') });
    const endpoint = `**/api/v1/employer/applications/${application.id}/stage*`;
    await page.route(endpoint, (route) => route.fulfill({ status: 409, json: { message: 'A new offer changed the allowed stages.' } }));
    await row.getByRole('combobox', { name: /Update stage/ }).selectOption('review');
    await expect(main.getByRole('alert')).toContainText('A new offer changed the allowed stages.');
    await expect(row.getByRole('cell', { name: 'New', exact: true })).toBeVisible();
    await page.unroute(endpoint);
    await row.getByRole('combobox', { name: /Update stage/ }).selectOption('review');
    await expect(row.getByRole('cell', { name: 'Review', exact: true })).toBeVisible();

    await page.setViewportSize({ width: 320, height: 900 });
    await main.getByRole('tab', { name: 'List' }).click();
    const list = main.getByRole('tabpanel', { name: 'List' });
    const card = list.getByRole('button', { name: candidateName, exact: true });
    await expect(card).toBeVisible();
    await card.click();
    const dialog = page.getByRole('dialog', { name: candidateName, exact: true });
    await expect(dialog).toHaveAttribute('data-placement', 'center');
    await expect(dialog.getByRole('link', { name: /Application details/ })).toHaveAttribute('href', new RegExp(`/employer/applications/${application.id}`));
    await page.keyboard.press('Escape');
    await expect(card).toBeFocused();
    expect(await horizontalOverflow(page)).toBe(0);
    await waitForContentArrival(page);
    expect((await new AxeBuilder({ page }).include('main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
    await page.screenshot({ path: testInfo.outputPath('pipeline-list-320.png'), fullPage: true });

    for (const width of [320, 360, 375, 390, 414, 480, 640, 768, 1024, 1280, 1440, 1920, 2560]) {
        await page.setViewportSize({ width, height: 900 });
        await expect.poll(() => horizontalOverflow(page)).toBe(0);
    }

    await board.click();
    const region = main.getByRole('region', { name: 'Recruitment pipeline' });
    const interview = region.locator('section').filter({ has: page.getByRole('heading', { name: 'Interview', exact: true }) });
    await region.getByRole('listitem').filter({ hasText: candidateName }).dragTo(interview.getByRole('heading', { name: 'Interview', exact: true }));
    await expect(interview.getByRole('button', { name: candidateName, exact: true })).toBeVisible();
    await main.getByRole('tab', { name: 'List' }).click();
    await selectInterfaceLanguage(page.getByTestId('interface-language'), 'lt');
    await expect(main.getByRole('tab', { name: 'Sąrašas' })).toHaveAttribute('aria-selected', 'true');
    await expect(main.getByRole('tabpanel', { name: 'Sąrašas' }).getByText('Pokalbis', { exact: true })).toBeVisible();
    await expect(page.getByRole('combobox', { name: 'Darbo skelbimas', exact: true })).toHaveValue(String(job.id));
});
