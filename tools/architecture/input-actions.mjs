import { readFileSync, readdirSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { join, relative } from 'node:path';
import { parse } from 'vue/compiler-sfc';
import { inputActions } from '../../resources/js/components/forms/inputActions.ts';

const root = fileURLToPath(new URL('../../', import.meta.url));
const read = (file) => readFileSync(join(root, file), 'utf8');
const json = (file) => JSON.parse(read(file));
const localeCodes = Object.keys(json('database/data/system/locales.json').locales);
const languages = new Map(localeCodes.map((code) => [code, json(`resources/js/localization/locales/${code}.json`)]));
const icons = json('resources/js/components/icons/codes.generated.json');
const violations = [];
const controls = new Map();
const nativeFields = [];
const textActions = [];
const actionCandidates = [];
const localizationCandidates = [];
const actionVerbs = new Set([
    'add', 'clear', 'copy', 'decrease', 'delete', 'detect', 'download', 'edit', 'generate', 'hide',
    'increase', 'open', 'paste', 'preview', 'refresh', 'reload', 'remove', 'replace', 'reset',
    'restore', 'search', 'select', 'show', 'translate', 'upload', 'validate', 'verify',
]);

function category(key) {
    const suffix = key.split('.').at(-1);
    const words = suffix.replace(/([a-z])([A-Z])/gu, '$1 $2').toLowerCase().split(/[\s_-]+/u);
    return actionVerbs.has(words[0]) ? words[0] : null;
}

for (const [locale, messages] of languages) {
    for (const [key, value] of Object.entries(messages)) {
        const action = category(key);
        if (action && typeof value === 'string') localizationCandidates.push({ locale, key, action });
    }
}

for (const [action, { icon, label }] of Object.entries(inputActions)) {
    if (!/^[a-z][a-z_]*$/u.test(action) || !Object.hasOwn(icons, icon)) {
        violations.push(`Проверьте код или иконку действия ${action}: ${icon}`);
    }
    for (const [locale, messages] of languages) {
        if (typeof messages[label] !== 'string' || !messages[label].trim()) violations.push(`${locale}: ${label}`);
    }
}

for (const entry of readdirSync(join(root, 'resources/js'), { recursive: true, withFileTypes: true })) {
    if (!entry.isFile() || !entry.name.endsWith('.vue')) continue;
    const file = relative(root, join(entry.parentPath, entry.name));
    const template = parse(read(file), { filename: file }).descriptor.template;
    if (!template?.ast) continue;

    function inspect(node) {
        const type = node.props?.find((prop) => prop.name === 'type')?.value?.content;
        const location = `${file}:${node.loc.start.line}`;
        if (/^(?:Form[A-Z]|Input(?:ActionButton|Group)|EnumSelect|LocationSelector|IconPicker)/u.test(node.tag ?? '')) {
            const instances = controls.get(node.tag) ?? [];
            instances.push(location);
            controls.set(node.tag, instances);
        }
        if (['input', 'select', 'textarea'].includes(node.tag) && type !== 'hidden') {
            nativeFields.push({ location, control: node.tag, type: type ?? null });
        }
        if (['button', 'UiButton', 'a', 'RouterLink'].includes(node.tag)) {
            const source = node.loc.source;
            if (/(?:clearSelection|clearField|combobox\.clear|geography\.clear|Išvalyti pasirinkimą|resetField)/iu.test(source)) {
                textActions.push({ location, control: node.tag });
            }
            const keys = [...new Set(Array.from(source.matchAll(/['"]([\w-]+(?:\.[\w-]+)+)['"]/gu), ([, key]) => key))];
            const candidates = keys.filter((key) => category(key) && [...languages.values()].some((messages) => Object.hasOwn(messages, key)));
            if (candidates.length) actionCandidates.push({ location, control: node.tag, keys: candidates });
        }
        if (node.tag === 'InputActionButton') {
            const action = node.props?.find((prop) => prop.name === 'action')?.value?.content;
            if (action && !Object.hasOwn(inputActions, action)) violations.push(`${location}: действие ${action} отсутствует в реестре`);
        }
        for (const child of node.children ?? []) {
            if (typeof child === 'object') inspect(child);
        }
    }
    inspect(template.ast);
}

if (!(controls.get('InputActionButton')?.length && controls.get('InputGroup')?.length && controls.get('FormSearchInput')?.length)) {
    violations.push('Общие действия, оболочка и поиск должны использоваться в интерфейсе.');
}

if (process.argv.includes('--report')) {
    console.log(JSON.stringify({
        locales: localeCodes, actions: inputActions, controls: Object.fromEntries(controls), nativeFields,
        textActions, actionCandidates, localizationCandidates, violations,
    }, null, 2));
}
for (const violation of violations) console.error(violation);
if (violations.length) process.exitCode = 1;
else if (!process.argv.includes('--report')) {
    console.log(`Действия: ${Object.keys(inputActions).length}. Локали: ${languages.size}. Компоненты: ${controls.size}. Прямые поля: ${nativeFields.length}. Кандидаты на текстовые действия: ${textActions.length}.`);
    console.log('INPUT ACTIONS VERIFIED');
}
