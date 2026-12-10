import { describe, expect, it } from 'vitest';
import { interviewInstant, localInput } from '../clock';
import { schedulePeriod } from '../schemas/schedule';

describe('interview wall time', () => {
    it('saves the correct instant for the selected zone and date', () => {
        expect(interviewInstant('2027-01-14T09:30', 'Europe/Vilnius')).toBe('2027-01-14T07:30:00.000Z');
        expect(interviewInstant('2027-07-14T09:30', 'Europe/Vilnius')).toBe('2027-07-14T06:30:00.000Z');
        expect(localInput('2027-07-14T06:30:00Z', 'America/New_York')).toBe('2027-07-14T02:30');
    });

    it('rejects invalid IANA zones, nonexistent times and ambiguous times', () => {
        expect(interviewInstant('2027-03-14T02:30', 'America/New_York')).toBeNull();
        expect(interviewInstant('2027-11-07T01:30', 'America/New_York')).toBeNull();
        expect(interviewInstant('2027-11-07T02:30', 'America/New_York')).toBe('2027-11-07T07:30:00.000Z');
        expect(interviewInstant('2027-01-14T09:30', 'Europe/Unknown')).toBeNull();
    });

    it('checks both fields and preserves the exact instant for unchanged times', () => {
        const previous = { starts_at: '2027-11-07T05:30:25Z', ends_at: '2027-11-07T07:30:12Z' };
        expect(schedulePeriod({ starts_at: '2027-11-07T01:30', ends_at: '2027-11-07T02:30' }, previous, 'America/New_York'))
            .toEqual({ value: previous });
        expect(schedulePeriod({ starts_at: '', ends_at: '' }, previous, 'America/New_York'))
            .toEqual({ errors: { starts_at: 'interviews.form.invalidLocalTime', ends_at: 'interviews.form.invalidLocalTime' } });
        expect(schedulePeriod({ starts_at: '2027-11-07T04:30', ends_at: '2027-11-07T02:30' }, previous, 'America/New_York'))
            .toEqual({ errors: { ends_at: 'interviews.form.endAfterStart' } });
    });
});
