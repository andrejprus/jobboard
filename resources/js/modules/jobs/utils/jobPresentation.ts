import { formatNumber } from '@/localization/format';
import { payPeriods } from './searchFilters';

const workFormats = {
    office: 'jobs.card.onsite', onsite: 'jobs.card.onsite',
    hybrid: 'jobs.card.hybrid', remote: 'jobs.card.remote',
} as const;

export function workFormatKey(code: string | null | undefined) {
    return code && Object.hasOwn(workFormats, code) ? workFormats[code as keyof typeof workFormats] : undefined;
}

export function asJobRecord(value: unknown): Record<string, unknown> {
    return value !== null && typeof value === 'object' && !Array.isArray(value) ? Object.fromEntries(Object.entries(value)) : {};
}

export function displayName(locale: string, type: 'language' | 'region', code: string): string {
    try {
        return new Intl.DisplayNames(locale, { type }).of(code) ?? code;
    } catch {
        return code;
    }
}

type Translate = (key: string, fallback?: string, values?: Record<string, string>) => string;

export function formatJobSalary(
    source: unknown, legacy: string | null | undefined, currency: string | null | undefined,
    locale: string, t: Translate,
): string {
    const salary = asJobRecord(source);
    if (typeof salary.currency !== 'string') {
        if (!legacy) return '';
        return currency && !legacy.toUpperCase().includes(currency.toUpperCase()) ? legacy + ' ' + currency : legacy;
    }
    const format = (amount: unknown) => typeof amount === 'string' || typeof amount === 'number'
        ? formatNumber(amount, { maximumFractionDigits: 4 }, locale) : '';
    const min = format(salary.min);
    const max = format(salary.max);
    if (!min && !max) return legacy ?? '';
    const range = min && max ? (min === max ? min : min + ' – ' + max)
        : t(min ? 'jobs.card.salaryFrom' : 'jobs.card.salaryUpTo', undefined, { amount: min || max });
    const period = payPeriods.find((option) => option === salary.period);
    const basis = salary.basis === 'gross' ? t('jobs.card.gross') : salary.basis === 'net' ? t('jobs.card.net') : '';
    return [range + ' ' + salary.currency, period ? t('jobs.search.salary_period.' + period) : '', basis].filter(Boolean).join(' · ');
}
