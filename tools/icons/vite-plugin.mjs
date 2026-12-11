import { readFileSync } from 'node:fs';

const source = new URL('../../resources/js/components/icons/catalog.generated.json', import.meta.url);
const loader = 'virtual:tabler-icon-loader';
const catalog = 'virtual:tabler-icon-catalog';
const bucketPrefix = 'virtual:tabler-icon-bucket-';
const bucketSize = 96;

export function tablerCatalogPlugin() {
    const { icons, semantic } = JSON.parse(readFileSync(source, 'utf8'));
    const buckets = [];
    const filledCodes = new Set(icons.filter(({ variant }) => variant === 'filled').map(({ code }) => code));
    const fillFor = Object.fromEntries(Object.entries(semantic).flatMap(([name, code]) => {
        const filled = `${code}-filled`;
        return filledCodes.has(filled) ? [[name, filled]] : [];
    }));
    for (let start = 0; start < icons.length; start += bucketSize) {
        buckets.push(icons.slice(start, start + bucketSize));
    }

    return {
        name: 'jobboard-tabler-catalog',
        resolveId(id) {
            if (id === loader || id === catalog || id.startsWith(bucketPrefix)) return `\0${id}`;
        },
        load(id) {
            if (id === `\0${catalog}`) {
                const records = icons.filter(({ is_active }) => is_active).map(({ code, icon_name, category, tags, aliases }) => [
                    code.slice(7), icon_name, category, tags, aliases,
                ]);
                return `export const records = ${JSON.stringify(records)};`;
            }
            if (id === `\0${loader}`) {
                const imports = buckets.map((bucket, index) => {
                    return `[${JSON.stringify(bucket.at(-1).code)}, () => import('${bucketPrefix}${index}')]`;
                });
                return `const buckets = [${imports.join(',\n')}];
                    const semanticFilled = ${JSON.stringify(fillFor)};
                    export function loadFilled(name) {
                        return Object.hasOwn(semanticFilled, name) ? loadIcon(semanticFilled[name]) : null;
                    }
                    export async function loadIcon(code) {
                        if (!/^tabler:[a-z0-9]+(?:-[a-z0-9]+)*$/.test(code)) return null;
                        const bucket = buckets.find(([last]) => code <= last);
                        if (!bucket) return null;
                        const { icons } = await bucket[1]();
                        return Object.hasOwn(icons, code) ? icons[code] : null;
                    }`;
            }
            if (!id.startsWith(`\0${bucketPrefix}`)) return;
            const index = Number(id.slice(bucketPrefix.length + 1));
            const entries = buckets[index];
            if (!entries) return;

            const imports = entries.map(({ icon_name: icon }, offset) => {
                if (!/^Icon[A-Za-z0-9]+$/.test(icon)) throw new Error('Invalid Tabler icon export in the local catalog');
                return `import i${offset} from '@tabler/icons-vue/icons/${icon}';`;
            });
            const components = entries.map(({ code }, offset) => `${JSON.stringify(code)}: i${offset}`);
            return `${imports.join('\n')}\nexport const icons = {${components.join(',\n')}};`;
        },
    };
}
