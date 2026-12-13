import { expect, test } from '@playwright/test';
import { horizontalOverflow } from './helpers';

// Keep the HTML fixture in page.route on reload as well as on the first request.
test.use({ serviceWorkers: 'block' });

test('role cards open next to the login form from the menu and stack below it on phones', async ({ page }) => {
    // The local HTTP fixture is outside the permitted HTTPS hosts. Supply only the
    // test accounts at the HTML boundary, without enabling demo access on other hosts.
    const roles = ['admin', 'candidate', 'employer'];
    const accounts = Object.fromEntries(roles.map(role => [role, {
        email: role + '@preview.invalid', password: 'synthetic-' + role,
    }]));
    await page.route(/\/(about|login)(\?.*)?$/, async route => {
        if (route.request().resourceType() !== 'document') return route.continue();
        const response = await route.fetch();
        const html = await response.text();
        expect(html).not.toContain('id="preview-sign-in"');
        const data = '<script id="preview-sign-in" type="application/json">' + JSON.stringify(accounts) + '</script>';
        await route.fulfill({ response, body: html.replace('</head>', data + '</head>') });
    });
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/about?lang=lt');
    await page.getByTestId('site-header').locator('a[href="/login"]').click();
    await expect(page).toHaveURL(/\/login(?:\?|$)/);
    const form = page.locator('[aria-labelledby="auth-title"]');
    const panel = page.getByTestId('demo-sign-in');
    await expect(form).toBeVisible();
    await expect(panel).toBeVisible();
    await expect(panel.getByTestId('preview-notice')).toBeVisible();
    const cards = panel.getByTestId('demo-account');
    await expect(cards).toHaveCount(3);
    await page.evaluate(() => document.fonts.ready);

    for (const width of [1440, 1024, 390, 320]) {
        await page.setViewportSize({ width, height: 844 });
        if (width === 390) {
            await page.reload();
            await expect(panel).toBeVisible();
        }
        const icon = await form.locator('.auth-panel-icon svg').boundingBox();
        const label = await form.locator('h1').boundingBox();
        expect(Math.abs(icon.y + icon.height / 2 - label.y - label.height / 2)).toBeLessThan(1);
        const left = await form.boundingBox();
        const right = await panel.boundingBox();
        if (width >= 1024) {
            expect(right.x).toBeGreaterThan(left.x + left.width);
            expect(Math.abs(right.y - left.y)).toBeLessThan(1);
        } else {
            expect(right.y).toBeGreaterThan(left.y + left.height);
            expect(Math.abs(right.x - left.x)).toBeLessThan(1);
        }
        expect(await horizontalOverflow(page)).toBeLessThanOrEqual(1);
    }

    for (const role of roles) {
        const card = panel.locator('[data-account-role="' + role + '"]');
        const button = card.getByRole('button');
        await expect(button.locator('svg')).toBeVisible();
        await button.press('Enter');
        await expect(card).toHaveAttribute('data-selected', 'true');
        await expect(panel.locator('[data-selected]')).toHaveCount(1);
        await expect(page.locator('#email')).toBeFocused();
        await expect(page.locator('#email')).toHaveValue(accounts[role].email);
        await expect(page.locator('#password')).toHaveValue(accounts[role].password);
        await expect(page).toHaveURL(/\/login(?:\?|$)/);
    }
});
