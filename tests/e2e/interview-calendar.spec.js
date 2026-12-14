import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { signIn, horizontalOverflow, selectInterfaceLanguage } from './helpers';
import { anonymousJob, jsonFrom, publishFixtureVacancy, responseFor } from './employer-helpers';

function dayAfter(days) {
    return new Date(Date.now() + days * 86400000).toISOString().slice(0, 10);
}

const calendarViewports = [
    [320, 568], [360, 800], [390, 844], [430, 932], [768, 1024], [1024, 768],
    [1280, 800], [1440, 900], [1920, 1080], [2560, 1440],
];

test('recruiter schedules, confirms, reschedules and cancels an interview across time zones', async ({ page, browser, request, baseURL }, testInfo) => {
    test.setTimeout(75_000);
    const jobTitle = 'Calendar Browser Vacancy';
    const interviewTitle = 'Platform walkthrough';
    const message = 'Bring a short example from your recent work.';
    const errors = [];
    page.on('pageerror', (error) => errors.push(error.message));
    await signIn(page, 'employer', '/employer/calendar');
    const job = await publishFixtureVacancy(page, jobTitle);
    const listing = await anonymousJob(request, jobTitle);
    const context = await browser.newContext({ baseURL, timezoneId: 'America/New_York' });
    try {
        const candidate = await context.newPage();
        candidate.on('pageerror', (error) => errors.push(error.message));
        await signIn(candidate, 'seeker', `/jobs/${listing.slug}?action=apply`);
        const submitted = responseFor(candidate, 'POST', `/api/v1/candidate/jobs/${job.id}/apply`);
        await candidate.getByRole('checkbox', { name: /confirm that these details/i }).check();
        await candidate.getByRole('button', { name: 'Submit application' }).click();
        const { application } = await jsonFrom(await submitted, 201);

        await page.goto(`/employer/calendar?application_id=${application.id}`);
        const main = page.getByRole('main');
        await expect(main.locator('#interview-zone')).toHaveCount(0);
        await main.getByLabel(/Interview title/).fill(interviewTitle);
        const language = page.getByTestId('interface-language');
        await selectInterfaceLanguage(language, 'lt');
        await expect(page.locator('html')).toHaveAttribute('lang', 'lt');
        await expect(main.locator('#interview-type option[value="onsite"]')).toHaveText('Gyvai');
        await expect(main.locator('#interview-type')).toHaveValue('online');
        await expect(main.locator('#interview-title')).toHaveValue(interviewTitle);
        await selectInterfaceLanguage(language, 'en');
        await expect(page.locator('html')).toHaveAttribute('lang', 'en');
        const start = main.getByLabel(/Start/);
        const before = dayAfter(4).endsWith('-01') ? dayAfter(5) : dayAfter(3);
        await start.fill(before + 'T09:30');
        await start.locator('..').locator('[data-input-action="select_date"]').click();
        const picker = page.getByRole('dialog').filter({ has: page.locator('.form-calendar') });
        await picker.locator('[data-date="' + dayAfter(4) + '"]').click();
        await expect(picker.locator('input[type=time]')).toHaveValue('09:30');
        await picker.locator('[data-calendar-apply]').click();
        await expect(start).toHaveValue(dayAfter(4) + 'T09:30');
        await main.getByLabel(/End/).fill(dayAfter(4) + 'T10:30');
        await main.getByLabel(/Meeting link/).fill('https://meet.example/calendar');
        await main.getByLabel('Message for the candidate').fill(message);
        const scheduled = responseFor(page, 'POST', '/api/v1/employer/interviews');
        await main.getByRole('button', { name: 'Send invitation' }).click();
        const { data: interview } = await jsonFrom(await scheduled, 201);
        const expectedSchedule = await page.evaluate((date) => ({
            timezone: Intl.DateTimeFormat().resolvedOptions().timeZone,
            start: new Date(date).toISOString(),
        }), dayAfter(4) + 'T09:30');
        expect(interview.timezone).toBe(expectedSchedule.timezone);
        expect(Date.parse(interview.starts_at)).toBe(Date.parse(expectedSchedule.start));

        const card = main.getByTestId('interview').filter({ hasText: interviewTitle });
        await expect(card.getByText(/^Online/)).toBeVisible();
        const view = main.getByLabel('Calendar view');
        await view.selectOption('month');
        const interviewDay = dayAfter(4);
        const interviewDate = main.locator(`[data-date="${interviewDay}"]`);
        if (!await interviewDate.count()) await main.getByRole('button', { name: 'Next month' }).click();
        await interviewDate.click();
        await expect(card).toBeVisible();
        await expect(main.locator('.ui-calendar-events').getByText('Interviews: 1', { exact: true })).toBeVisible();
        await expect(main.getByRole('button', { name: 'Interviews: 1', exact: true })).toHaveCount(0);
        await view.selectOption('week');
        await expect(card).toBeVisible();
        await expect(main.getByRole('button', { name: 'Next period' })).toBeVisible();
        await view.selectOption('day');
        await expect(card).toBeVisible();
        await main.getByRole('button', { name: 'Next period' }).click();
        await expect(card).toHaveCount(0);
        await main.getByRole('button', { name: 'Previous period' }).click();
        await expect(card).toBeVisible();
        await page.setViewportSize({ width: 390, height: 844 });
        await page.reload();
        await expect(view).toHaveValue('agenda');
        await expect(card).toBeVisible();
        await expect(main.getByRole('button', { name: 'Apply dates' })).toBeHidden();
        await page.screenshot({ path: testInfo.outputPath('calendar-agenda-390.png'), animations: 'disabled' });
        await main.locator('summary').filter({ hasText: 'Search filters' }).press('Enter');
        await expect(main.getByRole('button', { name: 'Apply dates' })).toBeVisible();
        await candidate.goto(`/candidate/interviews?interview_id=${interview.id}`);
        await expect(candidate.getByRole('heading', { name: interviewTitle })).toBeVisible();
        await expect(candidate.getByText(message, { exact: true })).toBeVisible();
        // The date follows the platform's numeric format for the interface language, the time the candidate's zone.
        const { data: settings } = await jsonFrom(await candidate.request.get('/api/v1/public/settings'));
        const pattern = {
            year_month_day_dash: 'yyyy-MM-dd', day_month_year_dot: 'dd.MM.yyyy', day_month_year_slash: 'dd/MM/yyyy',
            month_day_year_slash: 'MM/dd/yyyy', year_month_day_slash: 'yyyy/MM/dd',
        }[settings.date_formats.en];
        const parts = Object.fromEntries(new Intl.DateTimeFormat('en-US', {
            timeZone: 'America/New_York', year: 'numeric', month: '2-digit', day: '2-digit', hour: 'numeric', minute: '2-digit',
        }).formatToParts(new Date(interview.starts_at)).map(({ type, value }) => [type, value]));
        const expectedDay = pattern.replace(/yyyy|MM|dd/g, (token) => ({ yyyy: parts.year, MM: parts.month, dd: parts.day })[token]);
        // WebKit can use “at” where Chromium uses a comma. Keep the date, time and zone checks independent.
        const separator = await candidate.evaluate(value => {
            const tokens = new Intl.DateTimeFormat('en', { dateStyle: 'medium', timeStyle: 'short' }).formatToParts(new Date(value));
            return tokens[tokens.findIndex(part => part.type === 'hour') - 1].value;
        }, interview.starts_at);
        await expect(candidate.locator('time[datetime="' + interview.starts_at + '"]'))
            .toHaveText(`${expectedDay}${separator}${parts.hour}:${parts.minute} ${parts.dayPeriod}`);
        await expect(candidate.getByText('Online', { exact: true })).toBeVisible();

        for (const [view, name] of [[page, 'employer'], [candidate, 'candidate']]) {
            for (const [width, height] of calendarViewports) {
                await view.setViewportSize({ width, height });
                await expect.poll(() => horizontalOverflow(view)).toBe(0);
                if ([390, 768, 1440].includes(width)) {
                    const filename = `${name}-${width}x${height}.png`;
                    const path = testInfo.outputPath(filename);
                    await view.evaluate(() => window.scrollTo(0, 0));
                    await view.screenshot({ path, animations: 'disabled' });
                    await testInfo.attach(filename, { path, contentType: 'image/png' });
                }
                if ([320, 1440].includes(width)) {
                    const audit = await new AxeBuilder({ page: view }).include('main')
                        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
                    expect(audit.violations, `${name} at ${width}px`).toEqual([]);
                }
            }
            await view.setViewportSize({ width: 1440, height: 900 });
        }
        await candidate.getByRole('button', { name: 'Confirm', exact: true }).click();
        await expect(candidate.getByText('Confirmed', { exact: true })).toBeVisible();

        await page.reload();
        await expect(card).toContainText('Confirmed');
        await card.getByRole('button', { name: 'Reschedule', exact: true }).click();
        await main.getByLabel(/Start/).fill(dayAfter(5) + 'T11:00');
        await main.getByLabel(/End/).fill(dayAfter(5) + 'T12:00');
        const rescheduled = responseFor(page, 'PATCH', `/api/v1/employer/interviews/${interview.id}`);
        await main.getByRole('button', { name: 'Send new time' }).click();
        expect((await jsonFrom(await rescheduled)).data.status).toBe('invited');

        await card.getByRole('button', { name: 'Cancel interview' }).click();
        const cancel = page.getByRole('alertdialog', { name: 'Cancel interview' });
        await cancel.getByRole('button', { name: 'Cancel interview' }).click();
        await expect(card.getByText('Cancelled', { exact: true })).toBeVisible();

        await page.setViewportSize({ width: 390, height: 844 });
        await card.getByRole('button', { name: 'Interview history' }).click();
        const history = page.getByRole('dialog', { name: 'Interview history' });
        await expect(history).toHaveAttribute('data-placement', 'center');
        await expect(history.getByText('Candidate responded', { exact: true })).toBeVisible();
        await expect(history.getByText('Interview updated', { exact: true })).toBeVisible();
        await expect(history.getByText('Interview scheduled', { exact: true }).first()).toBeVisible();
        expect(await horizontalOverflow(page)).toBe(0);
        expect((await new AxeBuilder({ page }).include('dialog')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze()).violations).toEqual([]);
        expect(errors).toEqual([]);
    } finally {
        await context.close();
    }
});
