import { interviewInstant, localInput } from '../clock';

type PeriodInput = { starts_at: string; ends_at: string };
type PeriodErrors = Partial<Record<keyof PeriodInput, 'interviews.form.invalidLocalTime' | 'interviews.form.endAfterStart'>>;

export function schedulePeriod(input: PeriodInput, previous: PeriodInput, zone: string):
    { value: PeriodInput; errors?: never } | { errors: PeriodErrors; value?: never } {
    const instant = (value: string, original: string) => original && localInput(original, zone) === value
        ? original
        : interviewInstant(value, zone);
    const start = instant(input.starts_at, previous.starts_at);
    const end = instant(input.ends_at, previous.ends_at);
    if (!start || !end) {
        return { errors: {
            ...(!start && { starts_at: 'interviews.form.invalidLocalTime' }),
            ...(!end && { ends_at: 'interviews.form.invalidLocalTime' }),
        } };
    }
    if (Date.parse(end) <= Date.parse(start)) return { errors: { ends_at: 'interviews.form.endAfterStart' } };
    return { value: { starts_at: start, ends_at: end } };
}
