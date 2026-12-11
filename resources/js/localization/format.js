import { shallowRef } from 'vue';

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

export const DATE_FORMAT_OPTIONS = Object.freeze([
    'year_month_day_dash', 'day_month_year_dot', 'day_month_year_slash',
    'month_day_year_slash', 'year_month_day_slash',
]);

const DEFAULT_DATE_FORMATS = Object.freeze({
    en: 'month_day_year_slash', lt: 'year_month_day_dash', lv: 'day_month_year_dot', et: 'day_month_year_dot',
    pl: 'day_month_year_dot', ru: 'day_month_year_dot', uk: 'day_month_year_dot', de: 'day_month_year_dot',
    fr: 'day_month_year_slash', es: 'day_month_year_slash', it: 'day_month_year_slash', pt: 'day_month_year_slash',
});

const DATE_FORMAT_PATTERNS = Object.freeze({
    year_month_day_dash: 'yyyy-MM-dd',
    day_month_year_dot: 'dd.MM.yyyy',
    day_month_year_slash: 'dd/MM/yyyy',
    month_day_year_slash: 'MM/dd/yyyy',
    year_month_day_slash: 'yyyy/MM/dd',
});

const dateFormats = shallowRef({});

export function setDateFormats(formats) {
    if (!formats || typeof formats !== 'object' || Array.isArray(formats)) return;
    dateFormats.value = Object.fromEntries(Object.entries(formats).filter(([locale, format]) =>
        /^[a-z]{2,3}(?:-[a-z0-9]{2,8})*$/iu.test(locale) && DATE_FORMAT_OPTIONS.includes(format)));
}

export function getDateFormats() {
    return { ...dateFormats.value };
}

function datePattern(locale) {
    const normalized = localeOf(locale);
    const format = dateFormats.value[normalized] ?? dateFormats.value[normalized.split('-')[0]]
        ?? DEFAULT_DATE_FORMATS[normalized.split('-')[0]] ?? 'day_month_year_slash';
    return DATE_FORMAT_PATTERNS[format];
}

function formattedDateParts(date, locale, timeZone) {
    const parts = formatter(Intl.DateTimeFormat, locale, {
        year: 'numeric', month: 'numeric', day: 'numeric', timeZone,
    }).formatToParts(date);
    const values = Object.fromEntries(parts.filter(({ type }) => ['year', 'month', 'day'].includes(type))
        .map(({ type, value }) => [type, value]));
    if (!values.year || !values.month || !values.day) return null;
    const digits = formatter(Intl.NumberFormat, locale, { useGrouping: false, minimumIntegerDigits: 2 });
    const yearDigits = formatter(Intl.NumberFormat, locale, { useGrouping: false, minimumIntegerDigits: 4 });
    return {
        year: yearDigits.format(Number(values.year)),
        month: digits.format(Number(values.month)),
        day: digits.format(Number(values.day)),
    };
}

function customDateTime(date, locale, options, pattern) {
    const parts = formattedDateParts(date, locale, options?.timeZone);
    if (!parts) return formatter(Intl.DateTimeFormat, locale, options).format(date);
    const dateText = pattern.replace(/yyyy|MM|dd/gu, (token) => ({ yyyy: parts.year, MM: parts.month, dd: parts.day })[token]);
    const showsTime = options?.timeStyle || ['hour', 'minute', 'second'].some((key) => options?.[key] !== undefined);
    if (!showsTime) return dateText;

    const displayOptions = { ...options };
    delete displayOptions.dateStyle;
    delete displayOptions.year;
    delete displayOptions.month;
    delete displayOptions.day;
    delete displayOptions.weekday;
    const withDate = formatter(Intl.DateTimeFormat, locale, options).formatToParts(date);
    const dateIndexes = withDate.map(({ type }, index) => ['year', 'month', 'day', 'month'].includes(type) ? index : -1).filter((index) => index >= 0);
    const timeIndex = withDate.findIndex(({ type }) => ['hour', 'minute', 'second', 'dayPeriod', 'timeZoneName'].includes(type));
    if (!dateIndexes.length || timeIndex < 0) {
        return `${dateText} ${formatter(Intl.DateTimeFormat, locale, displayOptions).format(date)}`;
    }
    const dateEnd = Math.max(...dateIndexes);
    const connector = withDate.slice(dateEnd + 1, timeIndex).map(({ value }) => value).join('');
    const time = withDate.slice(timeIndex).map(({ value }) => value).join('');
    return `${dateText}${connector || ' '}${time}`;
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
    const hasCompleteDate = options?.dateStyle !== undefined
        || (options?.year !== undefined && options?.month !== undefined && options?.day !== undefined);
    if (hasCompleteDate) return customDateTime(date, locale, formatOptions, datePattern(locale));
    return formatter(Intl.DateTimeFormat, locale, formatOptions).format(date);
}

export const DATE_FORMAT_PREVIEW = Object.freeze({
    year_month_day_dash: '2026-03-15',
    day_month_year_dot: '15.03.2026',
    day_month_year_slash: '15/03/2026',
    month_day_year_slash: '03/15/2026',
    year_month_day_slash: '2026/03/15',
});

export function formatRelative(value, unit, locale) {
    return formatter(Intl.RelativeTimeFormat, locale, { numeric: 'auto' }).format(value, unit);
}
