// @vitest-environment node
import { ESLint } from 'eslint';
import { expect, it } from 'vitest';

const eslint = new ESLint();

it.each([
    ['resources/js/browser.js', 'process.exit(1)', 'no-undef'],
    ['tests/e2e/example.spec.js', 'await missingPage.goto("/")', 'no-undef'],
    ['tools/example.mjs', 'document.title = "Example"', 'no-undef'],
    ['public/service-worker.js', 'window.location.reload()', 'no-undef'],
    ['resources/js/example.ts', 'const unused: number = 1', '@typescript-eslint/no-unused-vars'],
    ['resources/js/example.ts', 'export const data = { id: 1, id: 2 }', 'no-dupe-keys'],
    ['resources/js/example.ts', 'export enum Kind { One = 1, Two = 1 }', '@typescript-eslint/no-duplicate-enum-values'],
    ['resources/js/ExampleView.vue', '<script setup>missingMethod()</script>', 'no-undef'],
    ['resources/js/ExampleView.vue', '<script setup></script><template>{{ missingLabel }}</template>', 'vue/no-undef-properties'],
    ['resources/js/ExampleView.vue', '<template><MissingPanel /></template>', 'vue/no-undef-components'],
])('reports %s failures for %s', async (filePath, source, ruleId) => {
    const [result] = await eslint.lintText(source, { filePath });
    expect(result.messages).toContainEqual(expect.objectContaining({ ruleId, severity: 2 }));
});

it.each([
    ['resources/js/browser.js', 'window.location.reload()'],
    ['tools/example.mjs', 'process.stdout.write("ok")'],
    ['public/service-worker.js', 'self.clients.claim()'],
    ['tests/e2e/example.spec.js', 'export const report = async page => process.stdout.write(await page.evaluate(() => document.title))'],
    ['resources/js/ExampleView.vue', '<script setup lang="ts">const label: string = document.title</script><template>{{ label }}</template>'],
])('accepts valid context and bindings in %s', async (filePath, source) => {
    const [result] = await eslint.lintText(source, { filePath });
    expect(result.messages).toEqual([]);
});
