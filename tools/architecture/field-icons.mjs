import { readdirSync, readFileSync } from 'node:fs';
import { join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';
import { parse } from 'vue/compiler-sfc';

const root = fileURLToPath(new URL('../../', import.meta.url));
const frontend = join(root, 'resources/js');
const icons = JSON.parse(readFileSync(join(frontend, 'components/icons/codes.generated.json'), 'utf8'));
const errors = [];

function attribute(node, name) {
    return node.props?.find(prop => prop.name === name || (prop.name === 'bind' && prop.arg?.content === name));
}

function containsIcon(node) {
    return ['UiIcon', 'UiCountryFlag', 'UiFlagLabel', 'FileIcon', 'UiAvatar', 'svg'].includes(node.tag)
        || (Array.isArray(node.children) && node.children.some(child => typeof child === 'object' && containsIcon(child)));
}

function inspect(node, file) {
    const { tag } = node;
    if (tag) {
        const hidden = attribute(node, 'class')?.value?.content?.split(/\s+/u).some(value => ['sr-only', 'form-visually-hidden'].includes(value));
        const icon = attribute(node, 'icon');
        const diagnostic = (reason) => errors.push(`${file}:${node.loc.start.line} <${tag}> ${reason}`);
        const forwardsButtonIcon = file === 'resources/js/components/ui/UiIconButton.vue' && tag === 'UiButton';
        if (['UiButton', 'UiIconButton'].includes(tag) && !icon && !containsIcon(node) && !forwardsButtonIcon) {
            diagnostic('добавьте пиктограмму действия');
        }
        if (tag === 'button' || (tag === 'form' && !file.endsWith('/forms/UiForm.vue'))) {
            diagnostic('используйте общий компонент действия или формы');
        }
        if (file.startsWith('resources/js/modules/') && ['a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'].includes(tag)) {
            diagnostic('используйте компонент ссылки или заголовка');
        }
        if (tag === 'FormField' && attribute(node, 'label') && !icon && !attribute(node, 'name') && !attribute(node, 'id')) {
            diagnostic('укажите смысловую пиктограмму или идентификатор поля');
        }
        if (tag === 'UiDescriptionItem' && !icon) diagnostic('укажите пиктограмму поля');
        if ((tag.startsWith('Form') || ['UiDescriptionItem', 'UiButton', 'UiIconButton'].includes(tag)) && icon?.value && !Object.hasOwn(icons, icon.value.content)) {
            diagnostic(`пиктограмма ${icon.value.content} отсутствует в локальном каталоге`);
        }
        if (['dt', 'legend'].includes(tag) && !hidden && !containsIcon(node)) {
            diagnostic('добавьте пиктограмму к видимой подписи');
        }
        if (['select', 'textarea', 'input'].includes(tag) && attribute(node, 'type')?.value?.content !== 'hidden'
            && !file.startsWith('resources/js/components/forms/')) {
            diagnostic('используйте библиотеку полей');
        }
    }
    for (const child of node.children ?? []) {
        if (typeof child === 'object') inspect(child, file);
    }
}

for (const entry of readdirSync(frontend, { withFileTypes: true, recursive: true })) {
    if (!entry.isFile() || !entry.name.endsWith('.vue')) continue;
    const path = join(entry.parentPath, entry.name);
    const file = relative(root, path);
    const template = parse(readFileSync(path, 'utf8'), { filename: file }).descriptor.template;
    if (template?.ast) inspect(template.ast, file);
}

if (errors.length) {
    for (const error of errors) console.error(error);
    process.exitCode = 1;
} else {
    console.log('Пиктограммы полей и использование компонентов проверены.');
}
