import { expect, test } from '@playwright/test';
import { horizontalOverflow } from './helpers';
import { pageAddress } from './page-address';

async function openPicker(page) {
    const trigger = page.getByTestId('occupation-filter-open');
    const drawer = page.locator('.job-filter-trigger button:visible');
    await expect(trigger.or(drawer).first()).toBeVisible();
    if (!await trigger.isVisible()) await drawer.click();
    await trigger.click();
    const modal = page.getByRole('dialog').filter({ has: page.getByTestId('occupation-filter-dialog') });
    await expect(modal.getByRole('searchbox')).toBeFocused();
    return modal;
}

test('category picker loads a branch on demand, applies native IDs and discards a cancelled edit', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/jobs?country_code=AD&lang=en');
    const parents = [];
    page.on('request', request => {
        const url = new URL(request.url());
        if (url.pathname.endsWith('/references/subcategories') && url.searchParams.has('parent_id')) {
            parents.push(url.searchParams.get('parent_id'));
        }
    });
    const modal = await openPicker(page);
    const search = modal.getByRole('searchbox');
    const row = modal.locator('[data-occupation-kind="categories"]').filter({ hasText: 'Software development' });
    const category = row.getByRole('checkbox', { name: 'Software development', exact: true });
    await search.fill('Software development');
    await expect(row.locator('label svg')).toBeVisible();
    const id = await category.getAttribute('data-occupation-id');
    await category.check();
    expect(parents).toEqual([]);
    await row.getByRole('button', { expanded: false }).press('Enter');
    const children = modal.locator('.occupation-children');
    const child = children.getByRole('checkbox').first();
    await expect(children.locator('label svg').first()).toBeVisible();
    expect(parents).toHaveLength(1);
    const childId = await child.getAttribute('data-occupation-id');
    await expect(child).toBeChecked();
    const firstPageCount = await children.getByRole('checkbox').count();
    await child.uncheck();
    await expect(category).toBeChecked({ indeterminate: true });
    await expect(category).toHaveAttribute('aria-checked', 'mixed');
    expect(parents.length).toBeGreaterThan(1);
    expect(new Set(parents).size).toBe(1);
    const siblings = await children.getByRole('checkbox', { checked: true }).evaluateAll(inputs => inputs.map(input => input.dataset.occupationId));
    expect(siblings.length).toBeGreaterThan(firstPageCount);
    expect(siblings).not.toContain(childId);
    await child.check();
    await expect(category).toBeChecked();
    await expect(category).not.toHaveAttribute('aria-checked', 'mixed');
    await child.uncheck();
    await expect(category).toBeChecked({ indeterminate: true });
    await modal.getByTestId('occupation-filter-apply').click();
    await expect(modal).toHaveCount(0);
    await expect.poll(() => pageAddress(page.url()).searchParams.getAll('category_ids[]')).toEqual([id]);
    const appliedUrl = page.url();
    const applied = pageAddress(appliedUrl);
    expect(applied.searchParams.getAll('subcategory_ids[]').sort()).toEqual([...siblings].sort());
    expect(applied.searchParams.get('country_code')).toBe('AD');

    await openPicker(page);
    await search.fill('Software development');
    await expect(category).toBeChecked({ indeterminate: true });
    await row.getByRole('button', { expanded: false }).click();
    await expect(child).not.toBeChecked();
    await category.click();
    await expect(category).toBeChecked();
    await expect(child).toBeChecked();
    await category.uncheck();
    await expect(child).not.toBeChecked();
    await modal.getByTestId('occupation-filter-cancel').click();
    await expect(page.getByTestId('occupation-filter-open')).toBeFocused();
    await expect(page).toHaveURL(appliedUrl);
});

test('phone drawer keeps focus and filters when a nested category search closes', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 780 });
    await page.goto('/jobs?country_code=AD&lang=de');
    const modal = await openPicker(page);
    await expect(page.locator('dialog[open]')).toHaveCount(2);
    const first = modal.locator('[data-occupation-kind="categories"]').first();
    await first.getByRole('checkbox').check();
    await first.getByRole('button').click();
    await expect(modal.locator('.occupation-children input').first()).toBeVisible();
    await expect(modal.getByRole('searchbox')).toHaveAccessibleName(/.+/);
    await modal.getByRole('searchbox').fill('backend');
    await expect(modal.locator('[data-occupation-kind="subcategories"]').first()).toBeVisible();
    await expect(modal.locator('section').last()).toHaveAccessibleName(/.+/);
    expect(await modal.evaluate(element => element.scrollWidth - element.clientWidth)).toBeLessThanOrEqual(1);
    expect(await horizontalOverflow(page)).toBe(0);
    await page.keyboard.press('Escape');
    await expect(page.locator('dialog[open]')).toHaveCount(1);
    await expect(page.getByTestId('occupation-filter-open')).toBeFocused();
    await openPicker(page);
    await expect(first.getByRole('checkbox')).not.toBeChecked();
    expect(pageAddress(page.url()).searchParams.has('category_ids[]')).toBe(false);
});

test('location focus lists countries without duplicate guidance and company categories expand with the registry key', async ({ page }) => {
    await page.goto('/?lang=en');
    const location = page.getByPlaceholder('City, region or country', { exact: true });
    await location.focus();
    await expect(location).toHaveAttribute('aria-expanded', 'true');
    await expect(page.getByRole('option', { name: 'Lithuania', exact: true })).toBeVisible();
    await expect(page.locator('[data-live-guidance]:visible')).toHaveCount(0);
    await location.press('Escape');
    await expect(location).toHaveAttribute('aria-expanded', 'false');
    await expect(page.locator('.form-option-panel:visible')).toHaveCount(0);
    await location.fill('V');
    await expect(location).toHaveAttribute('aria-expanded', 'true');
    await location.fill('Viln');
    await expect(page.getByRole('option', { name: /^Vilnius,/u })).toBeVisible();
    await page.goto('/companies?lang=en');
    await page.locator('[aria-controls="company-directory-advanced"]').click();
    await page.locator('#company-filter-category_id').click();
    const modal = page.getByTestId('occupation-filter-dialog');
    const row = modal.locator('[data-occupation-kind="categories"]').first();
    await row.getByRole('checkbox').check();
    await row.getByRole('button', { expanded: false }).click();
    const branch = modal.locator('.occupation-children input').first();
    await branch.check();
    const id = await branch.getAttribute('data-occupation-id');
    await page.getByTestId('occupation-filter-apply').click();
    await expect(page.locator('#company-filter-subcategory_id')).toHaveAttribute('value', id);
    await page.locator('#company-filter-subcategory_id').click();
    await modal.locator('[data-occupation-kind="categories"]').first().getByRole('button', { expanded: false }).click();
    await expect(branch).toBeChecked();
});
