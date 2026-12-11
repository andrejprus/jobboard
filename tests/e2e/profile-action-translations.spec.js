import { expect, test } from '@playwright/test';
import { selectInterfaceLanguage, signIn } from './helpers';

// Independently reviewed labels also catch mistranslations shared by the API and bundled catalog.
const labels = {
    en: 'Edit profile', de: 'Profil bearbeiten', es: 'Editar perfil', et: 'Muuda profiili',
    fr: 'Modifier le profil', it: 'Modifica profilo', lt: 'Redaguoti profilį', lv: 'Rediģēt profilu',
    pl: 'Edytuj profil', pt: 'Editar perfil', ru: 'Редактировать профиль', uk: 'Редагувати профіль',
};

test('changing the language translates the profile action in the dashboard and the profile editor', async ({ page }) => {
    await signIn(page, 'seeker', '/candidate');
    const registry = await page.request.get('/api/v1/public/languages');
    expect(registry.ok()).toBe(true);
    const { data: languages } = await registry.json();
    expect(languages.map(({ code }) => code).sort()).toEqual(Object.keys(labels).sort());
    const main = page.getByRole('main');
    for (const { code } of languages) {
        const name = labels[code];
        await selectInterfaceLanguage(page.getByTestId('interface-language'), code);
        await expect(page.locator('html')).toHaveAttribute('lang', code);
        await main.getByRole('link', { name, exact: true }).click();
        await main.getByRole('button', { name, exact: true }).click();
        await expect(page.locator('#candidate-profile-first_name')).toBeFocused();
        await page.goto('/candidate');
    }
});
