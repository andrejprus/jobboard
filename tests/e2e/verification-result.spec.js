import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { horizontalOverflow, signIn } from './helpers';

async function auditSettledPage(page, selector) {
    await page.evaluate(async () => {
        await document.fonts.ready;
        await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
        const transitions = document.getAnimations().filter(effect => Number.isFinite(effect.effect?.getTiming().iterations));
        await Promise.allSettled(transitions.map(animation => animation.finished));
    });
    const audit = await new AxeBuilder({ page }).include(selector).withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa']).analyze();
    expect(audit.violations).toEqual([]);
}

test('verified visitors have one action and never have to re-enter an address', async ({ page }) => {
    await page.goto('/email/verified?verified=true');
    await expect(page.getByRole('link', { name: 'Sign in' }).last()).toBeVisible();
    await expect(page.locator('.auth-result')).toHaveCount(0);
    await signIn(page, 'seeker', '/email/verified');
    const card = page.locator('.auth-result');
    await expect(card.getByRole('heading', { name: 'Email verified' })).toBeVisible();
    const response = await page.reload();
    expect(response.headers()['referrer-policy']).toBe('no-referrer');
    await expect(card.getByRole('heading', { name: 'Email verified' })).toBeVisible();
    await expect(card.locator('form, input, textarea, select')).toHaveCount(0);
    await expect(card.locator('a, button')).toHaveCount(1);
    const action = card.getByRole('link', { name: 'Continue' });
    await expect(action).toHaveAttribute('href', '/candidate/onboarding');
    await expect(card).not.toContainText('@');
    for (const width of [1440, 390, 320]) {
        await page.setViewportSize({ width, height: 844 });
        expect(await horizontalOverflow(page)).toBe(0);
        await expect(action).toBeInViewport();
        await expect(action).toHaveCSS('white-space', 'nowrap');
        expect(await action.evaluate(el => el.scrollWidth <= el.clientWidth)).toBe(true);
    }
    await auditSettledPage(page, '.auth-result');
    await action.press('Enter');
    await expect(page).toHaveURL(/\/candidate\/onboarding/);
});

test('security settings are usable on wide and small screens before setup', async ({ page }) => {
    await signIn(page, 'employer', '/account/security');
    const form = page.locator('main');
    await expect(form.locator('#password')).toBeVisible();
    for (const width of [1440, 390, 320]) {
        await page.setViewportSize({ width, height: 844 });
        expect(await horizontalOverflow(page)).toBe(0);
    }
    await auditSettledPage(page, 'main');
    await form.getByRole('link', { name: 'Browser sessions' }).press('Enter');
    await expect(page).toHaveURL(/\/account\/sessions/);
});
