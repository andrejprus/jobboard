import { CalendarDate, parseDate, type DateValue } from '@internationalized/date';
import { asDay } from '@/utils/calendar';

export interface CalendarEvent {
    date: string;
    count?: number;
    id?: number | string;
    label?: string;
}

export const firstDay = new CalendarDate(1, 1, 1);
export const lastDay = new CalendarDate(9999, 12, 31);

export function calendarDate(value?: string | null) {
    return value && asDay(value) ? parseDate(value) : undefined;
}

export function clampDay(date: DateValue, min: DateValue, max: DateValue) {
    if (date.compare(min) < 0) return min;
    if (date.compare(max) > 0) return max;
    return date;
}

export function monthOptions(year: number, locale: string, min: DateValue, max: DateValue) {
    const formatter = new Intl.DateTimeFormat(locale, { month: 'long', timeZone: 'UTC' });
    return Array.from({ length: 12 }, (_, index) => {
        const month = new CalendarDate(year, index + 1, 1);
        return {
            value: month.month,
            label: formatter.format(month.toDate('UTC')),
            disabled: month.compare(max) > 0 || month.set({ day: 31 }).compare(min) < 0,
        };
    });
}

export function calendarEvents(events: CalendarEvent[], locale: string) {
    const groups = new Map<string, CalendarEvent[]>();
    for (const event of events) {
        const group = groups.get(event.date);
        if (group) group.push(event);
        else groups.set(event.date, [event]);
    }
    const formatter = new Intl.ListFormat(locale);
    return new Map(Array.from(groups, ([day, rows]) => [day, {
        rows,
        count: rows.reduce((total, event) => total + (event.count ?? 1), 0),
        description: formatter.format(rows.flatMap(event => event.label?.trim() ? [event.label] : [])),
    }]));
}
