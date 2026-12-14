import { describe, expect, it, vi } from 'vitest';
import { createPinia } from 'pinia';
import { flushPromises, mount } from '@vue/test-utils';
import { calendarPeriod, adjacentPeriod, asDay } from '@/utils/calendar';
import InterviewDateFilters from '@/modules/interviews/components/InterviewDateFilters.vue';
import InterviewForm from '@/modules/interviews/components/InterviewForm.vue';
import InterviewsView from '@/modules/interviews/pages/InterviewsView.vue';
import { InterviewResponse } from '@/generated/enums';
import * as clock from '@/modules/interviews/clock';
import * as interviews from '@/modules/interviews/api';
import { mountPage, seeker } from './helpers';

vi.mock('@/composables/employerWorkspace', () => ({
    useWorkspaceData: (url) => ({
        data: { value: typeof url === 'function' ? null : [{ id: 3, job: { id: 4, title: 'Engineer' }, candidate: { name: 'A' } }] },
        error: {}, loading: {}, hasNext: {},
    }),
}));

const catalogs = import.meta.glob('../../resources/js/localization/locales/*.json', { import: 'default', eager: true });
const calendarKeys = [
    'open', 'previousMonth', 'nextMonth', 'previousYear', 'nextYear', 'chooseMonth', 'chooseYear',
    'today', 'unavailable', 'time', 'chooseDate', 'apply',
];

describe('localized interview calendar periods', () => {
    it('translates each calendar control in every locale', () => {
        for (const [file, messages] of Object.entries(catalogs)) {
            for (const key of calendarKeys) {
                expect(messages['components.calendar.' + key], file + ' ' + key).toMatch(/\S/u);
            }
        }
    });

    it('follows the local first weekday, including a week spanning two years', () => {
        expect(calendarPeriod('2027-01-01', 'week', 'lt')).toEqual({ from: '2026-12-28', to: '2027-01-03' });
        expect(calendarPeriod('2027-01-01', 'week', 'en-US')).toEqual({ from: '2026-12-27', to: '2027-01-02' });
        expect(adjacentPeriod('2026-12-25', 'week', 1, 'lt')).toBe('2027-01-01');
        expect(adjacentPeriod('2027-01-01', 'day', -1, 'lt')).toBe('2026-12-31');
    });

    it('uses the entire displayed month regardless of the initial day and respects leap years', () => {
        expect(calendarPeriod('2028-02-16', 'month', 'lt')).toEqual({ from: '2028-02-01', to: '2028-02-29' });
        expect(calendarPeriod('2026-12-31', 'month', 'lt')).toEqual({ from: '2026-12-01', to: '2026-12-31' });
        expect(calendarPeriod('2026-02-29', 'month', 'lt')).toBeNull();
        expect(asDay('0000-01-01')).toBeNull();
    });

    it('neither rolls over to a different century nor sends an out-of-range ISO date', () => {
        expect(calendarPeriod('0001-01-01', 'week', 'en-US')).toEqual({ from: '0001-01-01', to: '0001-01-06' });
        expect(calendarPeriod('0099-12-31', 'month', 'lt')).toEqual({ from: '0099-12-01', to: '0099-12-31' });
        expect(calendarPeriod('9999-12-31', 'week', 'lt').to).toBe('9999-12-31');
        expect(adjacentPeriod('0001-01-01', 'day', -1, 'lt')).toBeNull();
        expect(adjacentPeriod('9999-12-31', 'day', 1, 'lt')).toBeNull();
        expect(adjacentPeriod('0001-01-08', 'week', -1, 'en-US')).toBe('0001-01-01');
        expect(adjacentPeriod('2028-01-31', 'month', 1, 'lt')).toBe('2028-02-29');
    });

    it('links date limits, permits the same day and removes the bound when the other filter is cleared', async () => {
        const wrapper = mount(InterviewDateFilters, {
            props: { from: '2026-12-31', to: '2027-01-02' }, global: { plugins: [createPinia()] },
        });
        const [from, to] = wrapper.findAll('input[type=date]').map(input => input.element);
        expect(from.max).toBe('2027-01-02');
        expect(to.min).toBe('2026-12-31');
        await wrapper.setProps({ to: '2026-12-31' });
        expect(to.validity.valid).toBe(true);
        await wrapper.setProps({ to: '' });
        expect(from.max).toBe('');
    });

    it('keeps the original meeting zone and source instants while applying local start and end bounds', async () => {
        const interview = {
            title: 'Planning', meeting_url: 'https://meet.example/interview',
            application_id: 3, interview_type: 'online', interviewers: [], timezone: 'Asia/Tokyo',
            starts_at: '2096-12-31T14:30:25Z', ends_at: '2096-12-31T15:40:00Z',
        };
        const wrapper = mount(InterviewForm, {
            props: { interview, applicationId: 3, saving: false, errors: {} },
            global: { plugins: [createPinia()], stubs: { RichEditor: true } },
        });
        const start = wrapper.get('input#interview-start').element;
        const end = wrapper.get('input#interview-end').element;
        expect(start.value).toBe('2096-12-31T23:30');
        expect(end.value).toBe('2097-01-01T00:40');
        expect(start.max).toBe(end.value);
        expect(end.min).toBe(start.value);
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(wrapper.emitted('save')?.[0][0]).toMatchObject({
            starts_at: interview.starts_at, ends_at: interview.ends_at, timezone: interview.timezone,
        });
        await wrapper.get('input#interview-start').setValue('2096-12-31T23:45');
        expect(end.min).toBe('2096-12-31T23:45');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(wrapper.emitted('save')?.[1][0]).toMatchObject({
            starts_at: '2096-12-31T14:45:00.000Z', ends_at: interview.ends_at, timezone: interview.timezone,
        });
        await wrapper.get('input#interview-end').setValue(start.value);
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(wrapper.emitted('save')).toHaveLength(2);
        expect(wrapper.text()).toContain('End time must be after the start.');
    });

    it('sets the first available minute in the meeting zone even when it is already next year', () => {
        vi.useFakeTimers();
        vi.setSystemTime(new Date('2026-12-31T21:59:37Z'));
        expect(clock.nextInterviewMinute('Europe/Vilnius')).toBe('2027-01-01T00:00');
    });

    it('never sends a time in a daylight saving gap and clears the error after a valid candidate proposal', async () => {
        vi.spyOn(clock, 'browserZone').mockReturnValue('America/New_York');
        const row = {
            id: 5, title: 'Planning', status: 'invited', interview_type: 'online', timezone: 'Europe/Vilnius',
            starts_at: '2096-03-10T09:00:00Z', ends_at: '2096-03-10T09:30:00Z',
        };
        vi.spyOn(interviews, 'listCandidateInterviews').mockResolvedValue({ data: [row] });
        const send = vi.spyOn(interviews, 'answerInterview').mockResolvedValue({ data: row });
        const { wrapper } = await mountPage(InterviewsView, {
            path: '/candidate/interviews', user: seeker, stubs: { RecruitmentDocuments: true },
        });
        expect(wrapper.text()).toContain('Europe/Vilnius');
        expect(wrapper.text()).toContain('Times shown in America/New_York');
        await wrapper.findAll('button').find(button => button.text().includes('Propose another time')).trigger('click');
        const input = wrapper.get('input[type=datetime-local]');
        await input.setValue('2096-03-11T02:30');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(send).not.toHaveBeenCalled();
        expect(wrapper.text()).toContain('Choose a time that occurs once');
        await input.setValue('2096-03-11T03:30');
        await wrapper.get('form').trigger('submit');
        await flushPromises();
        expect(wrapper.text()).not.toContain('Choose a time that occurs once');
        expect(send).toHaveBeenCalledWith(row.id, {
            status: InterviewResponse.RescheduleRequested, proposed_at: '2096-03-11T07:30:00.000Z',
        });
    });
});
