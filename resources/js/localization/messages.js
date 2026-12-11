import { createI18n } from 'vue-i18n/dist/vue-i18n.runtime.esm-bundler.js';
import { applicationName } from './applicationName';
import { formatNumber } from './format';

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
export const vueParameter = /\{([\w-]+)\}/gu;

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

export function numericCount(count) {
    if (typeof count !== 'number' && !(typeof count === 'string' && /^-?(?:\d+(?:\.\d*)?|\.\d+)$/.test(count.trim()))) return null;
    const number = Number(count);
    return Number.isFinite(number) ? number : null;
}

function vueMessage(message, { rules, categories }, locale) {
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
        return form.replace(vueParameter, (token, name) => {
            const value = name === 'appName' ? applicationName() : named(name);
            return (name === 'count' || name === 'n') && typeof value === 'number' && Number.isFinite(value)
                ? formatNumber(value, undefined, locale)
                : String(value ?? token);
        });
    };
}

export function createVueMessage(message, locale) {
    return vueMessage(message, pluralGrammar(locale), locale);
}

export function messageFunctions(messages, locale = 'en', pluralLocales = {}) {
    const grammars = new Map();
    const source = locale === 'en' ? { ...initialMessages, ...messages } : messages;
    return Object.fromEntries(Object.entries(source)
        .filter(([, value]) => typeof value === 'string' && value.trim())
        .map(([key, value]) => {
            const origin = Object.hasOwn(pluralLocales, key) && typeof pluralLocales[key] === 'string' ? pluralLocales[key] : locale;
            if (!grammars.has(origin)) grammars.set(origin, pluralGrammar(origin));
            const render = vueMessage(value, grammars.get(origin), locale);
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
