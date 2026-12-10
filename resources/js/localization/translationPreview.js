import { createVueMessage, numericCount, vueParameter } from './messages';

const laravelParameter = /(?<![\w/:]):([a-z][\w-]*)/giu;
const laravelSelector = /^\s*(?:\{\s*(-?\d+(?:\.\d+)?)\s*\}|\[\s*(-?\d+(?:\.\d+)?|\*)\s*,\s*(-?\d+(?:\.\d+)?|\*)\s*\])/;
const laravelSingularLocales = new Set(['bg', 'da', 'de', 'el', 'en', 'es', 'et', 'fi', 'he', 'hu', 'it', 'nb', 'nl', 'nn', 'no', 'pt', 'sv']);

// Laravel's MessageSelector uses its own positional rules for installed language codes.
function laravelPluralIndex(locale, count) {
    const number = Math.abs(count);
    const last = Math.trunc(number) % 10;
    const lastTwo = Math.trunc(number) % 100;
    const slavicOne = last === 1 && lastTwo !== 11;
    const slavicFew = last >= 2 && (lastTwo < 10 || lastTwo >= 20);
    if (laravelSingularLocales.has(locale)) return number === 1 ? 0 : 1;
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
        if (lastTwo === 1 || lastTwo === 2) return lastTwo - 1;
        return lastTwo === 3 || lastTwo === 4 ? 2 : 3;
    case 'ro':
        return number === 1 ? 0 : number === 0 || (lastTwo >= 1 && lastTwo < 20) ? 1 : 2;
    case 'ar':
        if (number <= 2 && Number.isInteger(number)) return number;
        if (lastTwo >= 3 && lastTwo <= 10) return 3;
        return lastTwo >= 11 ? 4 : 5;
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
    const render = laravel ? laravelMessage(message, locale, plural) : createVueMessage(message, locale);

    return {
        names,
        hasCount: plural || names.includes('count'),
        render: (values, count) => render((name) => {
            if (name === 'count') return numericCount(count);
            return Object.hasOwn(values, name) ? values[name] : undefined;
        }),
    };
}
