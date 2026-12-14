import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { signIn, horizontalOverflow } from './helpers';

test('manages glossary terms and searches memory from the admin panel on a narrow screen', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 900 });
    await signIn(page, 'admin', '/admin/translation-terminology');
    await expect(page.getByRole('heading', { name: 'Translation terminology' })).toBeVisible();
    await page.getByRole('combobox', { name: 'Target language' }).selectOption('lt');

    await page.getByRole('button', { name: 'Add term' }).click();
    const dialog = page.getByRole('dialog', { name: 'Add term' });
    await dialog.getByRole('combobox', { name: 'Source language' }).selectOption('en');
    await dialog.getByRole('textbox', { name: 'Source term', exact: true }).fill('Interview panel');
    await dialog.getByRole('textbox', { name: 'Preferred translation' }).fill('Pokalbio komisija');
    await dialog.getByRole('textbox', { name: 'Notes' }).fill('Recruitment glossary browser fixture');
    await dialog.getByRole('checkbox', { name: 'Required term' }).check();
    await dialog.getByRole('button', { name: 'Save', exact: true }).click();

    const glossary = page.getByRole('tabpanel', { name: 'Glossary' });
    const row = glossary.getByRole('list', { name: 'Glossary' }).getByRole('listitem').filter({ hasText: 'Interview panel' });
    const collapsed = row.locator('details:not([open]) > summary').filter({ hasText: /^Interview panel$/ });
    await collapsed.click();
    await expect(row.getByText('Pokalbio komisija', { exact: true })).toBeVisible();
    const search = glossary.getByRole('combobox', { name: 'Search terms' });
    const filter = async (value, submit) => {
        const filtered = page.waitForResponse(response => {
            const url = new URL(response.url());
            return url.pathname === '/api/v1/admin/translation-terminology/glossary'
                && url.searchParams.get('q') === value && url.searchParams.get('target_locale') === 'lt';
        });
        await submit();
        expect((await filtered).ok()).toBe(true);
        await expect(row).toBeVisible();
    };
    await search.fill('pokalbio kom');
    await page.locator('.form-autocomplete-panel').getByRole('option').filter({ hasText: 'Pokalbio komisija' }).click();
    await expect(search).toHaveValue('Pokalbio komisija');
    await filter('Pokalbio komisija', () => glossary.getByRole('button', { name: 'Search', exact: true }).click());
    await search.fill('INTERVIEW PANEL');
    await filter('INTERVIEW PANEL', () => search.press('Enter'));
    if (await collapsed.isVisible()) await collapsed.click();

    await row.getByRole('button', { name: 'Edit', exact: true }).click();
    const edit = page.getByRole('dialog', { name: 'Edit term' });
    await edit.getByRole('textbox', { name: 'Preferred translation' }).fill('Atrankos komisija');
    await edit.getByRole('button', { name: 'Save', exact: true }).click();
    const updated = row.getByText('Atrankos komisija', { exact: true });
    await expect(updated).toBeAttached();
    if (await collapsed.isVisible()) await collapsed.click();
    await expect(updated).toBeVisible();

    await row.getByRole('button', { name: 'Delete', exact: true }).click();
    await page.getByRole('alertdialog').getByRole('button', { name: 'Delete', exact: true }).click();
    await expect(glossary.getByText('No matching glossary terms.').first()).toBeVisible();

    await page.getByRole('tab', { name: 'Translation memory' }).click();
    const memory = page.getByRole('tabpanel', { name: 'Translation memory' });
    await memory.getByRole('textbox', { name: 'Find a reviewed translation' }).fill('No approved translation fixture');
    await memory.getByRole('button', { name: 'Search', exact: true }).click();
    await expect(memory.getByText('No reviewed translations match this text.').first()).toBeVisible();

    expect(await horizontalOverflow(page)).toBe(0);
    const audit = await new AxeBuilder({ page }).include('main')
        .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    expect(audit.violations).toEqual([]);
});
