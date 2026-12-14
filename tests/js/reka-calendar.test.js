import { afterEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia } from 'pinia';
import { useLanguageStore } from '@/stores/language';
import UiCalendar from '@/components/data-display/UiCalendar.vue';

let calendar;
function render(props) {
    calendar = mount(UiCalendar, { props, attachTo: document.body, global: { plugins: [createPinia()] } });
}
const day = key => calendar.get(`[data-date="${key}"]`);
const action = name => calendar.get(`[data-calendar-action="${name}"]`);
const active = () => calendar.get('[data-date][tabindex="0"]').attributes('data-date');
async function keydown(key, options) {
    await day(active()).trigger('keydown', { key, ...options });
    await flushPromises();
}

afterEach(() => {
    calendar?.unmount();
    document.documentElement.removeAttribute('dir');
    vi.useRealTimers();
});

describe('Reka calendar', () => {
    it('uses the language store and locale-specific first day, updates labels reactively, and respects a custom week start', async () => {
        render({ initialMonth: '2026-12-30' });
        const language = useLanguageStore();
        language.current = 'en-US';
        await flushPromises();
        expect(calendar.get('th').attributes('aria-label')).toBe('Sunday');
        expect(calendar.get('[role="grid"]').attributes('aria-labelledby')).toBeTruthy();
        expect(day('2026-12-30').attributes('aria-label')).toContain('December');
        language.current = 'lt';
        await flushPromises();
        expect(calendar.get('th').attributes('aria-label')).toBe('pirmadienis');
        expect(calendar.get('option:checked').text()).toBe('gruodis');
        expect(day('2026-12-30').attributes('aria-label')).toContain('gruodžio');
        await calendar.setProps({ weekStart: 6 });
        expect(calendar.get('th').attributes('aria-label')).toBe('šeštadienis');
    });

    it('moves between years without changing the model until selected, respecting both month edges', async () => {
        render({ modelValue: '2026-12-31', min: '2026-12-22', max: '2027-01-04', nextLabel: 'Forward' });
        expect(action('next-month').attributes('aria-label')).toBe('Forward');
        expect(action('previous-month').element.disabled).toBe(true);
        expect(action('previous-year').element.disabled).toBe(true);
        await action('next-month').trigger('click');
        expect(calendar.emitted('month-change')).toEqual([['2027-01-01']]);
        expect(calendar.emitted('change')).toBeUndefined();
        expect(action('next-month').element.disabled).toBe(true);
        expect(action('next-year').element.disabled).toBe(true);
        expect(day('2027-01-05').element.disabled).toBe(true);
        await action('previous-year').trigger('click');
        expect(active()).toBe('2026-12-22');
        await action('next-year').trigger('click');
        expect(active()).toBe('2027-01-04');
        await day('2027-01-04').trigger('click');
        expect(calendar.emitted('change')).toEqual([['2027-01-04']]);
    });

    it('jumps to a typed year and a selected month, clamping leap day and restoring a malformed year', async () => {
        render({ initialMonth: '2024-02-29' });
        const year = calendar.get('[data-calendar-year]');
        await year.setValue('2001');
        await year.trigger('keydown', { key: 'Enter' });
        expect(active()).toBe('2001-02-28');
        await year.setValue('abcd');
        await year.trigger('change');
        expect(year.element.value).toBe('2001');
        await calendar.get('[data-calendar-month]').setValue('12');
        expect(active()).toBe('2001-12-28');
        expect(calendar.emitted('change')).toBeUndefined();
    });

    it('updates the visible interview month before applying the selected adjacent day', async () => {
        const order = [];
        render({
            initialMonth: '2026-12-01',
            'onMonthChange': month => order.push(['month', month]),
            onChange: day => order.push(['day', day]),
        });
        await day('2027-01-02').trigger('click');
        expect(order).toEqual([['month', '2027-01-01'], ['day', '2027-01-02']]);
        expect(document.activeElement.dataset.date).toBe('2027-01-02');
        expect(calendar.get('[aria-selected="true"] button').attributes('data-date')).toBe('2027-01-02');
    });

    it('announces excluded dates, prevents selection and still allows keyboard traversal to the next valid day', async () => {
        render({ modelValue: '2026-12-31', initialFocus: true, isDateUnavailable: key => key === '2027-01-01' });
        expect(document.activeElement.dataset.date).toBe('2026-12-31');
        await keydown('ArrowRight');
        const holiday = day('2027-01-01');
        expect(holiday.attributes('aria-disabled')).toBe('true');
        expect(holiday.attributes('data-unavailable')).toBeDefined();
        expect(document.getElementById(holiday.attributes('aria-describedby'))?.textContent.trim()).toBeTruthy();
        await holiday.trigger('click');
        await keydown('Enter');
        expect(calendar.emitted('update:modelValue')).toBeUndefined();
        await keydown('ArrowRight');
        expect(document.activeElement.dataset.date).toBe('2027-01-02');
        await keydown(' ');
        expect(calendar.emitted('update:modelValue')).toEqual([['2027-01-02']]);
        await calendar.setProps({ isDateUnavailable: () => false });
        expect(day('2027-01-01').attributes('aria-disabled')).toBeUndefined();
    });

    it('supports Home, End, page navigation, shift-year and dynamically changing writing direction', async () => {
        render({ initialMonth: '2024-02-29', locale: 'en-GB' });
        await keydown('PageDown', { shiftKey: true });
        expect(active()).toBe('2025-02-28');
        await keydown('PageUp');
        expect(active()).toBe('2025-01-28');
        await keydown('Home');
        expect(active()).toBe('2025-01-27');
        await keydown('End');
        expect(active()).toBe('2025-02-02');
        document.documentElement.dir = 'rtl';
        await flushPromises();
        await keydown('ArrowLeft');
        expect(document.activeElement.dataset.date).toBe('2025-02-03');
        expect(calendar.emitted('change')).toBeUndefined();
    });

    it('shows local today, preserves event descriptions and honors read-only, empty and disabled states', async () => {
        vi.useFakeTimers({ toFake: ['Date'] });
        vi.setSystemTime(new Date(2026, 11, 31, 23, 55));
        const event = { date: '2026-12-31', id: 1, count: 3, label: 'Interviews' };
        render({ events: [event], initialMonth: '2027-03-15' });
        await action('today').trigger('click');
        expect(day(event.date).attributes('aria-current')).toBe('date');
        expect(calendar.get('.ui-calendar-event-count').text()).toBe('3');
        await calendar.get('.ui-calendar-event').trigger('click');
        expect(calendar.emitted('event-click')).toEqual([[event]]);
        await calendar.setProps({ readonly: true });
        await day('2026-12-30').trigger('click');
        expect(calendar.emitted('change')).toEqual([['2026-12-31']]);
        expect(calendar.get('.ui-calendar-event').element.disabled).toBe(true);
        await calendar.setProps({ readonly: false, min: '2027-01-03', max: '2027-01-01' });
        expect(calendar.findAll('button:not(:disabled)')).toHaveLength(0);
        await calendar.setProps({ min: undefined, max: undefined, disabled: true });
        expect(calendar.findAll('button:not(:disabled)')).toHaveLength(0);
    });

    it('preserves the ISO year at both ends of native four-digit dates without repeated cells', async () => {
        render({ modelValue: '0001-01-01' });
        expect(action('previous-month').element.disabled).toBe(true);
        await keydown('ArrowLeft');
        expect(active()).toBe('0001-01-01');
        await calendar.setProps({ modelValue: '9999-12-31' });
        expect(action('next-month').element.disabled).toBe(true);
        expect(calendar.findAll('[data-date="9999-12-31"]')).toHaveLength(1);
        await keydown('ArrowRight');
        expect(active()).toBe('9999-12-31');
    });

    it('changes month for horizontal swipes only', async () => {
        render({ initialMonth: '2026-12-15' });
        const swipe = async (x, y) => {
            const grid = calendar.get('[role="grid"]');
            await grid.trigger('touchstart', { touches: [{ clientX: 200, clientY: 200 }] });
            await grid.trigger('touchend', { touches: [], changedTouches: [{ clientX: x, clientY: y }] });
        };
        await swipe(190, 100);
        expect(calendar.emitted('month-change')).toBeUndefined();
        await swipe(50, 201);
        expect(calendar.emitted('month-change')).toEqual([['2027-01-01']]);
    });
});
