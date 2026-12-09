export function dayKey(date) {
    return date.toISOString().slice(0, 10);
}

export function asDay(value) {
    if (typeof value !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(value)) return null;
    const date = new Date(value + 'T00:00:00Z');
    return Number.isNaN(date.getTime()) || dayKey(date) !== value ? null : date;
}

export function today() {
    const date = new Date();
    return new Date(Date.UTC(date.getFullYear(), date.getMonth(), date.getDate()));
}

export function offsetDays(date, amount) {
    const result = new Date(date);
    result.setUTCDate(result.getUTCDate() + amount);
    return result;
}

export function startOfMonth(date) {
    return new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth(), 1));
}

export function offsetMonths(date, amount) {
    const month = startOfMonth(date);
    month.setUTCMonth(month.getUTCMonth() + amount);
    const last = new Date(Date.UTC(month.getUTCFullYear(), month.getUTCMonth() + 1, 0));
    month.setUTCDate(Math.min(date.getUTCDate(), last.getUTCDate()));
    return month;
}
