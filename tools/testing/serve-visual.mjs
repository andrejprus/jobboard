import { createReadStream } from 'node:fs';
import { mkdir, writeFile } from 'node:fs/promises';
import { fileURLToPath } from 'node:url';
import path from 'node:path';
import { compileAsync } from 'sass-embedded';
import vue from '@vitejs/plugin-vue';
import { build, preview } from 'vite';
import { countryFlagAssets } from '../assets/country-flags.mjs';
import { tablerCatalogPlugin } from '../icons/vite-plugin.mjs';

const project = path.resolve(import.meta.dirname, '../..');
const output = path.join(project, 'test-results/visual-assets');
const port = Number(process.argv[2]);
if (!Number.isInteger(port) || port < 1024 || port > 65535) throw new Error('Provide an unprivileged test port.');
const config = {
    root: path.join(project, 'tests/visual/fixture'),
    configFile: false,
    publicDir: false,
    resolve: { alias: [
        { find: '@', replacement: path.join(project, 'resources/js') },
        { find: /^vue$/, replacement: fileURLToPath(import.meta.resolve('vue/dist/vue.esm-bundler.js')) },
    ] },
    css: { postcss: project },
    plugins: [vue(), tablerCatalogPlugin(), countryFlagAssets(), {
        name: 'visual-test-fonts',
        configurePreviewServer(server) {
            server.middlewares.use((request, response, next) => {
                if (request.url === '/pwa/icon-192.png') response.setHeader('Content-Type', 'image/png');
                else if (/^\/pwa\/fonts\/Medeo(?:Sans(?:-Italic)?|Mono)\.woff2$/u.test(request.url)) response.setHeader('Content-Type', 'font/woff2');
                else return next();
                createReadStream(path.join(project, 'public', request.url)).pipe(response);
            });
        },
    }],
    build: { outDir: path.join(output, 'build'), emptyOutDir: true },
    preview: { host: '127.0.0.1', port, strictPort: true },
};
await mkdir(output, { recursive: true });
const { css } = await compileAsync(path.join(project, 'tests/visual/screenshot.scss'));
await writeFile(path.join(output, 'screenshot.css'), css);
await build(config);
await preview(config);
