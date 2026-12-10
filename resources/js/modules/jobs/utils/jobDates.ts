import { formatDate } from '@/localization/format';

export function isCalendarDate(value: unknown): boolean {
    return typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/u.test(value);
}

export function deadlineInputValue(value: string | null | undefined): string {
    if (!value) return '';
    if (isCalendarDate(value)) return value + 'T23:59';
    const date = new Date(value);
    if (!Number.isFinite(date.getTime())) return '';
    const localClock = new Date(date.getTime() - date.getTimezoneOffset() * 60_000);
    return localClock.toISOString().slice(0, 16);
}

export function deadlineTimestamp(localValue: string): string | null {
    if (!localValue) return null;
    const date = new Date(localValue);
    return Number.isFinite(date.getTime()) ? date.toISOString() : null;
}

export function formatApplicationDeadline(value: string, locale: string): string {
    return formatDate(value, isCalendarDate(value) ? { dateStyle: 'medium' } : { dateStyle: 'medium', timeStyle: 'short' }, locale);
}
