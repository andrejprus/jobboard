import { mkdir, readFile, writeFile } from 'node:fs/promises';
import { chromium } from '@playwright/test';
import { BriefcaseBusiness } from '@lucide/vue';
import { createSSRApp, h } from 'vue';
import { renderToString } from 'vue/server-renderer';

const directory = new URL('../../public/pwa/', import.meta.url);
const check = process.argv.includes('--check');
const designs = [
    ['icon-192.png', 192, 0.72],
    ['icon-512.png', 512, 0.72],
    ['icon-maskable-512.png', 512, 0.58],
    ['apple-touch-icon.png', 180, 0.68],
    ['jobboard-share.png', 1200, 0.50, 630],
];
const blue = '#2563eb';

if (check) {
    for (const [file, size, , height = size] of designs) {
        const png = await readFile(new URL(file, directory));
        if (png.toString('hex', 0, 8) !== '89504e470d0a1a0a' || png.readUInt32BE(16) !== size || png.readUInt32BE(20) !== height) {
            throw new Error(`Invalid icon: ${file}`);
        }
    }
    console.log('PWA ICONS VERIFIED');
} else {
    await mkdir(directory, { recursive: true });
    const browser = await chromium.launch();
    try {
        for (const [file, size, scale, height = size] of designs) {
            const icon = await renderToString(createSSRApp({
                render: () => h(BriefcaseBusiness, { size: height * scale, color: '#fff', strokeWidth: 2 }),
            }));
            const page = await browser.newPage({ viewport: { width: size, height } });
            await page.setContent(`<!doctype html><html><body style="margin:0;display:grid;place-items:center;height:100vh;background:${blue}">${icon}</body></html>`);
            await writeFile(new URL(file, directory), await page.screenshot());
            await page.close();
        }
    } finally {
        await browser.close();
    }
}
