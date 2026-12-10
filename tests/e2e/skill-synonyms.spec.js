import { expect, test } from '@playwright/test';
import { sessionHeaders, signIn } from './helpers';

test('an administrator saves skill aliases and search returns the canonical skill', async ({ page }) => {
    await signIn(page, 'admin', '/admin/references');
    await page.getByRole('combobox', { name: 'Reference list', exact: true }).selectOption('skills');
    await page.getByRole('button', { name: 'Add entry', exact: true }).click();
    await page.getByRole('textbox', { name: 'Name', exact: true }).fill('Browser accessibility');
    await page.getByLabel('Skill synonyms', { exact: true }).fill('Inclusive Web\nAccessible UI');

    const saved = page.waitForResponse((response) => response.request().method() === 'POST' && response.url().endsWith('/api/v1/admin/references/skills'));
    await page.getByRole('button', { name: 'Save entry', exact: true }).click();
    expect((await saved).status()).toBe(201);

    const row = page.getByRole('row').filter({ hasText: 'Browser accessibility' });
    await row.getByRole('button', { name: 'Edit', exact: true }).click();
    await expect(page.getByLabel('Skill synonyms', { exact: true })).toHaveValue('Accessible UI\nInclusive Web');

    const result = await page.request.get('/api/skills?query=inclusive+web', { headers: sessionHeaders(page) });
    expect(result.ok()).toBe(true);
    expect(await result.json()).toMatchObject([{ name: 'Browser accessibility' }]);
});
