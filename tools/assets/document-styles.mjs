import { randomUUID } from 'node:crypto';
import { readFile, rename, writeFile } from 'node:fs/promises';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { compileAsync } from 'sass-embedded';

const directory = new URL('../../resources/scss/documents/', import.meta.url);
const target = fileURLToPath(new URL('../../resources/views/components/documents/styles.generated.json', import.meta.url));
const sheets = ['base', 'docx-preview', 'report', 'resume', 'mail'];

async function generate(check) {
    const dependencies = new Set();
    const result = {};
    for (const sheet of sheets) {
        const source = fileURLToPath(new URL(`${sheet}.scss`, directory));
        const { css, loadedUrls } = await compileAsync(source, { style: 'compressed' });
        for (const url of loadedUrls) dependencies.add(fileURLToPath(url));
        // The standalone stylesheet is inserted as trusted text. It must remain valid without HTML entities or external files.
        if (!css || /[<>&"']|@import\b|url\s*\(/iu.test(css)) throw new Error(`Invalid standalone document styles in ${source}`);
        result[sheet] = css;
    }

    const output = JSON.stringify(result, null, 2) + '\n';
    const current = await readFile(target, 'utf8').catch((error) => {
        if (error.code !== 'ENOENT') throw error;
    });
    if (output !== current) {
        // The release copies resources before Vite starts. Never allow a stale stylesheet into a release.
        if (check) throw new Error('Document styles are out of date. Run node tools/assets/document-styles.mjs');
        const temporary = `${target}.${randomUUID()}.tmp`;
        await writeFile(temporary, output);
        await rename(temporary, target);
    }
    return dependencies;
}

export function documentStyles() {
    let check = true;
    let dependencies = new Set();
    return {
        name: 'jobboard-document-styles',
        configResolved({ command }) {
            check = command === 'build';
        },
        async buildStart() {
            dependencies = await generate(check);
            for (const dependency of dependencies) this.addWatchFile(dependency);
        },
        async handleHotUpdate({ file }) {
            if (dependencies.has(file)) dependencies = await generate(false);
        },
    };
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
    const check = process.argv.includes('--check');
    await generate(check);
    console.log(check ? 'Document styles verified' : 'Document styles generated');
}
