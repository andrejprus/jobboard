function localeOf(locale) {
    return locale || globalThis.document?.documentElement.lang || 'en';
}

function formatter(Formatter, locale, options) {
    try {
        return new Formatter(localeOf(locale), options);
    } catch (error) {
        if (!(error instanceof RangeError)) throw error;
        return new Formatter('en', options);
    }
}

export function formatNumber(value, options, locale) {
    return Number.isFinite(Number(value)) && value != null
        ? formatter(Intl.NumberFormat, locale, options).format(value)
        : '';
}

export function formatCurrency(value, currency, options, locale) {
    if (!/^[a-z]{3}$/iu.test(currency ?? '')) {
        return [formatNumber(value, options, locale), currency].filter(Boolean).join(' ');
    }
    return formatNumber(value, { ...options, style: 'currency', currency }, locale);
}

export function formatCurrencyRange(min, max, currency, options, locale) {
    if (/^[a-z]{3}$/iu.test(currency ?? '')) {
        const currencyFormat = formatter(Intl.NumberFormat, locale, { ...options, style: 'currency', currency });
        if (typeof currencyFormat.formatRange === 'function') return currencyFormat.formatRange(Number(min), Number(max));
    }

    return [formatCurrency(min, currency, options, locale), formatCurrency(max, currency, options, locale)].join(' – ');
}

export function formatDate(value, options, locale) {
    if (value == null || value === '') return '';
    const calendarDate = typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/u.test(value);
    const date = new Date(calendarDate ? `${value}T00:00:00Z` : value);
    if (Number.isNaN(date.valueOf()) || (calendarDate && date.toISOString().slice(0, 10) !== value)) return '';
    const formatOptions = calendarDate ? { ...options, timeZone: 'UTC' } : options;
    return formatter(Intl.DateTimeFormat, locale, formatOptions).format(date);
}

export function formatRelative(value, unit, locale) {
    return formatter(Intl.RelativeTimeFormat, locale, { numeric: 'auto' }).format(value, unit);
}
