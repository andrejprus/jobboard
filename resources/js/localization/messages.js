import { createI18n } from 'vue-i18n/dist/vue-i18n.runtime.esm-bundler.js';

const loaders = import.meta.glob('./locales/*.json', { import: 'default' });
let initialMessages = {};

export function seedInterfaceMessages(messages) {
    initialMessages = messages;
}

const orderedCategories = ['zero', 'one', 'two', 'few', 'many', 'other'];

function messageFunction(message, rules, categories) {
    const forms = message.split(' | ');
    return (context) => {
        const interpolate = (form) => form.replace(/\{([\w-]+)\}/gu, (token, name) => String(context.named(name) ?? token));
        const count = context.named('count');
        if (forms.length === 1 || count == null) return interpolate(message);
        if (forms.length === categories.length) {
            return interpolate(forms[categories.indexOf(rules.select(Number(count)))]);
        }
        return context.plural(forms.map(interpolate));
    };
}

export function messageFunctions(messages, locale = 'en') {
    let rules;
    try {
        rules = new Intl.PluralRules(locale);
    } catch (error) {
        if (!(error instanceof RangeError)) throw error;
        rules = new Intl.PluralRules(locale.split('-')[0]);
    }
    const available = rules.resolvedOptions().pluralCategories;
    const categories = orderedCategories.filter((category) => available.includes(category));
    const source = locale === 'en' ? { ...initialMessages, ...messages } : messages;
    return Object.fromEntries(Object.entries(source)
        .filter(([, value]) => typeof value === 'string' && value.trim())
        .map(([key, value]) => [key, messageFunction(value, rules, categories)]));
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

    return Object.fromEntries(Object.entries({ ...english, ...language, ...region })
        .filter(([key]) => groups.includes(key.split('.')[0])));
}
