import { createHash } from 'node:crypto';
import { readFileSync, readdirSync } from 'node:fs';

const source = new URL('./flags/4x3/', import.meta.resolve('flag-icons/package.json'));
const moduleId = 'virtual:country-flags';

export function countryFlagAssets() {
    let configuration;
    let assets;
    let directory;

    return {
        name: 'jobboard-country-flags',
        configResolved(config) {
            configuration = config;
        },
        buildStart() {
            assets = readdirSync(source).filter((file) => /^[a-z0-9-]+\.svg$/u.test(file)).sort()
                .map((file) => ({ file, bytes: readFileSync(new URL(file, source)) }));
            const hash = createHash('sha256');
            for (const { file, bytes } of assets) hash.update(file).update(bytes);
            directory = `flags/${hash.digest('hex').slice(0, 12)}/`;
            if (configuration.command !== 'build') return;

            for (const { file, bytes } of assets) {
                this.emitFile({ type: 'asset', fileName: `${configuration.build.assetsDir}/${directory}${file}`, source: bytes });
            }
        },
        resolveId(id) {
            if (id === moduleId) return `\0${id}`;
        },
        load(id) {
            if (id !== `\0${moduleId}`) return;
            const codes = assets.map(({ file }) => file.slice(0, -4)).join(' ');
            const { base, build, command } = configuration;
            // Laravel and the Vite development server can use different origins.
            // Relative URLs point to the directory emitted by buildStart next to the chunk.
            const relative = command === 'build' && (base === './' || base === '');
            const assetDirectory = command !== 'build'
                ? `new URL(import.meta.url).origin + ${JSON.stringify(`${base}node_modules/flag-icons/flags/4x3/`)}`
                : relative
                    ? `new URL(relativeDirectory, import.meta.url).href`
                    : JSON.stringify(`${base}${build.assetsDir}/${directory}`);
            return `export const flagCodes = new Set(${JSON.stringify(codes)}.split(' '));
                ${relative ? 'const relativeDirectory = ' + JSON.stringify('./' + directory) + ';' : ''}
                export const flagDirectory = ${assetDirectory};`;
        },
    };
}
