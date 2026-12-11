import { expect, test } from '@playwright/test';
import { horizontalOverflow, signIn } from './helpers';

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
        expect(action.x, context).toBeGreaterThanOrEqual(control.x + control.width);
        expect(Math.abs(control.y + control.height / 2 - action.y - action.height / 2), context).toBeLessThan(3);
        expect(await horizontalOverflow(page), context).toBe(0);
    }
}

test('public search fields keep their submit action alongside them', async ({ page }) => {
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

test('additional preference chips preserve the adjacent selector position', async ({ page }) => {
    await signIn(page, 'seeker', '/candidate/preferences');
    await page.setViewportSize({ width: 1440, height: 900 });
    const categories = page.locator('#desired_categories');
    const industries = page.locator('#preferred_industries');
    await expect(categories.locator('option').first()).toBeAttached();
    const options = await categories.locator('option').evaluateAll(options => options.filter(option => !option.disabled && option.value).slice(0, 3).map(option => option.value));
    expect(options.length).toBeGreaterThan(1);
    await categories.selectOption(options);
    const section = categories.locator('xpath=ancestor::div[contains(concat(" ", normalize-space(@class), " "), " form-field ")][1]');
    await expect(section.getByRole('listitem')).toHaveCount(options.length);
    const [left, right] = await Promise.all([categories.boundingBox(), industries.boundingBox()]);
    expect(Math.abs(left.y - right.y)).toBeLessThan(2);
    expect(Math.abs(left.height - right.height)).toBeLessThan(2);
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
    const card = page.getByTestId('company-directory-card').first();
    const name = card.getByRole('heading', { name: /Workplace Technology/ });
    await expect(name).toBeVisible();
    const nameLines = await name.evaluate(heading => heading.getBoundingClientRect().height / parseFloat(getComputedStyle(heading).lineHeight));
    expect(nameLines).toBeGreaterThan(1.5);
    const [avatar, identity] = await Promise.all([card.locator('.ui-avatar').boundingBox(), name.locator('..').boundingBox()]);
    expect(Math.abs(avatar.height - avatar.width)).toBeLessThan(1);
    expect(Math.abs(avatar.y + avatar.height / 2 - identity.y - identity.height / 2)).toBeLessThan(2);
    expect(await horizontalOverflow(page)).toBe(0);
});
