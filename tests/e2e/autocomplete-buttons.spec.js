import { expect, test } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';
import { horizontalOverflow, signIn } from './helpers';
import { pageAddress } from './page-address';

async function accessibility(page) {
    const audit = await new AxeBuilder({ page }).include('.form-autocomplete-panel').include('.form-autocomplete')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    expect(audit.violations.map(issue => [issue.id, issue.nodes.map(node => node.failureSummary)])).toEqual([]);
    expect(await horizontalOverflow(page)).toBe(0);
}

test('autocomplete follows keyboard focus and preserves arbitrary searches', async ({ page }) => {
    await page.goto('/?lang=en');
    const field = page.locator('#app[data-v-app] input[name=q]').first();
    await expect(field).toHaveAccessibleName('Profession or skill');
    await field.fill('Platform Eng');
    const option = page.locator('.form-autocomplete-panel').locator('[role=option]:not([aria-disabled=true])').first();
    await expect(option).toHaveText('Platform Engineer');
    await field.press('ArrowDown');
    await expect(field).toHaveAttribute('aria-activedescendant', await option.getAttribute('id'));
    await expect(field).toBeFocused();
    await accessibility(page);
    await field.press('Escape');
    await expect(field).toHaveValue('Platform Eng');
    await expect(field).toHaveAttribute('aria-expanded', 'false');
    await field.press('ArrowDown');
    await expect(option).toBeVisible();
    await field.press('ArrowDown');
    await field.press('Enter');
    await expect(field).toHaveValue('Platform Engineer');
    await expect(option).toBeHidden();
    await field.fill('Engi');
    await expect(option).toBeVisible();
    await field.press('Enter');
    await expect.poll(() => pageAddress(page.url()).searchParams.get('q')).toBe('Engi');
});

test('autocomplete accepts touch, clears and offers an accessible empty state', async ({ page }, testInfo) => {
    await page.goto('/companies?lang=en');
    const field = page.locator('#app[data-v-app] #company-directory-query');
    await field.fill('Tech');
    const choice = page.locator('.form-autocomplete-panel').getByRole('option', { name: 'Tech Corp' });
    await expect(choice).toBeVisible();
    if (testInfo.project.use.hasTouch) await choice.tap();
    else await choice.click();
    await expect(field).toHaveValue('Tech Corp');
    await expect(field).toHaveAttribute('aria-expanded', 'false');
    await field.fill('NoCompanyMatch12345678');
    await expect(page.locator('.form-autocomplete-panel [role=status]')).toBeVisible();
    await expect(field).not.toHaveAttribute('aria-busy', 'true');
    await accessibility(page);
    await field.locator('xpath=ancestor::div[contains(@class,"form-autocomplete")]').locator('[data-input-action=clear]').click();
    await expect(field).toHaveValue('');
    await expect(field).toBeFocused();
});

test('candidate company suggestions never change privacy without a separate action', async ({ page }) => {
    await signIn(page, 'seeker', '/candidate/privacy');
    const field = page.getByRole('combobox', { name: 'Find a company' });
    const writes = [];
    page.on('request', request => {
        if (request.url().includes('/candidate/privacy') && request.method() !== 'GET') writes.push(request.method());
    });
    await field.fill('Tech');
    await page.locator('.form-autocomplete-panel').getByRole('option', { name: 'Tech Corp' }).click();
    await expect(field).toHaveValue('Tech Corp');
    await field.press('Enter');
    await expect(page.getByRole('button', { name: 'Hide from Tech Corp', exact: true })).toBeVisible();
    expect(writes).toEqual([]);
});

async function surface(control) {
    await expect(control).toBeVisible();
    return control.evaluate(el => {
        const css = getComputedStyle(el);
        let parent = el.parentElement;
        while (parent.parentElement && getComputedStyle(parent).backgroundColor === 'rgba(0, 0, 0, 0)') parent = parent.parentElement;
        return { background: css.backgroundColor, text: css.color, shadow: css.boxShadow, parent: getComputedStyle(parent).backgroundColor };
    });
}

test('editor buttons distinguish save, delete and secondary actions on their surface', async ({ page }) => {
    await signIn(page, 'admin', '/admin/faq');
    await page.getByRole('main').getByRole('button', { name: 'Add category', exact: true }).click();
    const editor = page.getByRole('dialog', { name: 'Frequently asked questions' });
    const save = editor.getByRole('button', { name: 'Save content', exact: true });
    await expect(save).toBeDisabled();
    await editor.locator('#faq-current-category').fill('Editorial');
    await editor.locator('#faq-question').fill('How can I save?');
    await editor.locator('#faq-answer').fill('Select Save content.');
    await expect(save).toBeEnabled();
    const remove = editor.locator('button[data-variant=danger]:enabled:visible').first();
    const secondary = editor.locator('button[data-variant=secondary]:enabled:visible').first();
    await expect(remove).toBeVisible();
    await expect.poll(async () => (await surface(save)).background).toBe('rgb(37, 99, 235)');
    await expect.poll(async () => (await surface(remove)).background).toBe('rgb(185, 28, 28)');
    for (const control of [save, remove, secondary]) {
        const style = await surface(control);
        if (control !== secondary) expect(style.text).toBe('rgb(255, 255, 255)');
        expect(style.background).not.toBe(style.parent);
        expect(style.shadow).not.toBe('none');
    }
    await editor.locator('#faq-current-category').fill('Ed');
    await expect(editor.locator('.form-autocomplete-panel')).toBeVisible();
    await editor.locator('#faq-current-category').press('Escape');
    await expect(editor).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);
});
