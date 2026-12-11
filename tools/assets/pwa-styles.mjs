import { randomUUID } from 'node:crypto';
import { readFile, rename, writeFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import { compileAsync } from 'sass-embedded';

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
