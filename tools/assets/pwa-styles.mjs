import { randomUUID } from 'node:crypto';
import { readFile, rename, stat, writeFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { compileAsync } from 'sass-embedded';

// The service worker and the offline HTML need these same stable public URLs.
export const pwaAssets = [
    '/pwa/fonts/MedeoSans.woff2',
    '/pwa/fonts/MedeoSans-Italic.woff2',
    '/pwa/fonts/MedeoMono.woff2',
    '/pwa/wayfinder.svg',
];

export async function assertPwaAssets(root = new URL('../../public/', import.meta.url)) {
    for (const asset of pwaAssets) {
        const file = await stat(new URL(asset.slice(1), root));
        if (!file.isFile() || !file.size) throw new Error('Проверьте файл ' + asset);
    }
}

const sources = ['medeo', 'offline'].map((name) => ({
    source: fileURLToPath(new URL(`../../resources/pwa/${name}.scss`, import.meta.url)),
    output: fileURLToPath(new URL(`../../public/pwa/${name}.css`, import.meta.url)),
}));

async function publish(asset) {
    const { source, output } = asset;
    const { css, loadedUrls } = await compileAsync(source, { style: 'compressed' });
    asset.dependencies = loadedUrls.map((url) => fileURLToPath(url));
    if (await readFile(output, 'utf8').catch((error) => {
        if (error.code !== 'ENOENT') throw error;
    }) === css) return;
    const temporary = `${output}.${randomUUID()}.tmp`;
    await writeFile(temporary, css);
    await rename(temporary, output);
}

export function pwaStyles() {
    return {
        name: 'jobboard-pwa-styles',
        async buildStart() {
            await assertPwaAssets();
            for (const asset of sources) {
                await publish(asset);
                for (const dependency of asset.dependencies) this.addWatchFile(dependency);
            }
        },
        async handleHotUpdate({ file }) {
            for (const asset of sources) {
                if (asset.dependencies.includes(file)) await publish(asset);
            }
        },
    };
}
