import { expect, test } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { horizontalOverflow, signIn, expectPageReadyForContrast } from './helpers';

test('professional free text and the selected occupation stay independent', async ({ page }, testInfo) => {
    await signIn(page, 'seeker', '/candidate/profile?section=professional');
    const role = page.locator('#candidate-profile-profession');
    const catalog = page.locator('#candidate-profile-profession_code');
    await expect(role).toHaveRole('combobox');
    await expect(role).toHaveAccessibleName('Main profession');
    await expect(catalog).toBeVisible();
    await expect(catalog).toHaveValue(/^(?!Loading\.\.\.$)\S.+/u);
    const previous = await catalog.inputValue();
    const panel = page.locator('.form-autocomplete-panel');
    const choice = panel.getByRole('option', { name: 'Platform Engineer', exact: true });
    const screens = testInfo.project.name === 'tablet' ? [768] : testInfo.project.use.hasTouch ? [320, 390] : [768, 1440];
    for (const width of screens) {
        await page.setViewportSize({ width, height: 844 });
        await role.fill('Platform Eng');
        await expect(choice).toBeVisible();
        const bounds = await panel.boundingBox();
        expect(bounds.x).toBeGreaterThanOrEqual(0);
        expect(bounds.x + bounds.width).toBeLessThanOrEqual(width + 1);
        expect(await horizontalOverflow(page)).toBe(0);
        await expectPageReadyForContrast(page);
        const audit = await new AxeBuilder({ page }).include('.form-autocomplete-panel').include('.form-autocomplete')
            .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
        expect(audit.violations.map(issue => [issue.id, issue.nodes.map(node => node.failureSummary)])).toEqual([]);
        if (testInfo.project.use.hasTouch) {
            await choice.tap();
        } else {
            await role.press('ArrowDown');
            await expect(role).toHaveAttribute('aria-activedescendant', await choice.getAttribute('id'));
            await role.press('Enter');
        }
        await expect(role).toHaveValue('Platform Engineer');
        await expect(panel).toBeHidden();
        await expect(catalog).toHaveValue(previous);
        await role.fill('My own professional profile');
        await role.press('Tab');
        await expect(role).toHaveValue('My own professional profile');
        await expect(catalog).toHaveValue(previous);
    }
});

test('vacancy title accepts a suggestion or custom text without changing its category', async ({ page }) => {
    await signIn(page, 'employer', '/employer/jobs/new');
    const title = page.locator('#job-form-title');
    const category = page.locator('#job-form-category_id');
    await expect(title).toHaveAccessibleName(/Job title/u);
    const previous = await category.getAttribute('value');
    await title.fill('Platform Eng');
    const option = page.locator('.form-autocomplete-panel').getByRole('option', { name: 'Platform Engineer', exact: true });
    await expect(option).toBeVisible();
    await title.press('Alt+ArrowUp');
    await expect(option).toBeHidden();
    await expect(title).toHaveValue('Platform Eng');
    await title.press('Alt+ArrowDown');
    await expect(option).toBeVisible();
    await title.press('ArrowDown');
    await title.press('Enter');
    await expect(title).toHaveValue('Platform Engineer');
    expect(await category.getAttribute('value')).toBe(previous);
    await title.fill('Infrastructure developer, multilingual team');
    await title.press('Escape');
    await expect(title).toHaveValue('Infrastructure developer, multilingual team');
});
