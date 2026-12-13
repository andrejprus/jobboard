import { expect } from '@playwright/test';

export async function openJobPicker(page, trigger = page.locator('#job-form-category_id')) {
    await expect(trigger).toHaveAttribute('aria-haspopup', 'dialog');
    await trigger.press('Enter');
    const dialog = page.getByRole('dialog').filter({ has: page.getByTestId('occupation-filter-dialog') });
    await expect(dialog.getByRole('searchbox')).toBeFocused();
    return dialog;
}

export async function applyJobPicker(dialog) {
    await dialog.getByTestId('occupation-filter-apply').click();
    await expect(dialog).toHaveCount(0);
}

export async function pickJobCategory(page, category, branch) {
    const dialog = await openJobPicker(page);
    await dialog.getByRole('searchbox').fill(category);
    const root = dialog.locator('[data-occupation-kind="categories"]').filter({
        has: page.getByRole('checkbox', { name: category, exact: true }),
    });
    await root.getByRole('checkbox').check();
    if (branch) {
        await root.getByRole('button', { expanded: false }).press('Enter');
        await dialog.locator('.occupation-children').getByRole('checkbox', { name: branch, exact: true }).check();
    }
    await applyJobPicker(dialog);
    await expect(page.locator('#job-form-category_id')).toContainText(category);
    if (branch) await expect(page.locator('#job-form-subcategory_id')).toContainText(branch);
}
