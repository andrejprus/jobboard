import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { horizontalOverflow, signIn, waitForContentArrival } from './helpers';

async function accessible(page, selector) {
    await waitForContentArrival(page);
    const audit = await new AxeBuilder({ page }).include(selector)
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa']).analyze();
    expect(audit.violations.map(({ id, nodes }) => ({ id, targets: nodes.map(({ target }) => target) }))).toEqual([]);
    expect(await horizontalOverflow(page)).toBe(0);
}

test('terms and optional consent stay independent and submit once each', async ({ page }, testInfo) => {
    await page.goto('/register/candidate/_/lang/en');
    const terms = page.locator('input[name=terms_accepted]');
    const marketing = page.locator('input[name=marketing_consent]');
    await expect(terms).toBeEnabled();
    await expect(terms).toHaveAccessibleName(/terms/i);
    await expect(marketing).toHaveAccessibleName(/\S/);
    const toggle = input => testInfo.project.use.hasTouch ? input.locator('..').tap() : input.press('Space');
    await toggle(marketing);
    await expect(terms).not.toBeChecked();
    await expect(marketing).toBeChecked();
    await toggle(terms);
    const consent = () => terms.evaluate(input => {
        const data = new FormData(input.form);
        return ['terms_accepted', 'marketing_consent'].map(name => data.getAll(name).length);
    });
    expect(await consent()).toEqual([1, 1]);
    await toggle(marketing);
    expect(await consent()).toEqual([1, 0]);
    await accessible(page, '.form-choice');
});

test('visible professions toggle together without changing another category', async ({ page }, testInfo) => {
    const touch = testInfo.project.use.hasTouch;
    const toggle = input => touch ? input.tap() : input.press('Space');
    await page.goto('/jobs/_/lang/en');
    const filters = page.getByRole('button', { name: 'Search filters', exact: true });
    const details = page.getByRole('button', { name: 'Vacancy details', exact: true });
    await expect(filters.or(details).first()).toBeVisible();
    if (await filters.isVisible()) await filters.click();
    await details.click();
    await page.getByTestId('profession-picker-open').click();
    const picker = page.getByTestId('profession-picker');
    const groups = picker.locator('.profession-category:has([data-checkbox-parent])');
    const group = groups.first();
    const parent = group.getByRole('checkbox', { name: 'Select displayed professions', exact: true });
    const items = group.locator('input[data-profession-id]');
    await expect(parent).toBeVisible();
    await expect(parent).toHaveAccessibleDescription((await group.getByRole('heading').innerText()).trim());
    expect((await parent.getAttribute('aria-controls')).split(' ')).toEqual(await items.evaluateAll(nodes => nodes.map(node => node.id)));
    const other = picker.locator('.profession-category').last().locator('input[data-profession-id]').first();
    await toggle(other);
    await toggle(items.first());
    await expect(parent).toBeChecked({ indeterminate: true });
    await expect(parent).toHaveAttribute('aria-checked', 'mixed');
    await accessible(page, '.profession-filter');
    await toggle(parent);
    await expect(parent).toBeChecked();
    await expect(group.locator('input[data-profession-id]:checked')).toHaveCount(await items.count());
    await toggle(items.last());
    await expect(parent).toBeChecked({ indeterminate: true });
    await toggle(items.last());
    await expect(parent).toBeChecked();
    await toggle(parent);
    await expect(group.locator('input[data-profession-id]:checked')).toHaveCount(0);
    await expect(other).toBeChecked();
    await page.getByTestId('profession-cancel').click();
    await page.getByTestId('profession-picker-open').click();
    await expect(parent).toBeVisible();
    await expect(picker.locator('input:checked')).toHaveCount(0);
});

test('report metrics use a single keyboard group and a mixed parent', async ({ page }, testInfo) => {
    await signIn(page, 'employer', '/employer/reports');
    await page.getByRole('combobox', { name: 'Group by' }).selectOption('job');
    const group = page.getByRole('group', { name: 'Metrics' });
    const parent = group.getByRole('checkbox', { name: 'Select all', exact: true });
    const first = group.getByRole('checkbox').nth(1);
    await expect(parent).toBeChecked();
    if (testInfo.project.use.hasTouch) {
        await first.tap();
    } else {
        await parent.press('ArrowDown');
        await expect(first).toBeFocused();
        await page.keyboard.press('Space');
        await expect(first).toBeFocused();
    }
    await expect(parent).toBeChecked({ indeterminate: true });
    await accessible(page, '.form-checkbox-group');
    await parent.press('Space');
    await expect(group.locator('input:not(:checked)')).toHaveCount(0);
    await parent.press('Space');
    await expect(group.locator('input:checked')).toHaveCount(0);
});
