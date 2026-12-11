import { expect, test } from '@playwright/test';
import { horizontalOverflow, sessionHeaders, signIn } from './helpers';

const aboutText = 'Kuriame darbo planavimo priemones ir padedame komandoms patogiau pasidalyti užduotimis. '.repeat(5).trim();
const productsText = 'Teikiame projektų planavimo, darbo grafikų ir komandos ataskaitų rengimo paslaugas.';

async function expectGap(heading, body) {
    await expect(heading).toBeVisible();
    await expect(body).toBeVisible();
    await expect.poll(async () => {
        const [headingBox, bodyBox] = await Promise.all([heading.boundingBox(), body.boundingBox()]);
        return headingBox && bodyBox ? bodyBox.y - headingBox.y - headingBox.height : 0;
    }).toBeGreaterThanOrEqual(11);
}

async function expectFullWidth(body, container = body.locator('..')) {
    const box = await body.boundingBox();
    const scope = await container.evaluate((element) => {
        const { paddingLeft, paddingRight } = getComputedStyle(element);
        const bounds = element.getBoundingClientRect();
        return {
            left: bounds.left + element.clientLeft + parseFloat(paddingLeft),
            width: element.clientWidth - parseFloat(paddingLeft) - parseFloat(paddingRight),
        };
    });
    expect(Math.abs(box.x - scope.left)).toBeLessThan(2);
    expect(Math.abs(box.width - scope.width)).toBeLessThan(2);
}

test('company narratives fill their sections on desktop, mobile and in the first HTML', async ({ browser, page, baseURL }) => {
    await signIn(page, 'employer', '/employer/company');
    const csrf = (await page.context().cookies()).find(({ name }) => name === 'XSRF-TOKEN');
    const saved = await page.request.patch('/api/v1/employer/company', {
        headers: { ...sessionHeaders(page), 'X-XSRF-TOKEN': decodeURIComponent(csrf.value) },
        data: {
            description: aboutText, products_services: productsText, profile_visibility: 'public',
            mission: null, history: null, culture: null, work_conditions: null, benefits: null, development: null, hiring_process: null,
        },
    });
    expect(saved.ok(), await saved.text()).toBe(true);
    const { data: company } = await saved.json();
    const url = `/companies/${company.slug}?tab=about&lang=lt`;
    const visitor = await browser.newContext({ baseURL });
    const withoutScripts = await browser.newContext({ baseURL, javaScriptEnabled: false, viewport: { width: 1440, height: 900 } });
    try {
        const profile = await visitor.newPage();
        await profile.setViewportSize({ width: 1440, height: 900 });
        await profile.goto(url);
        const panel = profile.getByRole('tabpanel', { name: 'Apie įmonę' });
        const about = panel.locator('.rich-text').filter({ hasText: aboutText });
        const products = panel.locator('.rich-text').filter({ hasText: productsText });
        const productTitle = panel.getByRole('heading', { name: 'Produktai ir paslaugos', exact: true });
        const productCard = productTitle.locator('..');
        for (const width of [1440, 320]) {
            await profile.setViewportSize({ width, height: 900 });
            await expectGap(panel.getByRole('heading', { name: 'Apie įmonę', exact: true }), about);
            await expectGap(productTitle, products);
            await expectFullWidth(about);
            await expectFullWidth(products);
            await expectFullWidth(productCard);
            expect(await horizontalOverflow(profile)).toBe(0);
        }

        const html = await withoutScripts.newPage();
        await html.goto(url);
        const initial = html.locator('#public-page-content');
        const productsInHtml = initial.getByText(productsText, { exact: true });
        await expectGap(initial.getByRole('heading', { name: 'Produktai ir paslaugos', exact: true }), productsInHtml);
        await expectFullWidth(productsInHtml);
    } finally {
        await visitor.close();
        await withoutScripts.close();
    }
});

test('standalone public and cabinet headings keep their spacing and available width', async ({ browser, page, baseURL }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    await page.goto('/about?lang=en');
    const publicHeading = page.locator('#main').getByRole('heading', { level: 1 });
    const introduction = publicHeading.locator('xpath=following-sibling::*[1]');
    await expectGap(publicHeading, introduction);
    await expectFullWidth(introduction);

    for (const [role, destination] of [['seeker', '/candidate/statistics'], ['employer', '/employer/analytics'], ['admin', '/admin']]) {
        const session = await browser.newContext({ baseURL, viewport: { width: 1440, height: 900 } });
        try {
            const cabinet = await session.newPage();
            await signIn(cabinet, role, destination);
            const header = cabinet.getByTestId('page-header').first();
            const title = header.getByRole('heading', { level: 1 });
            const description = header.locator('p').last();
            await expectGap(title, description);
            await expectFullWidth(description);
            await cabinet.setViewportSize({ width: 320, height: 900 });
            await expectGap(title, description);
            expect(await horizontalOverflow(cabinet)).toBe(0);
        } finally {
            await session.close();
        }
    }
});

test('vacancy description fills its column next to the application panel', async ({ page }) => {
    await page.setViewportSize({ width: 1440, height: 900 });
    const response = await page.request.get('/api/v1/public/jobs?q=Platform+Engineer+E2E');
    expect(response.ok()).toBe(true);
    const { data: [vacancy] } = await response.json();
    await page.goto(`/jobs/${vacancy.slug}?lang=en`);
    const title = page.locator('#job-description');
    const section = page.locator('section[aria-labelledby="job-description"]');
    const description = section.getByTestId('description');
    const sidebar = page.getByTestId('job-detail-sidebar');
    await expectGap(title, description);
    await expectFullWidth(description, section);
    await expect(sidebar.getByTestId('apply-panel')).toBeVisible();
    const descriptionBox = await description.boundingBox();
    expect((await sidebar.boundingBox()).x).toBeGreaterThan(descriptionBox.x + descriptionBox.width);
    expect(await horizontalOverflow(page)).toBe(0);
});
