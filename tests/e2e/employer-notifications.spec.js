import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { currentAccount, signIn, horizontalOverflow, selectInterfaceLanguage } from './helpers';
import { anonymousJob, publishFixtureVacancy, responseFor } from './employer-helpers';
import { matchesPage, pageAddress } from './page-address';

// A service worker can forward PATCH directly past Playwright's intentional 503 response.
test.use({ serviceWorkers: 'block' });

const viewports = [
    [320, 568], [360, 800], [375, 812], [390, 844], [414, 896], [430, 932], [480, 800], [640, 900],
    [768, 1024], [1024, 768], [1280, 800], [1440, 900], [1920, 1080], [2560, 1440],
];

test('employer filters and marks hiring updates read without losing company context', async ({ page, browser, request, baseURL }, testInfo) => {
    const endpoint = (url) => url.pathname === '/api/v1/employer/notifications/read-all';
    const intercept = (route) => route.request().method() === 'PATCH'
        ? route.fulfill({ status: 503, json: {} }) : route.fallback();
    await page.context().route(endpoint, intercept);
    await signIn(page, 'employer', '/employer/notifications');
    const account = await currentAccount(page);
    const company = String(account.company.id);
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    const title = 'Hiring Notification Browser Vacancy';
    const job = await publishFixtureVacancy(page, title);
    const published = await anonymousJob(request, title);
    const candidate = await browser.newContext({ baseURL });
    try {
        const applicant = await candidate.newPage();
        await signIn(applicant, 'seeker', `/jobs/${published.slug}?action=apply`);
        const sent = responseFor(applicant, 'POST', `/api/v1/candidate/jobs/${job.id}/apply`);
        await applicant.getByRole('checkbox', { name: 'I confirm that these details can be sent to this employer.' }).check();
        await applicant.getByRole('button', { name: 'Submit application', exact: true }).click();
        expect((await sent).status()).toBe(201);
    } finally {
        await candidate.close();
    }
    await page.setViewportSize({ width: 320, height: 568 });
    await page.goto(`/employer/notifications?company_id=${company}`);
    const main = page.getByRole('main');
    const filter = main.getByRole('navigation', { name: 'Notifications', exact: true });
    const unread = filter.getByRole('link', { name: 'Unread notifications', exact: true });
    await unread.click();
    await expect(unread).toHaveAttribute('aria-current', 'page');
    expect(pageAddress(page.url()).searchParams.get('company_id')).toBe(company);
    expect(pageAddress(page.url()).searchParams.get('unread')).toBe('1');
    await page.reload();
    await expect(unread).toHaveAttribute('aria-current', 'page');
    const entry = main.getByRole('link', { name: 'New application received', exact: true }).first();
    await expect(entry).toBeVisible();
    await expect(entry).toHaveAttribute('href', new RegExp(`/employer/applications/[0-9]+/_/company_id/${company}$`));

    const language = page.getByTestId('interface-language');
    await selectInterfaceLanguage(language, 'lt');
    await expect(main.getByRole('link', { name: 'Neperskaityti pranešimai', exact: true })).toHaveAttribute('aria-current', 'page');
    await expect(main.getByRole('button', { name: 'Pažymėti visus kaip perskaitytus', exact: true })).toBeVisible();
    expect(pageAddress(page.url()).searchParams.get('company_id')).toBe(company);
    await selectInterfaceLanguage(language, 'en');
    await expect(entry).toBeVisible();
    await expect(main.getByRole('heading', { name: 'Vacancy published', exact: true })).toBeVisible();
    await expect(main.getByText('job.publish', { exact: true })).toHaveCount(0);
    const category = main.getByRole('combobox', { name: 'Category', exact: true });
    await category.selectOption('applications');
    await expect(main.getByRole('heading', { name: 'Vacancy published', exact: true })).toHaveCount(0);
    await expect(entry).toBeVisible();
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('category') === 'applications'));
    await category.selectOption('');
    await expect(main.getByRole('heading', { name: 'Vacancy published', exact: true })).toBeVisible();
    const applicantUpdate = main.getByRole('listitem').filter({ has: page.getByRole('heading', { name: 'New application received', exact: true }) });
    await expect(applicantUpdate.getByText('Test Seeker', { exact: true })).toBeVisible();
    expect(await applicantUpdate.getByText('Test Seeker', { exact: true }).evaluate(item => item.getBoundingClientRect().width)).toBeGreaterThan(70);
    for (const [width, height] of viewports) {
        await page.setViewportSize({ width, height });
        await expect(unread).toBeVisible();
        expect(await horizontalOverflow(page)).toBe(0);
        if ([320, 768, 1440].includes(width)) {
            await page.screenshot({ path: testInfo.outputPath(`hiring-updates-${width}.png`), fullPage: true });
        }
        if ([320, 1440].includes(width)) {
            const ax = await new AxeBuilder({ page }).include('main')
                .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
            expect(ax.violations).toEqual([]);
        }
    }

    await page.setViewportSize({ width: 320, height: 568 });
    const publication = main.getByRole('listitem').filter({ has: page.getByRole('heading', { name: 'Vacancy published', exact: true }) });
    await publication.getByRole('button', { name: 'Mark as read', exact: true }).click();
    await expect(publication).toHaveCount(0);
    await expect(entry).toBeVisible();
    const markAll = main.getByRole('button', { name: 'Mark all as read', exact: true });
    const rejected = responseFor(page, 'PATCH', '/api/v1/employer/notifications/read-all');
    await markAll.click();
    expect((await rejected).status()).toBe(503);
    await expect(main.getByRole('alert')).toBeVisible();
    await expect(entry).toBeVisible();
    await page.context().unroute(endpoint, intercept);

    const saved = page.waitForResponse(response => response.request().method() === 'PATCH'
        && new URL(response.url()).pathname === '/api/v1/employer/notifications/read-all');
    await markAll.focus();
    await page.keyboard.press('Enter');
    const response = await saved;
    expect(new URL(response.url()).searchParams.get('company_id')).toBe(company);
    expect(await response.json()).toEqual({ data: { read: true } });
    await expect(main.getByText('All notifications marked as read.', { exact: true })).toBeVisible();
    await expect(main.getByText('No unread notifications', { exact: true })).toBeVisible();
    await expect(filter).toBeFocused();
    const bell = page.getByRole('button', { name: 'Unread notifications: 0', exact: true });
    await bell.press('Enter');
    const dropdown = page.getByTestId('notification-dropdown');
    await expect(dropdown.getByRole('heading', { name: 'Notifications', exact: true })).toBeVisible();
    await expect(dropdown.getByRole('link', { name: 'All notifications', exact: true })).toHaveAttribute('href', `/employer/notifications/_/company_id/${company}`);
    await page.keyboard.press('Escape');
    await expect(dropdown).toHaveCount(0);
    await expect(bell).toBeFocused();

    await filter.getByRole('link', { name: 'All notifications', exact: true }).click();
    await expect(entry).toBeVisible();
    await expect(main.getByRole('button', { name: 'Mark as read', exact: true })).toHaveCount(0);
    expect(pageAddress(page.url()).searchParams.get('company_id')).toBe(company);
    expect(pageAddress(page.url()).searchParams.has('unread')).toBe(false);
    await entry.click();
    await expect(page).toHaveURL(/\/employer\/applications\/\d+\/_\/company_id\/\d+/);

    await page.goto(`/employer/notifications?company_id=${company}`);
    await main.getByRole('link', { name: 'Notification settings', exact: true }).click();
    await expect(page).toHaveURL(`/employer/settings/_/company_id/${company}`);
    const inApp = main.getByRole('group', { name: 'In-app notifications', exact: true });
    const jobNotices = inApp.getByRole('checkbox', { name: 'Jobs', exact: true });
    const applicationEmails = main.getByRole('checkbox', { name: 'Email me about new applications', exact: true });
    const digest = main.getByRole('combobox', { name: 'Saved search emails', exact: true });
    await expect(digest).toHaveValue('off');
    await digest.selectOption('weekly');
    await jobNotices.uncheck();
    await applicationEmails.uncheck();
    await main.getByRole('button', { name: 'Save notifications', exact: true }).click();
    await expect(main.getByText('Notification settings saved.', { exact: true })).toBeVisible();
    await page.reload();
    await expect(digest).toHaveValue('weekly');
    await expect(jobNotices).not.toBeChecked();
    await expect(applicationEmails).not.toBeChecked();
    await page.goto(`/employer/notifications?company_id=${company}`);
    await expect(entry).toBeVisible();
    await expect(publication).toHaveCount(0);
    expect(errors).toEqual([]);
});
