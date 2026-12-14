export function browserZone(): string {
    return Intl.DateTimeFormat().resolvedOptions().timeZone || 'UTC';
}

function wallTime(value: Date, zone: string): string {
    const formatter = new Intl.DateTimeFormat('en-GB-u-ca-gregory-nu-latn', {
        timeZone: zone, year: 'numeric', month: '2-digit', day: '2-digit',
        hour: '2-digit', minute: '2-digit', second: '2-digit', hourCycle: 'h23',
    });
    const parts = Object.fromEntries(formatter.formatToParts(value).map(({ type, value }) => [type, value]));
    return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}:${parts.second}`;
}

export function localInput(value: string | Date, zone: string): string {
    return wallTime(new Date(value), zone).slice(0, 16);
}

/** A new appointment must be in the future. Browsers enter whole minutes. */
export function nextInterviewMinute(zone: string): string {
    return localInput(new Date(Date.now() + 60_000), zone);
}

/** Convert the selected zone's wall time to a unique instant. Reject DST gaps and repeated times. */
export function interviewInstant(value: string, zone: string): string | null {
    if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/u.test(value)) return null;
    const target = Date.parse(`${value}:00Z`);
    if (!Number.isFinite(target)) return null;
    try {
        const offsets = new Set([-36, 0, 36].map((hours) => {
            const sample = target + hours * 3600000;
            return Date.parse(wallTime(new Date(sample), zone) + 'Z') - sample;
        }));
        const matches = [...offsets].map((offset) => new Date(target - offset))
            .filter((instant) => localInput(instant, zone) === value);
        return matches.length === 1 ? matches[0].toISOString() : null;
    } catch (issue) {
        if (issue instanceof RangeError) return null;
        throw issue;
    }
}
