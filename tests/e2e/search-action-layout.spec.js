import { expect, test } from '@playwright/test';
import { horizontalOverflow, signIn } from './helpers';
import { applyJobPicker, openJobPicker } from './job-picker';

async function inlineControls(page, url, locator) {
    await page.goto(url);
    const field = page.locator(locator).first();
    await expect(field).toBeVisible();
    const row = field.locator('xpath=ancestor::div[contains(concat(" ", normalize-space(@class), " "), " form-search-actions ")][1]');
    const submit = row.locator('.form-search-actions-buttons button').first();
    for (const width of [320, 768, 1440]) {
        await page.setViewportSize({ width, height: 900 });
        await expect(submit).toBeVisible();
        const [control, action] = await Promise.all([field.boundingBox(), submit.boundingBox()]);
        const context = url + ' at ' + width + 'px';
        expect(control.width, context).toBeGreaterThanOrEqual(44);
        if (width === 320 && (url === '/' || url === '/jobs')) {
            const group = await field.locator('xpath=ancestor::div[contains(concat(" ", normalize-space(@class), " "), " form-input-layout ")][1]').boundingBox();
            expect(action.y, context).toBeGreaterThanOrEqual(group.y + group.height);
            expect(Math.abs(action.x - group.x), context).toBeLessThan(2);
            expect(Math.abs(action.width - group.width), context).toBeLessThan(2);
        } else {
            expect(action.x, context).toBeGreaterThanOrEqual(control.x + control.width);
            expect(Math.abs(control.y + control.height / 2 - action.y - action.height / 2), context).toBeLessThan(3);
        }
        expect(await horizontalOverflow(page), context).toBe(0);
    }
}

test('public search actions align with their fields and wide search forms stack on phones', async ({ page }) => {
    await inlineControls(page, '/', 'form input[name="q"]');
    await inlineControls(page, '/jobs', 'form[role="search"] input');
    await inlineControls(page, '/companies', '#company-directory-query');
});

test('employer search and filters align across viewport sizes', async ({ page }) => {
    await signIn(page, 'employer', '/employer/jobs');
    await inlineControls(page, '/employer/jobs', '#job-management-search');
    await inlineControls(page, '/employer/candidates', 'form input[type="search"]');
});

test('admin catalog and translation search align across viewport sizes', async ({ page }) => {
    await signIn(page, 'admin', '/admin/users');
    await inlineControls(page, '/admin/users', 'form input[type="search"]');
    await inlineControls(page, '/admin/translations', '#translation-search');
});

test('multiple occupation preferences preserve the adjacent selector position', async ({ page }) => {
    await signIn(page, 'seeker', '/candidate/preferences');
    await page.setViewportSize({ width: 1440, height: 900 });
    const categories = page.locator('#desired_categories');
    const subcategories = page.locator('#desired_subcategory_codes');
    await expect(subcategories).toBeVisible();
    const before = await subcategories.boundingBox();
    const picker = await openJobPicker(page, categories);
    const clear = picker.getByTestId('occupation-filter-clear');
    if (await clear.isEnabled()) await clear.click();
    const choices = picker.locator('[data-occupation-kind="categories"] input[type=checkbox]');
    await expect(choices.nth(2)).toBeVisible();
    for (let index = 0; index < 3; index++) await choices.nth(index).check();
    await expect(picker.locator('.form-chip-list li')).toHaveCount(3);
    await applyJobPicker(picker);
    await expect(categories).toHaveAttribute('value', /^\d+,\d+,\d+$/u);
    const [left, right] = await Promise.all([categories.boundingBox(), subcategories.boundingBox()]);
    expect(Math.abs(left.y - right.y)).toBeLessThan(2);
    expect(Math.abs(before.height - right.height)).toBeLessThan(2);
    expect(Math.abs(before.y - right.y)).toBeLessThan(2);
    await page.setViewportSize({ width: 320, height: 844 });
    expect(await horizontalOverflow(page)).toBe(0);
});

test('long employer names wrap and remain centered beside a fixed-size logo', async ({ page }) => {
    await page.route(/\/api\/v1\/public\/companies(?:\?.*)?$/u, async route => {
        const response = await route.fetch();
        const payload = await response.json();
        payload.data[0].name = 'Workplace Technology and Recruitment Research Cooperative';
        await route.fulfill({ response, json: payload });
    });
    await page.setViewportSize({ width: 320, height: 900 });
    await page.goto('/companies');
    // The initial directory is server-rendered. A new search fetches the long-name fixture.
    const card = page.getByTestId('company-directory-card').first();
    await expect(card).toBeVisible();
    await page.locator('#company-directory-query').fill('Amber');
    await page.locator('#company-directory-query').press('Enter');
    const name = card.getByRole('heading', { name: /Workplace Technology/ });
    await expect(name).toBeVisible();
    const nameLines = await name.evaluate(heading => heading.getBoundingClientRect().height / parseFloat(getComputedStyle(heading).lineHeight));
    expect(nameLines).toBeGreaterThan(1.5);
    const [avatar, identity] = await Promise.all([card.locator('.ui-avatar').boundingBox(), name.locator('..').boundingBox()]);
    expect(Math.abs(avatar.height - avatar.width)).toBeLessThan(1);
    expect(Math.abs(avatar.y + avatar.height / 2 - identity.y - identity.height / 2)).toBeLessThan(2);
    expect(await horizontalOverflow(page)).toBe(0);
});
