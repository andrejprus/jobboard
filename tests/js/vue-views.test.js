// @vitest-environment node
import { describe, expect, it } from 'vitest';
import { compileView } from '../../tools/views/compile.mjs';

function compile(markup) {
    const source = `<script setup>defineProps(['rows', 'name'])</script><template>${markup}</template>`;
    return compileView('fixture.vue', source, new Map());
}

describe('server view compiler', () => {
    it('keeps loop aliases local, including nested expressions', () => {
        const group = '<section v-for="(row, key) in rows" :key="key"><b v-for="entry in row.items">{{ key }} {{ entry }}</b></section>';
        expect(compile(group).props).toEqual(['rows', 'name']);
        expect(() => compile(group + '<p>{{ row }}</p>')).toThrow('Undeclared template variable row');
        expect(() => compile('<p v-for="item in item.rows">{{ item }}</p>')).toThrow('Undeclared template variable item');
    });

    it('uses direct lookup only when a chain has distinct literal cases and no fallback', () => {
        const cases = '<b v-if="name === \'a\'">A</b><i v-else-if="name === \'b\'">B</i>';
        const [mode, prop, values] = compile(cases).nodes[0];
        expect([mode, prop, Object.keys(values)]).toEqual(['switch', 'name', ['a', 'b']]);
        expect(compile(cases + '<u v-else>Other</u>').nodes[0][0]).toBe('if');
        expect(compile(cases.replace("'b'", "'a'")).nodes[0][0]).toBe('if');
        expect(() => compile(cases.replaceAll('name', 'typo'))).toThrow('Undeclared template variable typo');
    });

    it.each([
        ['<p v-html="name" />', 'Unsafe v-html'],
        ['<p>{{ formatUnknown(name) }}</p>', 'Unsupported helper'],
        ['<Unknown />', 'Unknown component'],
        ['<button @click="name">Go</button>', 'Unsupported directive'],
        ['<a :href="missing" />', 'Undeclared template variable missing'],
    ])('rejects unsupported server markup %s', (template, message) => {
        expect(() => compile(template)).toThrow(message);
    });
});
