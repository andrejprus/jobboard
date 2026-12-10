import { JobWorkMode, SalaryTaxType } from '@/generated/enums';
import { formatCurrency, formatCurrencyRange } from '@/localization/format';
import { payPeriods } from './searchFilters';

export const onSiteWorkFormatCode = 'onsite';

const workFormats = {
    [JobWorkMode.Office]: 'jobs.card.onsite', [onSiteWorkFormatCode]: 'jobs.card.onsite',
    [JobWorkMode.Hybrid]: 'jobs.card.hybrid', [JobWorkMode.Remote]: 'jobs.card.remote',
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

export function jobPlace(job: { form?: { location?: unknown } | null; city?: string | null; country?: string | null; location?: string | null }, locale: string): string {
    const location = asJobRecord(job.form?.location);
    const city = (typeof location.city_name === 'string' ? location.city_name.trim() : '') || job.city?.trim();
    const country = (typeof location.country === 'string' ? location.country.trim() : '') || job.country?.trim() || '';
    const countryName = /^[A-Z]{2}$/iu.test(country) ? displayName(locale, 'region', country.toUpperCase()) : country;
    return [...new Set([city, countryName].filter(Boolean))].join(', ') || job.location?.trim() || '';
}

export function publicHttpUrl(value: unknown): string | null {
    if (typeof value !== 'string' || !/^https?:\/\//i.test(value)) return null;
    try {
        const url = new URL(value);
        return ['http:', 'https:'].includes(url.protocol) && !url.username && !url.password ? value : null;
    } catch {
        return null;
    }
}

type Translate = (key: string, fallback?: string, values?: Record<string, string>) => string;

export function jobWorkLabels(type: string | null | undefined, format: string | null | undefined, t: Translate): string[] {
    const legacyFormat = workFormatKey(type?.trim().toLowerCase());
    const formatKey = workFormatKey(format) ?? legacyFormat;
    const labels = [legacyFormat ? '' : type ?? '', formatKey ? t(formatKey) : ''];
    return [...new Set(labels.filter(Boolean))];
}

export function formatJobSalary(
    source: unknown, legacy: string | null | undefined, currency: string | null | undefined,
    locale: string, t: Translate,
): string {
    const salary = asJobRecord(source);
    if ([false, 0, '0'].some((value) => value === salary.visible)) return '';
    const negotiable = [true, 1, '1'].some((value) => value === salary.negotiable) ? t('jobForm.ui.negotiable-salary') : '';
    if (typeof salary.currency !== 'string') {
        const amount = legacy && currency && !legacy.toUpperCase().includes(currency.toUpperCase()) ? legacy + ' ' + currency : legacy;
        return [amount, negotiable].filter(Boolean).join(' · ');
    }
    const decimal = (amount: unknown) => typeof amount === 'number' && Number.isFinite(amount)
        || typeof amount === 'string' && amount.trim() !== '' && Number.isFinite(Number(amount));
    const min = decimal(salary.min);
    const max = decimal(salary.max);
    if (!min && !max) return [legacy, negotiable].filter(Boolean).join(' · ');
    const currencyFormat = { currencyDisplay: 'code', minimumFractionDigits: 0, maximumFractionDigits: 4 } as const;
    const precise = (amount: unknown) => formatCurrency(amount, salary.currency, currencyFormat, locale);
    const range = min && max ? (Number(salary.min) === Number(salary.max) ? precise(salary.min)
        : formatCurrencyRange(salary.min, salary.max, salary.currency, currencyFormat, locale))
        : t(min ? 'jobs.card.salaryFrom' : 'jobs.card.salaryUpTo', undefined, { amount: precise(min ? salary.min : salary.max) });
    const period = payPeriods.find((option) => option === salary.period);
    const basis = salary.basis === SalaryTaxType.Gross ? t('jobs.card.gross') : salary.basis === SalaryTaxType.Net ? t('jobs.card.net') : '';
    return [range, period ? t('jobs.search.salary_period.' + period) : '', basis, negotiable].filter(Boolean).join(' · ');
}
