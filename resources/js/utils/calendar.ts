import { endOfMonth, endOfWeek, parseDate, startOfMonth, startOfWeek } from '@internationalized/date';

const firstDay = '0001-01-01';
const lastDay = '9999-12-31';

export function dayKey(date: Date): string {
    return date.toISOString().slice(0, 10);
}

export function asDay(value: unknown): Date | null {
    if (typeof value !== 'string' || value < firstDay || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return null;
    const date = new Date(value + 'T00:00:00Z');
    return Number.isNaN(date.getTime()) || dayKey(date) !== value ? null : date;
}

type CalendarPeriod = 'day' | 'week' | 'month';

/** Inclusive, date-only limits for a calendar grid in the user's locale. */
export function calendarPeriod(day: string, period: CalendarPeriod, locale: string) {
    if (!asDay(day)) return null;
    const date = parseDate(day);
    if (period === 'month') return { from: startOfMonth(date).toString(), to: endOfMonth(date).toString() };
    if (period === 'week') {
        const from = startOfWeek(date, locale).toString();
        return { from: from < firstDay ? firstDay : from, to: endOfWeek(date, locale).toString() };
    }
    return { from: day, to: day };
}

export function adjacentPeriod(day: string, period: CalendarPeriod, direction: -1 | 1, locale: string) {
    const range = calendarPeriod(day, period, locale);
    if (!range || (direction === -1 ? range.from === firstDay : range.to === lastDay)) return null;
    const step = period === 'month' ? { months: direction } : { days: direction * (period === 'week' ? 7 : 1) };
    const next = parseDate(day).add(step).toString();
    return next < firstDay ? firstDay : next;
}

export function today(): Date {
    const date = new Date();
    return new Date(Date.UTC(date.getFullYear(), date.getMonth(), date.getDate()));
}
