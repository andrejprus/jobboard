import { expect, test } from '@playwright/test';
import { openInterfaceLanguages } from './helpers';
import { matchesPage, pageAddress } from './page-address';

async function selectedBackground(option) {
    await expect.poll(() => option.evaluate((element) => {
        const probe = document.createElement('span');
        probe.style.backgroundColor = 'var(--ui-color-selected-bg)';
        element.append(probe);
        const selected = getComputedStyle(probe).backgroundColor;
        probe.remove();
        return getComputedStyle(element).backgroundColor === selected;
    })).toBe(true);
}

test('the header opens on active Lithuanian and preserves keyboard and footer focus behavior', async ({ page }) => {
    await page.goto('/jobs?lang=lt');
    const header = page.getByTestId('site-header').getByTestId('interface-language');
    await expect(header).toHaveAttribute('data-locale', 'lt');
    const menu = await openInterfaceLanguages(header);
    const lithuanian = menu.getByRole('menuitemradio', { name: 'Lietuvių', exact: true });
    const english = menu.getByRole('menuitemradio', { name: 'English', exact: true });

    await expect(lithuanian).toHaveAttribute('aria-checked', 'true');
    await expect(lithuanian.locator('svg')).toBeVisible();
    await expect(lithuanian).toBeFocused();
    await selectedBackground(lithuanian);
    await expect(english).toHaveAttribute('aria-checked', 'false');
    await expect(english).toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');

    await page.keyboard.press('ArrowDown');
    await expect(lithuanian).not.toBeFocused();
    await selectedBackground(lithuanian);
    await page.keyboard.press('Escape');
    await expect(header).toBeFocused();
    await header.press('ArrowDown');
    await expect(english).toBeFocused();
    await expect(english).toHaveCSS('background-color', 'rgba(0, 0, 0, 0)');
    await selectedBackground(lithuanian);
    await page.keyboard.press('Escape');

    const footer = page.getByTestId('footer-language');
    const footerMenu = await openInterfaceLanguages(footer);
    await expect(footerMenu.getByRole('menuitemradio', { name: 'English', exact: true })).toBeFocused();
    await selectedBackground(footerMenu.getByRole('menuitemradio', { name: 'Lietuvių', exact: true }));
    await page.keyboard.press('Escape');
    await expect(footer).toBeFocused();
});

test('the selected language remains visible when the header opens on a short screen', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 360 });
    await page.goto('/jobs?lang=lt');
    const trigger = page.getByTestId('interface-language');
    await expect(trigger).toHaveAttribute('data-locale', 'lt');
    const menu = await openInterfaceLanguages(trigger);
    const finalLanguage = menu.getByRole('menuitemradio').last();
    const code = await finalLanguage.getAttribute('data-locale');
    expect(code).not.toBe('lt');
    await page.keyboard.press('End');
    await expect(finalLanguage).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(trigger).toHaveAttribute('data-locale', code);
    await expect(page.locator('html')).toHaveAttribute('lang', code);
    await expect(trigger).toBeFocused();

    await trigger.press('Enter');
    await expect(finalLanguage).toBeFocused();
    await expect(finalLanguage).toHaveAttribute('aria-checked', 'true');
    await selectedBackground(finalLanguage);
    await expect.poll(() => menu.evaluate((panel) => {
        const selected = panel.querySelector('[aria-checked="true"]').getBoundingClientRect();
        const top = panel.getBoundingClientRect().top + panel.clientTop;
        return panel.scrollTop > 0 && selected.top >= top - 1 && selected.bottom <= top + panel.clientHeight + 1;
    })).toBe(true);
    await page.keyboard.press('Escape');
    await expect(trigger).toBeFocused();
});

test('header language button has a visible label and preserves region filters', async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 812 });
    await page.goto('/jobs?country_code=LT&region_id=39&lang=lt');
    const trigger = page.getByTestId('interface-language');
    await expect(trigger).toHaveAttribute('data-locale', 'lt');
    await expect(trigger).toHaveAccessibleName(/Lietuvių/i);
    await expect(trigger.locator('.ui-country-flag')).toBeVisible();
    await expect(trigger.locator('.ui-country-flag')).toHaveAttribute('src', /\/lt\.svg$/);
    await expect(trigger.locator('svg')).toBeVisible();
    await page.setViewportSize({ width: 1280, height: 820 });
    await expect(trigger.locator('[lang=lt]')).toBeVisible();
    const menu = await openInterfaceLanguages(trigger);
    await menu.locator('[data-locale=ru]').click();
    await expect(page.locator('html')).toHaveAttribute('lang', 'ru');
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('lang') === 'ru'));
    const query = pageAddress(page.url()).searchParams;
    expect(query.get('country_code')).toBe('LT');
    expect(query.get('region_id')).toBe('39');
    await page.reload();
    await expect(trigger).toHaveAttribute('data-locale', 'ru');
});
