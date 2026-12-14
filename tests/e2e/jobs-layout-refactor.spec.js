import { expect, test } from '@playwright/test';
import { horizontalOverflow } from './helpers';

const vacancy = 'Platform Engineer E2E';
const search = 'q=Platform+Engineer+E2E&work_mode=hybrid&lang=en';
const groupNames = ['Vacancy details', 'More occupations and categories', 'Location', 'Salary', 'Skills and qualifications', 'Publication and other filters'];

const parameters = (page) => Object.fromEntries(new URL(page.url()).searchParams);
const filterParameters = (page) => Object.keys(parameters(page)).filter((key) => key !== 'lang');
const group = (scope, name) => scope.getByRole('button', { name, exact: true });
const jobCard = (page) => page.getByTestId('job-card').filter({ has: page.getByRole('heading', { name: vacancy, exact: true }) });

async function expectVacancy(page) {
    const card = jobCard(page);
    await expect(card.getByRole('link', { name: vacancy, exact: true })).toBeVisible();
    await expect(card.getByText('Tech Corp', { exact: true })).toBeVisible();
    await expect(card.getByText(/Vilnius/u)).toBeVisible();
    await expect(card.getByTestId('job-salary')).toContainText(/2,500\.01\D+3,200(?:\.00)?/u);
    await expect(card.getByTestId('job-salary')).toContainText(/Monthly · Gross/u);
}

async function expectSearchLayout(page) {
    const searchForm = page.locator('#main').getByRole('search');
    const input = searchForm.getByRole('searchbox', { name: 'Profession or skill' });
    const submit = searchForm.getByRole('button', { name: 'Search', exact: true });
    await expect(input).toBeVisible();
    await expect(submit).toBeVisible();
    const [field, button] = await Promise.all([input.boundingBox(), submit.boundingBox()]);
    if (page.viewportSize().width < 512) {
        expect(button.y).toBeGreaterThanOrEqual(field.y + field.height);
        expect(button.width).toBeGreaterThanOrEqual(field.width);
        return;
    }
    expect(button.x).toBeGreaterThanOrEqual(field.x + field.width - 1);
    const overlap = Math.min(button.y + button.height, field.y + field.height) - Math.max(button.y, field.y);
    expect(overlap).toBeGreaterThanOrEqual(Math.min(button.height, field.height) * 0.75);
}

async function expectGroupedFilters(scope) {
    const accordion = scope.locator('.job-filter-accordion');
    const toggles = accordion.locator('.ui-accordion-trigger[aria-expanded][aria-controls]');
    await expect(toggles).toHaveCount(groupNames.length);
    for (const name of groupNames) await expect(group(accordion, name)).toBeVisible();

    const leftEdges = await toggles.evaluateAll((buttons, labels) => buttons.map((button) => {
        const nodes = document.createTreeWalker(button, NodeFilter.SHOW_TEXT);
        for (let node = nodes.nextNode(); node; node = nodes.nextNode()) {
            if (!labels.includes(node.textContent.trim())) continue;
            const range = document.createRange();
            range.selectNodeContents(node);
            return range.getBoundingClientRect().left;
        }
        return null;
    }), groupNames);
    expect(leftEdges).toEqual(groupNames.map(() => expect.any(Number)));
    expect(Math.max(...leftEdges) - Math.min(...leftEdges)).toBeLessThanOrEqual(1);
    return accordion;
}

async function expectVisibleCollapsedGroups(scope) {
    const accordion = await expectGroupedFilters(scope);
    for (const name of groupNames) {
        const toggle = group(accordion, name);
        await expect(toggle).toHaveAttribute('aria-expanded', 'false');
        await expect(toggle).toBeInViewport();
    }
}

test('desktop groups restore URL filters and keep a collapsed draft until apply', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    const rail = page.getByRole('complementary', { name: 'Search filters', exact: true });
    await page.goto('/jobs?lang=en');
    await expectVisibleCollapsedGroups(rail);
    await page.screenshot({ path: testInfo.outputPath('jobs-filter-groups-desktop.png'), animations: 'disabled' });

    await page.goto(`/jobs?${search}&salary_currency=EUR&salary_period=monthly`);
    await expectVacancy(page);
    await expectSearchLayout(page);
    const accordion = await expectGroupedFilters(rail);
    const [railBox, cardBox] = await Promise.all([rail.boundingBox(), jobCard(page).boundingBox()]);
    expect(railBox.x + railBox.width).toBeLessThan(cardBox.x);
    const vacancyGroup = group(accordion, 'Vacancy details');
    const locationGroup = group(accordion, 'Location');
    const salaryGroup = group(accordion, 'Salary');
    const publicationGroup = group(accordion, 'Publication and other filters');
    await expect(vacancyGroup).toHaveAttribute('aria-expanded', 'true');
    await expect(accordion.locator('[data-form-field="min_openings"] svg.lucide-users-round')).toBeVisible();
    await expect(accordion.locator('[data-form-field="max_weekly_hours"] svg.lucide-clock')).toBeVisible();
    await expect(locationGroup).toHaveAttribute('aria-expanded', 'false');
    await expect(salaryGroup).toHaveAttribute('aria-expanded', 'true');
    await expect(accordion.getByRole('region', { name: 'Salary', exact: true }).getByLabel('Pay period', { exact: true })).toHaveValue('monthly');
    await page.screenshot({ path: testInfo.outputPath('jobs-filter-rail-desktop.png'), animations: 'disabled' });

    await vacancyGroup.press('ArrowDown');
    const occupations = group(accordion, 'More occupations and categories');
    await expect(occupations).toBeFocused();
    await occupations.press('ArrowDown');
    await expect(locationGroup).toBeFocused();
    await locationGroup.press('End');
    await expect(publicationGroup).toBeFocused();
    await publicationGroup.press('Home');
    await expect(vacancyGroup).toBeFocused();
    await salaryGroup.press('Enter');
    await expect(salaryGroup).toHaveAttribute('aria-expanded', 'false');
    await expect(salaryGroup).toBeFocused();
    await expect(accordion.getByRole('region', { name: 'Salary', exact: true })).toBeHidden();
    expect(parameters(page)).toMatchObject({ salary_currency: 'EUR', salary_period: 'monthly', work_mode: 'hybrid' });

    await salaryGroup.press('Space');
    const salaryRegion = accordion.getByRole('region', { name: 'Salary', exact: true });
    const paidOnly = salaryRegion.getByRole('checkbox', { name: 'With salary', exact: true });
    await paidOnly.check();
    await salaryGroup.press('Enter');
    await expect(salaryGroup).toHaveAttribute('aria-expanded', 'false');
    expect(parameters(page)).not.toHaveProperty('has_salary');
    await salaryGroup.press('Enter');
    await expect(paidOnly).toBeChecked();
    await salaryGroup.press('Enter');
    await rail.getByRole('button', { name: 'Apply filters', exact: true }).click();
    await expect.poll(() => parameters(page)).toMatchObject({
        q: vacancy, work_mode: 'hybrid', salary_currency: 'EUR', salary_period: 'monthly', has_salary: '1',
    });
    await expectVacancy(page);
    await page.reload();
    await expect(salaryGroup).toHaveAttribute('aria-expanded', 'true');
    await expect(paidOnly).toBeChecked();
    await page.getByRole('button', { name: 'Clear all', exact: true }).click();
    await expect.poll(() => filterParameters(page)).toEqual([]);
    await expect(page.getByTestId('job-card').first()).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);
});

test('at 320 pixels the same filters fit in the keyboard-operated drawer', async ({ page }, testInfo) => {
    await page.setViewportSize({ width: 320, height: 850 });
    const trigger = page.getByRole('button', { name: 'Search filters', exact: true });
    const drawer = page.getByRole('dialog', { name: 'Search filters', exact: true });
    await page.goto('/jobs?lang=en');
    await trigger.press('Enter');
    await expectVisibleCollapsedGroups(drawer);
    await page.screenshot({ path: testInfo.outputPath('jobs-filter-groups-mobile.png'), animations: 'disabled' });

    await page.goto(`/jobs?${search}&country_code=LT`);
    await expectVacancy(page);
    await expectSearchLayout(page);
    await expect(page.getByRole('complementary', { name: 'Search filters', exact: true })).toBeHidden();
    await page.screenshot({ path: testInfo.outputPath('jobs-results-mobile.png'), animations: 'disabled' });
    await trigger.press('Enter');

    await expect(drawer).toBeVisible();
    const accordion = await expectGroupedFilters(drawer);
    const bounds = await drawer.boundingBox();
    expect(bounds.x).toBeGreaterThanOrEqual(0);
    expect(bounds.x + bounds.width).toBeLessThanOrEqual(321);
    expect(bounds.y + bounds.height).toBeLessThanOrEqual(851);
    expect(await horizontalOverflow(page)).toBe(0);
    const apply = drawer.getByRole('button', { name: 'Apply filters', exact: true });
    await expect(apply).toBeInViewport();
    const workMode = accordion.getByLabel('Work format', { exact: true });
    await expect(workMode).toHaveValue('hybrid');
    const locationGroup = group(accordion, 'Location');
    await expect(locationGroup).toHaveAttribute('aria-expanded', 'true');
    await page.screenshot({ path: testInfo.outputPath('jobs-filter-drawer-mobile.png'), animations: 'disabled' });

    await locationGroup.press('Enter');
    await expect(locationGroup).toHaveAttribute('aria-expanded', 'false');
    expect(parameters(page)).toMatchObject({ work_mode: 'hybrid', country_code: 'LT' });
    await page.keyboard.press('Escape');
    await expect(drawer).toBeHidden();
    await expect(trigger).toBeFocused();

    await trigger.press('Enter');
    await workMode.selectOption('office');
    await apply.click();
    await expect(drawer).toBeHidden();
    await expect(trigger).toBeFocused();
    await expect.poll(() => parameters(page)).toMatchObject({ q: vacancy, work_mode: 'office', country_code: 'LT' });
    await expect(jobCard(page)).toHaveCount(0);

    await trigger.press('Enter');
    await drawer.getByRole('button', { name: 'Clear all', exact: true }).click();
    await expect(drawer).toBeHidden();
    await expect.poll(() => filterParameters(page)).toEqual([]);
    await expect(page.getByRole('searchbox', { name: 'Profession or skill' })).toHaveValue('');
    expect(await horizontalOverflow(page)).toBe(0);
});

test('salary bounds accept a decimal comma and keep the selected range when sorting', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/jobs?lang=en');
    const rail = page.getByRole('complementary', { name: 'Search filters', exact: true });
    await group(rail, 'Salary').click();
    await rail.locator('#job-search-salary_min').fill('1500,50');
    await rail.locator('#job-search-salary_max').fill('2250');
    await expect(rail.locator('#job-search-currency')).toHaveValue('EUR');
    await expect(rail.locator('#job-search-period')).toHaveValue('reported');
    await rail.getByRole('button', { name: 'Apply filters', exact: true }).click();
    const expected = { salary_currency: 'EUR', salary_period: 'reported', salary_min: '1500.50', salary_max: '2250' };
    await expect.poll(() => parameters(page)).toMatchObject(expected);
    for (const sort of ['salary_desc', 'salary_asc']) {
        await page.locator('#job-search-sort').selectOption(sort);
        await expect.poll(() => parameters(page)).toMatchObject({ ...expected, sort });
    }
    await page.reload();
    await expect(page.locator('#job-search-sort')).toHaveValue('salary_asc');
    await expect(page.locator('.job-results-header .form-description')).toHaveCount(0);
    await expect(rail.locator('#job-search-salary_min')).toHaveValue('1500.50');
});
