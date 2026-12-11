import { spawnSync } from 'node:child_process';
import { readFileSync, readdirSync } from 'node:fs';
import path from 'node:path';
import ts from 'typescript';

const requiredLocales = ['de', 'en', 'es', 'et', 'fr', 'it', 'lt', 'lv', 'pl', 'pt', 'ru', 'uk'];
const localeKey = /^[a-z][\w-]*(?:\.[\w-]+)+$/;
const reservedSegments = new Set(['constructor', 'prototype', '__proto__']);

export function phpCatalogs(root, catalogsOnly = false) {
    const args = [path.join(import.meta.dirname, 'audit-php.php'), root];
    if (catalogsOnly) args.push('--catalogs-only');
    const result = spawnSync(process.env.PHP_BIN || 'php', args, { encoding: 'utf8', maxBuffer: 8 * 1024 * 1024 });
    if (result.status !== 0) {
        throw new Error(result.error?.message || result.stderr?.trim() || result.stdout?.trim()
            || `Process ended with ${result.signal ?? result.status}`);
    }
    return JSON.parse(result.stdout);
}

export function phpFrontendEntries(messages) {
    return Object.entries(messages ?? {}).filter(([key]) => key.startsWith('enums.') || key.startsWith('icons.') || key.startsWith('translations.settings.')
        || /^(platform_theme|platform_sections|platform_datasets|platform_quality|seo_admin)\./u.test(key)
        || key.startsWith('translations.machine.errors.')
        || key === 'translations.fields.fallback' || key === 'translations.fields.localized_names');
}

export function isLocaleKey(key) {
    return localeKey.test(key) && !key.split('.').some((segment) => reservedSegments.has(segment));
}

export function hasUserFacingWords(value) {
    return /\p{L}{2}/u.test(value) && !/^[\p{Lu}\d ./_-]+$/u.test(value.trim());
}

function readCatalog(file, locale, errors) {
    const raw = readFileSync(file, 'utf8');
    let data;
    try {
        data = JSON.parse(raw);
    } catch (error) {
        errors.push({ code: 'invalid-json', locale, file, detail: error.message });
        return new Map();
    }

    if (!data || typeof data !== 'object' || Array.isArray(data)) {
        errors.push({ code: 'invalid-catalog', locale, file });
        return new Map();
    }

    const source = ts.parseJsonText(file, raw);
    const entries = source.statements[0].expression.properties;
    const seen = new Set();
    for (const { name } of entries) {
        if (seen.has(name.text)) {
            const line = source.getLineAndCharacterOfPosition(name.getStart(source)).line + 1;
            errors.push({ code: 'duplicate-key', locale, key: name.text, file, line });
        }
        seen.add(name.text);
    }

    for (const [key, value] of Object.entries(data)) {
        if (!isLocaleKey(key)) errors.push({ code: 'invalid-key', locale, key, file });
        if (typeof value !== 'string' || value.trim() === '') {
            errors.push({ code: 'invalid-message', locale, key, file });
            delete data[key];
        }
    }
    return new Map(Object.entries(data));
}

const vueParameters = (message) => [...message.matchAll(/\{([\w$-]+)\}/g)].map(([, name]) => name);
const phpParameters = (message) => [...message.matchAll(/(?<![\w/]):([a-z]\w*)/gi)].map(([, name]) => name.toLowerCase());
const signature = (names) => [...new Set(names)].sort().join(', ');

// Exclude interpolation, addresses and links before comparing text intended for people.
function proseWords(message) {
    return message.replace(/https?:\/\/\S+|[\w.+-]+@[\w.-]+|\{[\w$-]+\}|(?<!\w):[a-z]\w*/giu, ' ')
        .replace(/\bOpen[ -]Graph\b/giu, ' ').replace(/\b(?:AND|OR|NOT)\b/gu, ' ')
        .toLowerCase().match(/\p{L}+/gu) ?? [];
}

const englishCommands = new Set('add apply approve cancel choose clear close continue create delete disable edit enable hide open publish reject reload remove reset retry save search select send show submit update upload view'.split(' '));
const englishConnectives = new Set('the this your with from to of for not please'.split(' '));

function languageFinding(baseWords, translation, locale) {
    const words = proseWords(translation);
    const command = baseWords[0];
    if (englishCommands.has(command) && words.includes(command)) return { code: 'retained-action-word', fragment: command };
    const cyrillic = /\p{Script=Cyrillic}/u;
    const latin = /\p{Script=Latin}/u;
    const [expected, other] = ['ru', 'uk'].includes(locale) ? [cyrillic, latin] : [latin, cyrillic];
    if (!words.some((word) => expected.test(word)) && words.filter((word) => other.test(word)).length >= 3) {
        return { code: 'unexpected-script' };
    }
    const phrase = ' ' + words.join(' ') + ' ';
    for (let index = 1; index < baseWords.length; index++) {
        const left = baseWords[index - 1];
        const right = baseWords[index];
        if (englishConnectives.has(left) || englishConnectives.has(right)) {
            const fragment = left + ' ' + right;
            if (phrase.includes(' ' + fragment + ' ')) return { code: 'retained-source-phrase', fragment };
        }
    }
}

function reportSourceDerivedKeys(english, source, findings) {
    for (const [key, message] of english) {
        const tail = key.split('.').at(-1);
        if (tail.split('-').length < 5) continue;
        const slug = message.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
        if (slug.startsWith(tail)) findings.push({ code: 'source-derived-key', source, key });
    }
}

export function compareCatalogs(catalogs, errors, findings, { php = false } = {}) {
    const english = catalogs.get('en') ?? new Map();
    const parameters = php ? phpParameters : vueParameters;
    const source = php ? 'php' : 'vue';
    const comparisonIssues = php ? findings : errors;
    const counts = {};
    const sourceWords = new Map([...english].map(([key, text]) => [key, proseWords(text)]));
    for (const [locale, messages] of catalogs) {
        let translated = 0;
        let identical = 0;
        for (const [key, base] of english) {
            const message = messages.get(key);
            if (message === undefined) {
                comparisonIssues.push({ code: 'missing-key', source, locale, key });
                continue;
            }
            if (signature(parameters(message)) !== signature(parameters(base))) {
                comparisonIssues.push({
                    code: 'parameter-mismatch', source, locale, key,
                    expected: signature(parameters(base)), actual: signature(parameters(message)),
                });
            }
            if (locale !== 'en' && base.trim() === message.trim() && hasUserFacingWords(base)) {
                identical++;
                findings.push({ code: 'unchanged-copy', source, locale, key });
            } else {
                translated++;
            }
            if (requiredLocales.includes(locale) && locale !== 'en' && base.trim() !== message.trim()) {
                const issue = languageFinding(sourceWords.get(key), message, locale);
                if (issue) findings.push({ ...issue, source, locale, key });
            }
        }
        for (const key of messages.keys()) {
            if (!english.has(key)) comparisonIssues.push({ code: 'unknown-key', source, locale, key });
        }
        counts[locale] = { keys: messages.size, translated, identical };
    }
    reportSourceDerivedKeys(english, source, findings);
    return { keys: english.size, locales: counts };
}

export function loadFrontendCatalogs(directory, errors) {
    const catalogs = new Map(
        readdirSync(directory, { withFileTypes: true })
            .filter((entry) => entry.isFile() && entry.name.endsWith('.json'))
            .map(({ name }) => {
                const locale = name.slice(0, -5);
                return [locale, readCatalog(path.join(directory, name), locale, errors)];
            }).sort(([left], [right]) => left.localeCompare(right)),
    );
    for (const locale of requiredLocales) {
        if (!catalogs.has(locale)) errors.push({ code: 'missing-locale', source: 'vue', locale });
    }
    return catalogs;
}
