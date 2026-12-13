import { expect, test } from '@playwright/test';
import { chooseCountry, horizontalOverflow } from './helpers';

test.use({ serviceWorkers: 'block' });

// Keep the native mouse button held while simulating a device which announces
// pointerup before synthesizing click. The browser still hit-tests the real release.
async function delayedClick(page, button, hint) {
    await expect(hint).toBeVisible();
    await button.scrollIntoViewIfNeeded();
    const box = await button.boundingBox();
    await page.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
    await button.evaluate(element => {
        element.addEventListener('pointerdown', event => {
            const release = new PointerEvent('pointerup', {
                bubbles: true, isPrimary: true, pointerId: event.pointerId, pointerType: event.pointerType,
            });
            requestAnimationFrame(() => element.dispatchEvent(release));
        }, { once: true });
    });
    await page.mouse.down();
    await page.evaluate(() => new Promise(resolve => setTimeout(resolve, 350)));
    await expect(hint).toBeVisible();
    expect((await button.boundingBox()).y).toBeCloseTo(box.y, 0);
    await page.mouse.up();
}

test('one delayed mouse click signs in and further activation is blocked while the request is pending', async ({ page }) => {
    await page.goto('/login?lang=en');
    const submit = page.getByTestId('login-submit');
    const password = page.locator('#password');
    await page.locator('#email').fill('employer@example.com');
    await password.fill('password');
    let release;
    const pending = new Promise(resolve => { release = resolve; });
    let attempts = 0;
    await page.route('**/api/v1/auth/login', async route => {
        attempts++;
        await pending;
        await route.continue();
    });
    try {
        await delayedClick(page, submit, page.locator('#password-hint'));
        await expect.poll(() => attempts).toBe(1);
        await expect(submit).toBeDisabled();
        await expect(submit).toHaveAttribute('aria-busy', 'true');
        await expect(submit.locator('.ui-spinner')).toBeVisible();
        const held = await submit.boundingBox();
        await page.mouse.dblclick(held.x + held.width / 2, held.y + held.height / 2);
        await submit.evaluate(button => button.form.requestSubmit());
        await password.press('Enter');
    } finally {
        release();
    }
    await expect(page).not.toHaveURL(/\/login/);
    expect(attempts).toBe(1);
});

test('keyboard submit focuses invalid input and retries once after a rejected login', async ({ page }) => {
    await page.goto('/login?lang=en');
    const submit = page.getByTestId('login-submit');
    const email = page.locator('#email');
    const password = page.locator('#password');
    await submit.press('Enter');
    await expect(email).toBeFocused();
    await expect(email).toHaveAttribute('aria-invalid', 'true');
    await email.fill('employer@example.com');
    await password.fill('password');
    await expect(email).not.toHaveAttribute('aria-invalid', 'true');
    await page.route('**/api/v1/auth/login', route => route.fulfill({ status: 422, json: {
        message: 'Invalid credentials', errors: { email: ['Invalid credentials'] },
    } }), { times: 1 });
    await password.press('Enter');
    await expect(page.locator('#email-error')).toContainText('Invalid credentials');
    await expect(submit).toBeEnabled();
    await submit.press('Enter');
    await expect(page).not.toHaveURL(/\/login/);
});

test.describe('phone registration', () => {
    test.use({ hasTouch: true, viewport: { width: 390, height: 844 } });

    test('a single tap submits registration while the confirmation field has focus', async ({ page }) => {
        await page.goto('/register/candidate?lang=en');
        await page.locator('#first_name').fill('Aistė');
        await page.locator('#last_name').fill('Jonaitė');
        await page.locator('#email').fill('first-tap-' + Date.now() + '@example.test');
        await chooseCountry(page, 'Your country', 'Lithuania');
        await page.getByLabel('Preferred language').selectOption('en');
        const password = 'Candidate browser verification fixture';
        await page.locator('#password').fill(password);
        await page.locator('#terms_accepted').check();
        await page.locator('#password_confirmation').fill(password);
        await expect(page.locator('#password_confirmation-hint')).toBeVisible();
        expect(await horizontalOverflow(page)).toBe(0);
        const submit = page.getByRole('button', { name: /create account/i });
        const isRegistration = request => request.method() === 'POST'
            && new URL(request.url()).pathname === '/api/v1/auth/register/candidate';
        let attempts = 0;
        page.on('request', request => { if (isRegistration(request)) attempts++; });
        const registration = page.waitForResponse(response => isRegistration(response.request()));
        await submit.tap();
        expect((await registration).status()).toBe(201);
        await expect(page).toHaveURL(/\/email\/verify/);
        expect(attempts).toBe(1);
    });
});
