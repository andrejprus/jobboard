import { readFileSync } from 'node:fs';

const source = new URL('../../resources/js/components/icons/catalog.generated.json', import.meta.url);
const loader = 'virtual:lucide-icon-loader';
const catalog = 'virtual:lucide-icon-catalog';
const aliases = 'virtual:lucide-icon-aliases';
const bucketPrefix = 'virtual:lucide-icon-bucket-';
export const bucketSize = 64;

export function lucideCatalogPlugin() {
    const { icons } = JSON.parse(readFileSync(source, 'utf8'));
    const buckets = [];
    const exports = icons.filter(({ variant }) => variant === 'outline');
    for (let start = 0; start < exports.length; start += bucketSize) {
        buckets.push(exports.slice(start, start + bucketSize));
    }

    return {
        name: 'jobboard-lucide-catalog',
        resolveId(id) {
            if ([loader, catalog, aliases].includes(id) || id.startsWith(bucketPrefix)) return `\0${id}`;
        },
        load(id) {
            if (id === `\0${catalog}`) {
                const records = icons.filter(({ is_active }) => is_active).map(({ code, icon_name, category, tags, aliases }) => [
                    code.slice(7), icon_name, category, tags, aliases.filter(alias => !alias.startsWith('tabler:')),
                ]);
                return `export const records = ${JSON.stringify(records)};`;
            }
            if (id === `\0${aliases}`) {
                const legacy = Object.fromEntries(icons.flatMap(({ code, aliases }) => aliases
                    .filter(alias => alias.startsWith('tabler:')).map(alias => [alias.slice(7), code])));
                return `export const aliases = ${JSON.stringify(legacy)};`;
            }
            if (id === `\0${loader}`) {
                // Variables from selectors and APIs only enter a lookup. Every module URL is fixed at build time.
                const imports = buckets.map((bucket, index) =>
                    `[${JSON.stringify(bucket.at(-1).code)}, () => import('${bucketPrefix}${index}')]`);
                const modern = Object.fromEntries(icons.flatMap(({ code, aliases }) => aliases
                    .filter(alias => !alias.startsWith('tabler:')).map(alias => [alias, code])));
                const filled = icons.filter(({ variant }) => variant === 'filled').map(({ code }) => code);
                return `const buckets = [${imports.join(',\n')}];
                    const modern = ${JSON.stringify(modern)};
                    const filled = new Set(${JSON.stringify(filled)});
                    export async function resolveAlias(code) {
                        if (typeof code !== 'string' || code.length > 100 || !/^(?:(?:lucide|tabler):)?[a-z0-9]+(?:-[a-z0-9]+)*$/.test(code)) return null;
                        if (code.startsWith('tabler:')) {
                            const { aliases } = await import('${aliases}');
                            const key = code.slice(7);
                            return Object.hasOwn(aliases, key) ? aliases[key] : null;
                        }
                        if (Object.hasOwn(modern, code)) return modern[code];
                        return code.startsWith('lucide:') ? code : null;
                    }
                    export async function loadIcon(input) {
                        const canonical = await resolveAlias(input);
                        if (!canonical) return null;
                        const solid = canonical.endsWith('-filled');
                        if (solid && !filled.has(canonical)) return null;
                        const code = solid ? canonical.slice(0, -7) : canonical;
                        const bucket = buckets.find(([last]) => code <= last);
                        if (!bucket) return null;
                        const { icons } = await bucket[1]();
                        return Object.hasOwn(icons, code) ? { glyph: icons[code], solid } : null;
                    }`;
            }
            if (!id.startsWith(`\0${bucketPrefix}`)) return;
            const index = Number(id.slice(bucketPrefix.length + 1));
            const entries = buckets[index];
            if (!entries) return;

            const imports = entries.map(({ icon_name: icon }, offset) => {
                if (!/^[A-Z][A-Za-z0-9]*$/.test(icon)) throw new Error(`Invalid Lucide export in the local catalog: ${icon}`);
                return `${icon} as i${offset}`;
            });
            const components = entries.map(({ code }, offset) => `${JSON.stringify(code)}: i${offset}`);
            return `import { ${imports.join(', ')} } from '@lucide/vue';\nexport const icons = {${components.join(',\n')}};`;
        },
    };
}
