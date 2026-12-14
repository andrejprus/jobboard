import { expect, test } from '@playwright/test';
import { signIn, horizontalOverflow, selectInterfaceLanguage } from './helpers';
import { matchesPage, pageAddress } from './page-address';

test('public page content and the changelog panels line up with the header', async ({ page }) => {
    await verifyPublicLayout(page, true);
});

test.describe('first HTML', () => {
    test.use({ javaScriptEnabled: false });
    test('dated entries align local icons with their first line before Vue starts', async ({ page }) => {
        for (const date of ['2026-12-14', '2026-12-13']) {
            await page.goto('/changelog?date=' + date);
            const main = page.getByRole('main');
            await expect(main.locator('time')).toHaveAttribute('datetime', date);
            const entries = main.locator('li.changelog-line');
            await expect(entries.first()).toBeVisible();
            for (const width of [320, 768, 1440]) {
                await page.setViewportSize({ width, height: 900 });
                const aligned = await entries.evaluateAll(rows => rows.every(entry => {
                    const svg = entry.querySelector('svg');
                    if (!svg?.firstElementChild) return false;
                    const icon = svg.getBoundingClientRect();
                    const label = entry.lastElementChild;
                    const center = label.getBoundingClientRect().top + parseFloat(getComputedStyle(label).lineHeight) / 2;
                    return Math.abs(icon.top + icon.height / 2 - center) < 1;
                }));
                expect(aligned).toBe(true);
                expect(await horizontalOverflow(page)).toBe(0);
            }
        }
    });
    test('public pages align with the header before Vue starts', async ({ page }) => {
        await verifyPublicLayout(page, false);
    });
});

async function verifyPublicLayout(page, interactive) {
    for (const width of [1600, 390]) {
        await page.setViewportSize({ width, height: 900 });
        for (const route of ['/changelog', '/jobs', '/about', '/contact']) {
            await page.goto(route);
            // The first response already has an accessible heading and menu.
            if (interactive) await expect(page.getByTestId('site-header')).toBeVisible();
            await expect(page.getByRole('navigation', { name: 'Global' })).toBeVisible();
            await expect(page.getByRole('main').getByRole('heading', { level: 1 })).toBeVisible();

            const layout = await page.evaluate((interactive) => {
                const edges = (element, padded = false) => {
                    const box = element.getBoundingClientRect();
                    const styles = getComputedStyle(element);
                    return padded
                        ? [box.left + parseFloat(styles.paddingLeft), box.right - parseFloat(styles.paddingRight)]
                        : [box.left, box.right];
                };
                const header = edges(document.querySelector('.public-navigation'), true);
                const content = edges(document.querySelector(interactive ? 'main > .ui-container' : 'main.ui-container'), true);
                const changelog = document.querySelector('[data-changelog][role="region"]');
                const panels = changelog ? [...changelog.querySelectorAll('form, .changelog-results')] : [];
                const footer = edges(document.querySelector(interactive ? 'footer > .ui-container' : 'footer.ui-container'), true);

                return { header, content, footer, panels: panels.map((panel) => edges(panel)),
                    overflow: document.documentElement.scrollWidth > document.documentElement.clientWidth };
            }, interactive);

            for (const edges of [layout.content, layout.footer, ...layout.panels]) {
                expect(edges[0]).toBeCloseTo(layout.header[0], 0);
                expect(edges[1]).toBeCloseTo(layout.header[1], 0);
            }
            if (interactive && route === '/changelog') expect(layout.panels).toHaveLength(2);
            expect(layout.overflow).toBe(false);
        }
    }
}

test('the public footer opens the Lithuanian change history without switching the site language', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto('/');

    const footer = page.getByRole('contentinfo');
    const language = footer.getByTestId('footer-language');
    await expect(language).toHaveAttribute('data-locale', 'en');

    const link = footer.getByRole('link', { name: 'Pakeitimų istorija' });
    await expect(link).toHaveAttribute('lang', 'lt');
    await link.focus();
    await page.keyboard.press('Enter');
    await expect(page).toHaveURL('/changelog');

    const history = page.getByRole('region', { name: 'Pakeitimų istorija' });
    await expect(history).toHaveAttribute('lang', 'lt');
    await expect(history.getByRole('heading', { level: 1 })).toHaveText('Pakeitimų istorija');
    const dates = history.locator('time');
    await expect(dates.last()).toHaveAttribute('datetime', '2026-12-09');
    await expect(dates.last()).toHaveText('2026-12-09');
    const chronology = await dates.evaluateAll((items) => items.map((item) => item.dateTime));
    expect(chronology).toEqual([...new Set(chronology)].sort().reverse());

    const current = history.getByRole('region', { name: '2026-12-13', exact: true });
    await expect(current.getByText('Papildėme pakeitimų žurnalą.', { exact: false })).toBeVisible();
    await expect(current.getByText('Profilio viršelio įkėlimo', { exact: false })).toBeVisible();
    const release = history.getByRole('region', { name: '2026-12-12', exact: true });
    await expect(release.getByText('Neprisijungus viršutinėje eilutėje', { exact: false })).toBeVisible();
    await expect(release.getByText('Paskelbėme naujausius svetainės pakeitimus', { exact: false })).toBeVisible();
    const recent = history.getByRole('region', { name: '2026-12-10', exact: true });
    const initial = history.getByRole('region', { name: '2026-12-09', exact: true });
    await expect(recent.getByRole('heading', { level: 3 })).toHaveText([
        'Svetainė ir paieška', 'Paskyra ir svetainės naudojimas', 'Darbo ieškantiems',
        'Darbdaviams', 'Administratoriams', 'Kalbos ir vertimai', 'Svetainės priežiūra',
    ]);
    await expect(initial.getByRole('heading', { name: 'Kalbos ir vertimai' })).toHaveCount(0);
    await expect(initial.getByText(/^Sukurta pirmoji „Portal Fixture“ versija\./)).toBeVisible();
    await expect(recent.getByText(/paskirti vertėjus/)).toBeVisible();
    await expect(recent.getByText(/Kiekvienos dienos pakeitimai suskirstyti pagal sritis/)).toBeVisible();
    await expect(recent.getByText(/Peržiūrėta visa pakeitimų istorija/)).toBeVisible();
    await expect(page.locator('html')).toHaveAttribute('lang', 'en');
    await expect(link).toHaveAttribute('aria-current', 'page');

    for (const locale of ['lt', 'de']) {
        await selectInterfaceLanguage(language, locale);
        await expect(page.locator('html')).toHaveAttribute('lang', locale);
        await expect(history.getByRole('heading', { level: 1 })).toHaveText('Pakeitimų istorija');
        await expect(link).toHaveAttribute('lang', 'lt');
    }

    const response = await page.reload();
    expect(response?.ok()).toBe(true);
    await expect(history.getByRole('heading', { level: 1 })).toBeVisible();
    await expect(page.locator('html')).toHaveAttribute('lang', 'de');
    expect(await horizontalOverflow(page)).toBe(0);
});

test('administrators can read the change history from the public site', async ({ page }) => {
    await signIn(page, 'admin');
    await expect(page).toHaveURL(/\/admin(?:\/|$)/);
    await page.getByTestId('back-to-site').click();
    await page.getByRole('contentinfo').getByRole('link', { name: 'Pakeitimų istorija' }).click();
    await expect(page).toHaveURL('/changelog');
    await expect(page.getByRole('heading', { name: 'Administratoriams' }).first()).toBeVisible();
});

test('finds a Lithuanian update with combined filters and restores a shared address', async ({ page }) => {
    await page.setViewportSize({ width: 320, height: 800 });
    await page.goto('/changelog');

    const journal = page.getByRole('region', { name: 'Pakeitimų istorija', exact: true });
    const filters = journal.getByRole('form', { name: 'Pakeitimų paieška' });
    const search = filters.getByRole('searchbox', { name: 'Paieškos žodžiai' });
    await filters.getByLabel('Sritis').selectOption({ label: 'Darbo ieškantiems' });
    await filters.getByLabel('Data').selectOption('2026-12-10');
    await search.fill('PERSKAITYTUS PRANESIMUS');
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('q') === 'PERSKAITYTUS PRANESIMUS'));

    const matches = journal.getByRole('region', { name: '2026-12-10', exact: true });
    await expect(matches.getByRole('heading', { level: 3 })).toHaveText('Darbo ieškantiems');
    const date = filters.getByLabel('Data', { exact: true });
    await expect(filters.locator('[data-input-action="select_date"]')).toBeVisible();
    for (const action of await filters.getByRole('button').all()) {
        const control = await action.getAttribute('data-input-action') === 'select_date' ? date : search;
        const bounds = await control.boundingBox();
        const button = await action.boundingBox();
        expect(Math.abs(button.y + button.height / 2 - bounds.y - bounds.height / 2)).toBeLessThan(3);
    }
    await expect(matches.getByText(/^Pranešimų sąraše/)).toBeVisible();
    await expect(journal.locator('time')).toHaveCount(1);
    await expect(journal.getByRole('status')).toHaveText('Rastas 1 įrašas.');
    expect(Object.fromEntries(pageAddress(page.url()).searchParams)).toEqual({
        q: 'PERSKAITYTUS PRANESIMUS', section: 'jobSeekers', date: '2026-12-10',
    });

    const response = await page.reload();
    expect(response?.ok()).toBe(true);
    await expect(search).toHaveValue('PERSKAITYTUS PRANESIMUS');
    await expect(filters.getByLabel('Sritis')).toHaveValue('jobSeekers');
    await expect(filters.getByLabel('Data')).toHaveValue('2026-12-10');
    await expect(matches.getByText(/^Pranešimų sąraše/)).toBeVisible();

    await search.fill('žodis-be-rezultatų');
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('q') === 'žodis-be-rezultatų'));
    await expect(journal.getByRole('status')).toHaveText('Pakeitimų nerasta.');
    await expect(journal.locator('time')).toHaveCount(0);

    await page.goBack();
    await expect(search).toHaveValue('PERSKAITYTUS PRANESIMUS');
    await expect(matches.getByText(/^Pranešimų sąraše/)).toBeVisible();

    await filters.getByRole('button', { name: 'Išvalyti filtrus' }).click();
    await expect(page).toHaveURL('/changelog');
    await expect(search).toHaveValue('');
    await expect(search).toBeFocused();
    await expect(journal.locator('time[datetime="2026-12-09"]')).toBeVisible();
    expect(await horizontalOverflow(page)).toBe(0);

    await page.goto('/changelog?date=invalid&section=unknown&q=one&q=two');
    await expect(search).toHaveValue('');
    await expect(filters.getByLabel('Sritis')).toHaveValue('');
    await expect(filters.getByLabel('Data')).toHaveValue('');
    await expect(journal.locator('time[datetime="2026-12-09"]')).toBeVisible();
});

test('publishes the Tabler update and changelog note in Lithuanian', async ({ page }) => {
    await page.goto('/changelog');
    await expect(page.getByText('Svetainės meniu, formose ir darbo aplinkose naudojamos vienodos piktogramos.', { exact: false })).toBeVisible();
    await expect(page.getByText('Pakeitimų žurnale aprašyta, kur atnaujintos piktogramos ir kaip išvalyti laukus.', { exact: false })).toBeVisible();
});

test('publishes the official avatar collection update in the Lithuanian changelog', async ({ page }) => {
    await page.goto('/changelog');
    await expect(page.getByText('Medijos kataloge yra 510 „Tabler“ portretų.', { exact: false })).toBeVisible();
});

test('all journal sections separate headings, illustrated entries and neighboring topics', async ({ page }) => {
    await page.goto('/changelog');
    const history = page.getByRole('region', { name: 'Pakeitimų istorija' });
    await expect(history.getByRole('heading', { name: 'Svetainė ir paieška' }).first()).toBeVisible();

    // The local Lucide catalogue loads on demand after the headings are visible.
    await expect(history.locator('h3:not(:has(svg)), h3 + ul > li:not(:has(svg))')).toHaveCount(0);
    for (const width of [320, 1440]) {
        await page.setViewportSize({ width, height: 900 });
        const layout = await history.locator('h3').evaluateAll((headings) => {
            const gap = (above, below) => below.getBoundingClientRect().top - above.getBoundingClientRect().bottom;
            return headings.map((heading) => {
                const entries = [...heading.nextElementSibling.children];
                const previous = heading.parentElement.previousElementSibling;
                return {
                    illustrated: [heading, ...entries].every((item) => item.querySelector('svg[aria-hidden="true"]')),
                    offsets: entries.map((entry) => {
                        const glyph = entry.querySelector('svg').getBoundingClientRect();
                        const label = entry.lastElementChild.getBoundingClientRect();
                        const firstLine = parseFloat(getComputedStyle(entry.lastElementChild).lineHeight);
                        return Math.abs(glyph.top + glyph.height / 2 - label.top - firstLine / 2);
                    }),
                    headingGap: gap(heading, entries[0]),
                    entryGaps: entries.slice(1).map((entry, i) => gap(entries[i], entry)),
                    groupGap: previous ? gap(previous, heading) : null,
                };
            });
        });
        expect(layout.length).toBeGreaterThan(0);
        for (const group of layout) {
            expect(group.illustrated).toBe(true);
            expect(Math.max(...group.offsets)).toBeLessThan(1);
            expect(group.headingGap).toBeGreaterThanOrEqual(12);
            for (const distance of group.entryGaps) expect(distance).toBeGreaterThanOrEqual(12);
            if (group.groupGap !== null) expect(group.groupGap).toBeGreaterThanOrEqual(24);
        }
        expect(await horizontalOverflow(page)).toBe(0);
    }
});

test('the tabs keep web updates and Android releases separate through filters, reload and history', async ({ page }) => {
    await page.goto('/changelog?lang=de');
    const history = page.locator('[data-changelog]');
    const tabs = history.getByRole('tab');
    await expect(tabs).toHaveText(['Svetainė', 'Mobilioji programėlė']);
    await expect(tabs.first()).toHaveAttribute('aria-selected', 'true');
    await expect(history.getByText('Puslapyje „Darbas Europoje“', { exact: false })).toBeVisible();
    const update = history.getByText('Atnaujinkite „Android“ programėlę į 1.4', { exact: false });
    await expect(update).toHaveCount(0);
    await expect(history.locator('.changelog-topic h3').first()).toBeVisible();
    await tabs.first().press('ArrowRight');
    await expect(tabs.last()).toBeFocused();
    await expect(tabs.last()).toHaveAttribute('aria-selected', 'true');
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('tab') === 'mobile' && searchParams.get('lang') === 'de'));
    await expect(history.getByText('Puslapyje „Darbas Europoje“', { exact: false })).toHaveCount(0);
    await expect(update).toBeVisible();
    await expect(history.locator('.changelog-topic h3')).toHaveCount(0);
    await expect(history.getByText('„Android“ programėlė', { exact: true })).toHaveCount(0);
    await history.getByLabel('Data', { exact: true }).selectOption('2026-12-13');
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('date') === '2026-12-13'));
    await page.reload();
    await expect(history.locator('time')).toHaveAttribute('datetime', '2026-12-13');
    await expect(update).toHaveCount(0);
    await history.getByRole('button', { name: 'Išvalyti filtrus' }).click();
    await expect(update).toBeVisible();
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('tab') === 'mobile' && !searchParams.has('date')));
    await tabs.first().click();
    await expect(update).toHaveCount(0);
    await page.goBack();
    await expect(update).toBeVisible();
    for (const width of [320, 768, 1440]) {
        await page.setViewportSize({ width, height: 900 });
        expect(await horizontalOverflow(page)).toBe(0);
    }
});

test('category sidebar filters all days and reflects date and search counts', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/changelog?date=2026-12-14');
    const sidebar = page.getByRole('complementary', { name: 'Sritis' });
    const section = sidebar.getByRole('button', { name: /Svetainės priežiūra/ });
    await section.click();
    await expect(section).toHaveAttribute('aria-pressed', 'true');
    await expect(page).toHaveURL(matchesPage(({ searchParams }) => searchParams.get('section') === 'maintenance'));
    const entries = page.locator('.changelog-entries li');
    await expect(section.locator('.ui-badge')).toHaveText(String(await entries.count()));
    await expect(page.locator('.changelog-topic h3')).toHaveText(['Svetainės priežiūra']);
    await page.getByRole('searchbox').fill('Puslapyje „Darbas Europoje“');
    await expect(section.locator('.ui-badge')).toHaveText('0');
    await sidebar.getByRole('button', { name: /Visos sritys/ }).click();
    await expect(entries).toHaveCount(1);
    await page.setViewportSize({ width: 390, height: 900 });
    await expect(sidebar).toBeHidden();
    await expect(page.getByLabel('Sritis', { exact: true }).filter({ visible: true })).toHaveValue('');
});

test('switches tabs and categories with motion preferences and returns to the latest entries', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.emulateMedia({ reducedMotion: 'no-preference' });
    await page.goto('/changelog');
    const history = page.locator('[data-changelog]');
    const tabs = history.getByRole('tab');
    await tabs.last().click();
    await expect(history.getByRole('tabpanel')).toHaveCSS('animation-name', 'ui-panel-arrival');
    await tabs.first().click();
    const sidebar = history.getByRole('complementary', { name: 'Sritis' });
    await expect(sidebar).toBeVisible();
    await page.evaluate(() => window.scrollTo(0, 1400));
    await sidebar.getByRole('button', { name: /Svetainės priežiūra/ }).click();
    await expect.poll(() => page.evaluate(() => window.scrollY)).toBe(0);
    await expect(history.locator('.ui-fade-in')).toHaveCSS('animation-name', 'ui-panel-arrival');
    await expect(history.locator('time').first()).toHaveAttribute('datetime', '2026-12-14');
    await page.emulateMedia({ reducedMotion: 'reduce' });
    await page.evaluate(() => window.scrollTo(0, 1200));
    await sidebar.getByRole('button', { name: /Visos sritys/ }).click();
    await expect.poll(() => page.evaluate(() => window.scrollY)).toBe(0);
    await expect(history.locator('.ui-fade-in')).toHaveCSS('animation-name', 'none');
    await tabs.last().click();
    await expect(history.getByRole('tabpanel')).toHaveCSS('animation-name', 'none');
});
