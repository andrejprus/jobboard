import { existsSync, readFileSync, readdirSync } from 'node:fs';
import path from 'node:path';
import ts from 'typescript';
import { parse } from 'vue/compiler-sfc';
import { hasUserFacingWords, isLocaleKey } from './catalogs.mjs';

const visibleAttributes = new Set([
    'alt', 'aria-label', 'aria-description', 'aria-placeholder', 'aria-roledescription', 'aria-valuetext',
    'caption', 'description', 'empty-description', 'empty-text', 'empty-title', 'error-message',
    'help', 'hint', 'label', 'loading-text', 'message', 'placeholder', 'title', 'tooltip',
]);
const ignoredElements = new Set(['script', 'style', 'code', 'pre']);
const visibleProperties = new Set([...visibleAttributes, 'actionLabel', 'emptyMessage', 'mobileLabel', 'valueLabel']);
const knownCalls = new Set(['t', '$t', 'tc', '$tc', 'uiText']);
const localeObjects = new Set(['i18n', 'locale', 'language']);
const anonymousCalls = new Set(['text', 'translate']);
const fallbackOperators = new Set([
    ts.SyntaxKind.BarBarToken, ts.SyntaxKind.QuestionQuestionToken, ts.SyntaxKind.AmpersandAmpersandToken, ts.SyntaxKind.PlusToken,
]);

function files(directory) {
    return readdirSync(directory, { withFileTypes: true }).sort((a, b) => a.name.localeCompare(b.name)).flatMap((entry) => {
        const file = path.join(directory, entry.name);
        if (entry.isDirectory()) return files(file);
        return entry.isFile() && /\.(?:vue|[cm]?[jt]sx?)$/.test(entry.name) ? [file] : [];
    });
}

function unwrap(expression) {
    while (ts.isParenthesizedExpression(expression)) expression = expression.expression;
    return expression;
}

function displayStrings(expression, listContents = false) {
    const node = unwrap(expression);
    if (ts.isStringLiteralLike(node)) return [node.text];
    if (ts.isTemplateExpression(node)) return [node.head.text + node.templateSpans.map(({ literal }) => `…${literal.text}`).join('')];
    if (ts.isConditionalExpression(node)) return [...displayStrings(node.whenTrue), ...displayStrings(node.whenFalse)];
    if (listContents && ts.isArrayLiteralExpression(node)) return node.elements.flatMap((element) => displayStrings(element));
    if (ts.isCallExpression(node) && ts.isPropertyAccessExpression(node.expression)) {
        const method = node.expression.name.text;
        if (method === 'join' || (listContents && method === 'filter')) {
            return displayStrings(node.expression.expression, true);
        }
    }
    if (ts.isBinaryExpression(node) && fallbackOperators.has(node.operatorToken.kind)) {
        return [...displayStrings(node.left), ...displayStrings(node.right)];
    }
    return [];
}

function describeDynamic(argument) {
    if (ts.isTemplateExpression(argument)) {
        const parts = [argument.head.text, ...argument.templateSpans.map(({ literal }) => literal.text)];
        return parts.some(Boolean) ? parts.join('*') : '*';
    }
    if (ts.isBinaryExpression(argument) && argument.operatorToken.kind === ts.SyntaxKind.PlusToken
        && ts.isStringLiteralLike(argument.left)) return `${argument.left.text}*`;
    return '*';
}

function translationCall(node, argument) {
    if (ts.isIdentifier(node)) {
        if (knownCalls.has(node.text)) return true;
        if (!anonymousCalls.has(node.text)) return false;
        return isLocaleKey(ts.isStringLiteralLike(argument) ? argument.text : describeDynamic(argument).replace(/\*$/, 'key'));
    }
    if (!ts.isPropertyAccessExpression(node)) return false;
    if (knownCalls.has(node.name.text)) return localeObjects.has(node.expression.getText()) || node.name.text === '$t';
    return anonymousCalls.has(node.name.text) && (
        localeObjects.has(node.expression.getText())
        || (ts.isCallExpression(node.expression) && node.expression.expression.getText() === 'useLanguageStore')
    );
}

function reportText(value, file, line, errors) {
    const text = value.trim();
    if (hasUserFacingWords(text) && !isLocaleKey(text)) errors.push({ code: 'display-literal', file, line, value: text });
}

function inspectScript(content, file, lineOffset, position, localeMessages, usedKeys, errors, findings) {
    const source = ts.createSourceFile(file + '.ts', content, ts.ScriptTarget.Latest, true, ts.ScriptKind.TSX);
    const checksDisplay = !/(?:^|\/)(?:tests?|generated)\/|\.(?:test|spec|stories)\.[jt]sx?$/.test(file);
    const lineOf = (node) => position || lineOffset + source.getLineAndCharacterOfPosition(node.getStart(source)).line;
    const inspectDisplay = (value) => {
        if (value && checksDisplay) displayStrings(value).forEach((text) => reportText(text, file, lineOf(value), errors));
    };
    function inspectReference(argument, line) {
        const node = unwrap(argument);
        if (ts.isStringLiteralLike(node)) {
            if (isLocaleKey(node.text) && !localeMessages.has(node.text)) {
                errors.push({ code: 'unknown-reference', file, line, key: node.text });
            } else if (!isLocaleKey(node.text) && /\p{L}\s+\p{L}/u.test(node.text)) {
                errors.push({ code: 'literal-key', file, line, value: node.text });
            }
            return;
        }
        if (ts.isConditionalExpression(node)) {
            inspectReference(node.whenTrue, line);
            inspectReference(node.whenFalse, line);
            return;
        }
        findings.push({ code: 'dynamic-reference', file, line, pattern: describeDynamic(node) });
    }
    function walk(node) {
        if (ts.isStringLiteralLike(node) && localeMessages.has(node.text)) {
            const line = lineOf(node);
            const locations = usedKeys.get(node.text) ?? [];
            locations.push({ file, line, kind: 'static' });
            usedKeys.set(node.text, locations);
        }
        if (ts.isCallExpression(node) && node.arguments[0] && translationCall(node.expression, node.arguments[0])) {
            inspectReference(node.arguments[0], lineOf(node));
            inspectDisplay(node.arguments[1]);
        }
        if (ts.isPropertyAssignment(node) && (ts.isIdentifier(node.name) || ts.isStringLiteralLike(node.name))
            && visibleProperties.has(node.name.text)) {
            inspectDisplay(node.initializer);
        }
        if (ts.isNewExpression(node) && ts.isIdentifier(node.expression) && node.expression.text === 'Error') {
            inspectDisplay(node.arguments?.[0]);
        }
        ts.forEachChild(node, walk);
    }
    walk(source);
    if (!position || source.statements.length === 0) return [];
    const [statement] = source.statements;
    return ts.isExpressionStatement(statement) ? displayStrings(statement.expression) : [];
}

function inspectVue(content, file, inspect, errors) {
    const { descriptor, errors: parseErrors } = parse(content, { filename: file });
    for (const error of parseErrors) {
        errors.push({ code: 'invalid-vue', file, detail: typeof error === 'string' ? error : error.message });
    }
    for (const script of [descriptor.script, descriptor.scriptSetup]) {
        if (script) inspect(script.content, script.loc.start.line);
    }
    function expression(node, visible) {
        if (!node?.content) return;
        const values = inspect(`(${node.content})`, 0, node.loc.start.line);
        if (visible) values.forEach((value) => reportText(value, file, node.loc.start.line, errors));
    }
    function walk(node) {
        if (ignoredElements.has(node.tag)) return;
        if (node.type === 2) reportText(node.content, file, node.loc.start.line, errors);
        if (node.type === 5) expression(node.content, true);
        for (const prop of node.props ?? []) {
            if (prop.type === 6 && prop.value && visibleAttributes.has(prop.name)) {
                reportText(prop.value.content, file, prop.loc.start.line, errors);
            }
            if (prop.type === 7) expression(prop.exp, prop.name === 'bind' && visibleAttributes.has(prop.arg?.content));
        }
        if (Array.isArray(node.children)) node.children.forEach(walk);
    }
    if (descriptor.template?.ast) walk(descriptor.template.ast);
}

export function scanFrontend(root, directory, english, errors, findings, serverCatalog) {
    const usedKeys = new Map();
    const activeFindings = [];
    const views = path.join(root, 'resources/views');
    const additional = serverCatalog && existsSync(views) ? files(views).filter(file => file.endsWith('.vue')) : [];
    for (const source of [...files(directory), ...additional]) {
        const file = path.relative(root, source).split(path.sep).join('/');
        const content = readFileSync(source, 'utf8');
        const messages = file.startsWith('resources/views/') ? serverCatalog : english;
        const inspect = (code, offset, position) => inspectScript(code, file, offset, position, messages, usedKeys, errors, activeFindings);
        if (file.endsWith('.vue')) inspectVue(content, file, inspect, errors);
        else inspect(content, 1);
    }
    findings.push(...activeFindings);

    const dynamic = new Set(activeFindings.filter(({ code }) => code === 'dynamic-reference').map(({ pattern }) => pattern));
    dynamic.delete('*');
    const wildcards = [...dynamic].map((pattern) => new RegExp(`^${pattern
        .split('*').map((part) => part.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('.*')}$`));
    for (const key of english.keys()) {
        if (!usedKeys.has(key) && !wildcards.some((pattern) => pattern.test(key))) findings.push({ code: 'unused-candidate', source: 'vue', key });
    }
    return { staticReferences: usedKeys.size, dynamicPatterns: [...dynamic].sort(), usage: usedKeys };
}
