import { readFileSync } from 'node:fs';
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';
import { horizontalOverflow } from './helpers';

const lt = JSON.parse(readFileSync(new URL('../../resources/js/localization/locales/lt.json', import.meta.url), 'utf8'));
const wcag = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa'];

async function expectAligned(icon, content) {
    await expect(icon).toBeVisible();
    await expect(icon).toHaveAttribute('aria-hidden', 'true');
    await expect(content).toBeVisible();
    const [glyph, box] = await Promise.all([icon.boundingBox(), content.boundingBox()]);
    expect(glyph.x + glyph.width, String(content)).toBeLessThanOrEqual(box.x + 1);
    const center = rect => rect.y + rect.height / 2;
    expect(Math.abs(center(glyph) - center(box)), String(content)).toBeLessThanOrEqual(1);
}

async function expectField(form, name, label) {
    const field = form.locator(`.form-field[data-form-field="${name}"]`);
    const input = field.locator(`input[name="${name}"]`);
    await expect(input).toHaveAccessibleName(label);
    await expect(field.locator('label')).toContainText(label);
    await expectAligned(field.locator('.form-input-layout .form-affix svg'), input);
    return input;
}

async function expectKeyboardFocus(input) {
    await input.focus();
    await input.press('Tab');
    await expect(input).not.toBeFocused();
    await input.page().keyboard.press('Shift+Tab');
    await expect(input).toBeFocused();
    const surface = input.locator('..');
    await expect(surface).toHaveClass(/form-input-layout/u);
    await expect(surface).toHaveCSS('outline-style', 'solid');
    await expect(surface).not.toHaveCSS('outline-width', '0px');
}

async function expectFieldError(input, error) {
    await expect(input).toHaveAttribute('aria-invalid', 'true');
    await expect(error).toBeVisible();
    await expect(error).not.toHaveClass(/sr-only/u);
    await expect(error).toHaveText(/\S/u);
    const id = await error.getAttribute('id');
    await expect(input).toHaveAttribute('aria-errormessage', id);
    expect((await input.getAttribute('aria-describedby')).split(/\s+/u)).toContain(id);
    await expectAligned(error.locator('svg'), error.locator('p, ul'));
}

async function expectUsable(page, selector) {
    const panel = page.locator(selector);
    const overflow = await panel.locator('.form-field, .form-input-layout, .form-error, .auth-panel-title, button[type="submit"]')
        .evaluateAll(items => items.filter(el => el.scrollWidth > el.clientWidth + 1)
            .map(el => el.dataset.formField || el.id || el.className));
    expect(overflow).toEqual([]);
    expect(await horizontalOverflow(page)).toBeLessThanOrEqual(1);
    const { violations } = await new AxeBuilder({ page }).include(selector).withTags(wcag).analyze();
    expect(violations.map(({ id, nodes }) => ({ id, targets: nodes.map(({ target }) => target) }))).toEqual([]);
}

async function expectRegistrationLayout(form, panel, role, width) {
    const groups = ['auth.registration.accountDetails', 'auth.registration.securityAndTerms'];
    if (role === 'employer') groups.splice(1, 0, 'auth.companyDetails');
    for (const key of groups) {
        await expect(form.getByRole('group', { name: lt[key], exact: true })).toBeVisible();
    }
    const details = panel.page().locator('main .registration-details');
    await expect(details.getByRole('heading', { name: lt['auth.registration.next'] })).toBeVisible();
    const [card, guide] = await Promise.all([panel.boundingBox(), details.boundingBox()]);
    if (width >= 1024) {
        expect(guide.x).toBeGreaterThan(card.x + card.width);
        expect(Math.abs(card.y - guide.y)).toBeLessThanOrEqual(1);
    } else {
        expect(guide.y).toBeGreaterThan(card.y + card.height);
    }
}

for (const width of [320, 768, 1440]) {
    test.describe(`Shared forms at ${width}px`, () => {
        test.use({ viewport: { width, height: 900 } });

        for (const role of ['candidate', 'employer', 'login']) {
            const path = role === 'login' ? '/login' : `/register/${role}`;
            test(`${path} keeps labels, focus, live errors and icons aligned`, async ({ page }) => {
                await page.goto(`${path}?lang=lt`);
                const panel = page.locator('main .auth-panel');
                const form = panel.locator('form');
                const title = panel.locator('.auth-panel-title');
                await expect(form.locator('button[type="submit"]')).toBeEnabled();
                await page.evaluate(() => document.fonts.ready);
                const appName = await page.locator('meta[name="application-name"]').getAttribute('content');
                const text = key => lt[key].replaceAll('{appName}', appName);
                const heading = title.getByRole('heading', { level: 1 });
                await expect(heading).toHaveText(text(role === 'login' ? 'auth.signInTitle' : `auth.${role}Title`));
                await expectAligned(title.locator('svg'), heading);

                if (role !== 'login') {
                    await expectRegistrationLayout(form, panel, role, width);
                    await expectField(form, 'first_name', text('common.firstName'));
                    await expectField(form, 'last_name', text('common.lastName'));
                    await expectField(form, 'password_confirmation', text('auth.confirmPassword'));
                    if (role === 'employer') {
                        const company = await expectField(form, 'company_name', text('auth.companyName'));
                        await expect(company).toHaveJSProperty('required', true);
                    } else {
                        await expect(form.locator('[name="company_name"]')).toHaveCount(0);
                    }
                    const terms = form.getByRole('checkbox', { name: text('auth.terms') });
                    await expect(terms).toHaveJSProperty('required', true);
                    await terms.press('Space');
                    await expect(terms).toBeChecked();
                    await expect(form.getByRole('checkbox', { name: text('auth.marketing') })).not.toBeChecked();
                    const marketing = form.locator('[data-form-field="marketing_consent"]');
                    await expectAligned(marketing.locator('svg'), marketing.locator('label > span'));
                }

                const password = await expectField(form, 'password', text('common.password'));
                await expect(password).toHaveAttribute('type', 'password');
                const email = await expectField(form, 'email', text('common.email'));
                await expectKeyboardFocus(email);
                await email.fill('incomplete');
                const error = form.locator('[data-form-field="email"] .form-error');
                await expectFieldError(email, error);
                await expect(error).toHaveText(text('components.validation.email'));
                await expectUsable(page, 'main .auth-panel');
                await email.fill('form-check@example.test');
                await expect(email).not.toHaveAttribute('aria-invalid', 'true');
                await expect(error).toHaveCount(0);
                await expect(email).toBeFocused();
            });
        }

        test('job search can recover from an invalid link using the keyboard', async ({ page }) => {
            await page.goto(`/jobs?lang=lt&q=${'x'.repeat(151)}`);
            const form = page.locator('main .job-search-bar');
            const error = form.locator('.form-error');
            await expect(error).toBeVisible();
            await page.evaluate(() => document.fonts.ready);
            const query = await expectField(form, 'q', lt['home.search.keyword']);
            await expectFieldError(query, error);
            await expectKeyboardFocus(query);
            await expectUsable(page, 'main .job-search-bar');
            await query.fill('Platform Engineer E2E');
            await query.press('Enter');
            await expect(error).toHaveCount(0);
            await expect(query).not.toHaveAttribute('aria-invalid', 'true');
            await expect(page.getByRole('heading', { name: 'Platform Engineer E2E', exact: true })).toBeVisible();
            await expect(query).toBeFocused();
            expect(await horizontalOverflow(page)).toBeLessThanOrEqual(1);
        });
    });
}
