import { createI18n } from 'vue-i18n/dist/vue-i18n.runtime.esm-bundler.js';

const loaders = import.meta.glob('./locales/*.json', { import: 'default' });
let initialMessages = {};

export function seedInterfaceMessages(messages) {
    initialMessages = messages;
}

const orderedCategories = ['zero', 'one', 'two', 'few', 'many', 'other'];
const singularAndOther = ['one', 'other'];
const singularManyOther = ['one', 'many', 'other'];
const slavicCategories = ['one', 'few', 'many', 'other'];
const bundledCategories = {
    de: singularAndOther, en: singularAndOther, et: singularAndOther,
    es: singularManyOther, fr: singularManyOther, it: singularManyOther, pt: singularManyOther,
    lt: slavicCategories, pl: slavicCategories, ru: slavicCategories, uk: slavicCategories,
    lv: ['zero', 'one', 'other'],
};
const vueParameter = /\{([\w-]+)\}/gu;
const laravelParameter = /(?<![\w/:]):([a-z][\w-]*)/giu;
const laravelSelector = /^\s*(?:\{\s*(-?\d+(?:\.\d+)?)\s*\}|\[\s*(-?\d+(?:\.\d+)?|\*)\s*,\s*(-?\d+(?:\.\d+)?|\*)\s*\])/;
const laravelSingular = new Set(['bg', 'da', 'de', 'el', 'en', 'es', 'et', 'fi', 'he', 'hu', 'it', 'nb', 'nl', 'nn', 'no', 'pt', 'sv']);

function pluralGrammar(locale) {
    const language = locale.split('-')[0].toLowerCase();
    let rules;
    try {
        rules = new Intl.PluralRules([locale, 'en']);
    } catch (error) {
        if (!(error instanceof RangeError)) throw error;
        rules = new Intl.PluralRules(/^[a-z]{2,8}$/.test(language) ? [language, 'en'] : 'en');
    }

    // Installed catalogs have a stable branch order, including categories absent in older ICU releases.
    const available = rules.resolvedOptions().pluralCategories;
    const categories = Object.hasOwn(bundledCategories, language)
        ? bundledCategories[language] : orderedCategories.filter((category) => available.includes(category));
    return { rules, categories };
}

function numericCount(count) {
    if (typeof count !== 'number' && !(typeof count === 'string' && /^-?(?:\d+(?:\.\d*)?|\.\d+)$/.test(count.trim()))) return null;
    const number = Number(count);
    return Number.isFinite(number) ? number : null;
}

function vueMessage(message, { rules, categories }) {
    const forms = message.split(' | ');
    return (named) => {
        const count = numericCount(named('count') ?? named('n'));
        let form = message;
        if (forms.length > 1 && count !== null) {
            if (forms.length === categories.length) {
                form = forms[categories.indexOf(rules.select(count))] ?? forms[categories.indexOf('other')];
            } else if (forms.length === 2) {
                form = forms[Math.abs(count) === 1 ? 0 : 1];
            } else {
                form = forms[count === 0 ? 0 : Math.abs(count) === 1 ? 1 : 2];
            }
        }
        return form.replace(vueParameter, (token, name) => String(named(name) ?? token));
    };
}

function laravelPluralIndex(locale, count) {
    const number = Math.abs(count);
    const last = Math.trunc(number) % 10;
    const lastTwo = Math.trunc(number) % 100;
    const slavicOne = last === 1 && lastTwo !== 11;
    const slavicFew = last >= 2 && (lastTwo < 10 || lastTwo >= 20);
    if (laravelSingular.has(locale)) return number === 1 ? 0 : 1;
    switch (locale) {
    case 'fr':
        return number === 0 || number === 1 ? 0 : 1;
    case 'hr':
    case 'ru':
    case 'sr':
    case 'uk':
        return slavicOne ? 0 : slavicFew && last <= 4 ? 1 : 2;
    case 'lt':
        return slavicOne ? 0 : slavicFew ? 1 : 2;
    case 'lv':
        return number === 0 ? 0 : slavicOne ? 1 : 2;
    case 'pl':
        return number === 1 ? 0 : last >= 2 && last <= 4 && (lastTwo < 12 || lastTwo > 14) ? 1 : 2;
    case 'cs':
    case 'sk':
        return number === 1 ? 0 : number >= 2 && number <= 4 ? 1 : 2;
    case 'sl':
        return lastTwo === 1 ? 0 : lastTwo === 2 ? 1 : lastTwo === 3 || lastTwo === 4 ? 2 : 3;
    case 'ro':
        return number === 1 ? 0 : number === 0 || (lastTwo >= 1 && lastTwo < 20) ? 1 : 2;
    case 'ar':
        return number <= 2 && Number.isInteger(number) ? number : lastTwo >= 3 && lastTwo <= 10 ? 3 : lastTwo >= 11 ? 4 : 5;
    default:
        return 0;
    }
}

function laravelMessage(message, locale, plural) {
    const forms = plural ? message.split('|').map((form) => {
        const selector = form.match(laravelSelector);
        if (!selector) return { text: form };
        const [, exact, start, end] = selector;
        return {
            text: form.slice(selector[0].length),
            matches: exact !== undefined
                ? (count) => count === Number(exact)
                : (count) => (start === '*' || count >= Number(start)) && (end === '*' || count <= Number(end)),
        };
    }) : [{ text: message }];

    return (named) => {
        const count = numericCount(named('count'));
        const selected = forms.length > 1 && count !== null
            ? forms.find(({ matches }) => matches?.(count))?.text.trim()
                ?? forms[laravelPluralIndex(locale, count)]?.text ?? forms[0].text
            : message;
        return selected.replace(laravelParameter, (token, name) => {
            const key = name.toLowerCase();
            const value = named(key);
            if (value == null) return token;
            const text = String(value);
            if (name === key) return text;
            if (name === key.toUpperCase()) return text.toUpperCase();
            return name === key.charAt(0).toUpperCase() + key.slice(1) ? text.charAt(0).toUpperCase() + text.slice(1) : token;
        });
    };
}

export function previewMessage(message, locale, format) {
    const laravel = format === 'laravel_message' || format === 'laravel_plural' || (!format && [...message.matchAll(laravelParameter)].length > 0);
    const names = [...new Set([...message.matchAll(laravel ? laravelParameter : vueParameter)]
        .map(([, name]) => laravel ? name.toLowerCase() : name))];
    const plural = laravel ? message.includes('|') && format !== 'laravel_message' : message.includes(' | ');
    const render = laravel ? laravelMessage(message, locale, plural) : vueMessage(message, pluralGrammar(locale));

    return {
        names,
        hasCount: plural || names.includes('count'),
        render: (values, count) => render((name) => {
            if (name === 'count') return count;
            return Object.hasOwn(values, name) ? values[name] : undefined;
        }),
    };
}

export function messageFunctions(messages, locale = 'en', pluralLocales = {}) {
    const grammars = new Map();
    const source = locale === 'en' ? { ...initialMessages, ...messages } : messages;
    return Object.fromEntries(Object.entries(source)
        .filter(([, value]) => typeof value === 'string' && value.trim())
        .map(([key, value]) => {
            const origin = Object.hasOwn(pluralLocales, key) && typeof pluralLocales[key] === 'string' ? pluralLocales[key] : locale;
            if (!grammars.has(origin)) grammars.set(origin, pluralGrammar(origin));
            const render = vueMessage(value, grammars.get(origin));
            return [key, (context) => render(context.named)];
        }));
}

export function createInterfaceI18n() {
    return createI18n({
        legacy: false,
        globalInjection: false,
        locale: 'en',
        fallbackLocale: 'en',
        missingWarn: false,
        fallbackWarn: false,
        messageResolver: (messages, key) => Object.hasOwn(messages, key) ? messages[key] : null,
        messages: { en: messageFunctions(initialMessages) },
    });
}

export function hasBundledMessages(code) {
    return typeof code === 'string' && (
        Object.hasOwn(loaders, `./locales/${code}.json`)
        || Object.hasOwn(loaders, `./locales/${code.split('-')[0]}.json`)
    );
}

export async function bundledMessages(code, groups) {
    const load = (locale) => locale === 'en' && Object.keys(initialMessages).length
        ? initialMessages
        : loaders[`./locales/${locale}.json`]?.() ?? Promise.resolve({});
    const base = code.split('-')[0];
    const [english, language, region] = await Promise.all([
        load('en'),
        base !== 'en' ? load(base) : {},
        base !== code ? load(code) : {},
    ]);

    const entries = {};
    const plural_locales = {};
    for (const [locale, messages] of [['en', english], [base, language], [code, region]]) {
        for (const [key, text] of Object.entries(messages)) {
            if (!groups.includes(key.split('.')[0])) continue;
            entries[key] = text;
            if (locale !== code && text.includes(' | ') && /\{(?:count|n)\}/.test(text)) plural_locales[key] = locale;
            else delete plural_locales[key];
        }
    }
    return { entries, plural_locales };
}
