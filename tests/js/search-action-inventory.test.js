import { globSync, readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { parse } from 'vue/compiler-sfc';
import { expect, it } from 'vitest';

const root = join(dirname(fileURLToPath(import.meta.url)), '../../resources/js');

it('pairs each manually submitted keyword field with its actions in the same control row', () => {
    const checked = [];
    const missing = [];
    for (const file of globSync('**/*.vue', { cwd: root })) {
        const source = readFileSync(join(root, file), 'utf8');
        if (!/<Form(?:SearchInput|Autocomplete)\b/u.test(source) || !/<(?:form|UiForm)\b/u.test(source)) continue;
        const template = parse(source, { filename: file }).descriptor.template;
        if (!template?.ast) continue;

        function inspect(node, form, row) {
            if (['form', 'UiForm'].includes(node.tag)) form = node;
            if (node.tag === 'FormSearchActions') row = node;
            const keyword = node.tag === 'FormSearchInput' || (node.tag === 'FormAutocomplete'
                && node.props.some(prop => prop.name === 'type' && prop.value?.content === 'search'));
            if (keyword && form && form.props.some(prop => prop.arg?.content === 'submit')) {
                const location = file + ':' + node.loc.start.line;
                checked.push(location);
                if (!row?.children.some(child => child.props?.some(prop => prop.name === 'slot' && prop.arg?.content === 'actions'))) {
                    missing.push(location);
                }
            }
            for (const child of node.children ?? []) {
                if (typeof child === 'object') inspect(child, form, row);
            }
        }

        inspect(template.ast);
    }

    expect(checked.some(location => location.startsWith('modules/companies/'))).toBe(true);
    expect(checked.some(location => location.startsWith('components/tables/'))).toBe(true);
    expect(missing).toEqual([]);
});
