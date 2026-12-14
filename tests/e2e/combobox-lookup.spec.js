import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { horizontalOverflow, signIn } from './helpers';

async function accessible(page, selector) {
    const axe = new AxeBuilder({ page }).include(selector)
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']);
    const audit = await axe.analyze();
    expect(audit.violations).toEqual([]);
}

async function activate(field, hasTouch) {
    if (hasTouch) await field.tap();
    else await field.press('Alt+ArrowDown');
}

test('directory search preserves the registration locale until a choice is confirmed', async ({ page }, { project }) => {
    await page.goto('/register/candidate');
    const trigger = page.locator('#preferred_locale');
    await expect(trigger).toHaveValue('en');
    await accessible(page, '#preferred_locale');
    const panel = page.locator('.form-select-search');
    const query = panel.getByRole('combobox');
    const data = () => trigger.evaluate(field => new FormData(field.form).getAll(field.name));
    await activate(trigger, project.use.hasTouch);
    await expect(query).toBeFocused();
    await expect(query).toHaveAccessibleName('Search');
    await expect(query).toHaveAttribute('aria-controls', await trigger.getAttribute('aria-controls'));
    await query.fill('zzzzzz');
    await expect(panel.getByRole('status')).toHaveText('No matching options.');
    await expect(panel.getByRole('option')).toHaveCount(0);
    expect(await data()).toEqual(['en']);
    await query.press('Escape');
    await expect(trigger).toBeFocused();
    await expect(panel).toBeHidden();

    await activate(trigger, project.use.hasTouch);
    await query.fill('lietuviu');
    const option = panel.getByRole('option', { name: /Lietuvi/u });
    await expect(option).toBeVisible();
    await expect(query).toHaveAttribute('aria-activedescendant', await option.getAttribute('id'));
    await accessible(page, '.form-select-search');
    if (project.use.hasTouch) await option.tap();
    else await query.press('Enter');
    await expect(panel).toBeHidden();
    await expect(trigger).toHaveValue('lt');
    expect(await data()).toEqual(['lt']);
    expect(await horizontalOverflow(page)).toBe(0);
});

test('public FAQ category commits a list entry and discards an unfinished replacement', async ({ page }, { project }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/faq');
    const category = page.getByRole('main').getByRole('combobox', { name: 'Category' });
    const panel = page.locator('.form-select-search');
    const query = panel.getByRole('combobox');
    const rows = page.locator('main .ui-accordion-trigger');
    await expect(rows.first()).toBeVisible();
    const total = await rows.count();
    await activate(category, project.use.hasTouch);
    await query.fill('jobs find');
    await expect(panel.getByRole('option')).toHaveCount(1);
    await panel.getByRole('option', { name: 'Finding jobs' }).click();
    await expect.poll(() => rows.count()).toBeLessThan(total);
    expect(await rows.count()).toBeGreaterThan(0);
    const value = await category.inputValue();
    expect(value).not.toBe('');
    await activate(category, project.use.hasTouch);
    await expect(panel.getByRole('option', { selected: true })).toHaveText('Finding jobs');
    await query.fill('unknown');
    await page.locator('main h1').click();
    await expect(category).toHaveValue(value);
    await expect(panel).toBeHidden();
    expect(await horizontalOverflow(page)).toBe(0);
});

test('employer searches vacancies and submits the selected ID to the report', async ({ page }, { project }) => {
    await signIn(page, 'employer', '/employer/reports');
    const trigger = page.locator('main select[name="job_id"]');
    const choices = trigger.locator('option:not([data-empty-option])');
    await expect.poll(() => choices.count()).toBeGreaterThan(0);
    const title = await choices.first().innerText();
    const id = await choices.first().getAttribute('value');
    await activate(trigger, project.use.hasTouch);
    const panel = page.locator('.form-select-search');
    const input = panel.getByRole('combobox');
    const result = page.waitForResponse(response => {
        const url = new URL(response.url());
        return url.pathname === '/api/v1/employer/jobs' && url.searchParams.get('search') === title;
    });
    await input.fill(title);
    expect((await result).ok()).toBe(true);
    const row = panel.getByRole('option', { name: title, exact: true }).first();
    await expect(row).toBeVisible();
    if (project.use.hasTouch) await row.tap();
    else await input.press('Enter');
    await expect(trigger).toHaveValue(id);
    const request = page.waitForResponse(response => new URL(response.url()).pathname === '/api/v1/employer/reports');
    await page.getByRole('main').getByRole('button', { name: 'Preview', exact: true }).click();
    const report = await request;
    expect(report.ok()).toBe(true);
    expect(new URL(report.url()).searchParams.get('job_id')).toBe(id);
});
