import { formatRelative } from '@/localization/format';

const units = [
    ['year', 365 * 86400],
    ['month', 30 * 86400],
    ['day', 86400],
    ['hour', 3600],
    ['minute', 60],
    ['second', 1],
];

export function relativeJobDate(value, locale) {
    const instant = Date.parse(value);
    if (!Number.isFinite(instant)) return '';

    const seconds = (instant - Date.now()) / 1000;
    const [unit, scale] = units.find(([, size]) => Math.abs(seconds) >= size) ?? units.at(-1);
    return formatRelative(Math.round(seconds / scale), unit, locale);
}
