<script setup>
import UiButton from '@/components/ui/UiButton.vue';
import '../../../scss/components/_calendar.scss';
import { useLanguageStore } from '@/stores/language';
import { computed, nextTick, ref, useId, watch } from 'vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiIconButton from '../ui/UiIconButton.vue';
import { asDay, dayKey, offsetDays, offsetMonths, startOfMonth, today } from '../../utils/calendar';

const { text: t } = useLanguageStore();
const props = defineProps({
    modelValue: { type: String, default: undefined },
    initialMonth: { type: String, default: '' },
    events: { type: Array, default: () => [] },
    min: { type: String, default: '' },
    max: { type: String, default: '' },
    locale: { type: [String, Array], default: undefined },
    weekStart: { type: Number, default: 1, validator: (day) => Number.isInteger(day) && day >= 0 && day <= 6 },
    label: String,
    previousLabel: String,
    nextLabel: String,
    size: { type: String, default: 'md' },
    disabled: Boolean,
    readonly: Boolean,
});
const emit = defineEmits(['update:modelValue', 'change', 'month-change', 'event-click']);
const id = useId();
const currentDate = today();
const chosen = ref(null);
const initial = asDay(props.modelValue) ?? asDay(props.initialMonth) ?? currentDate;
const focused = ref(clamp(initial));
const month = ref(startOfMonth(focused.value));
const selected = computed(() => props.modelValue ?? chosen.value);
const eventsByDay = computed(() => {
    const groups = new Map();
    for (const event of props.events) {
        if (!groups.has(event.date)) groups.set(event.date, []);
        groups.get(event.date).push(event);
    }
    return groups;
});
const selectedEvents = computed(() => eventsByDay.value.get(selected.value) ?? []);

const formatter = (options) => new Intl.DateTimeFormat(props.locale, { ...options, timeZone: 'UTC' });
const shortWeekday = computed(() => formatter({ weekday: 'short' }));
const fullWeekday = computed(() => formatter({ weekday: 'long' }));
const monthLabel = computed(() => formatter({ year: 'numeric', month: 'long' }).format(month.value));
const fullDate = computed(() => formatter({ dateStyle: 'full' }));
const dayNumbers = computed(() => new Intl.NumberFormat(props.locale));
const eventList = computed(() => new Intl.ListFormat(props.locale));
const days = computed(() => {
    const weekday = (month.value.getUTCDay() - props.weekStart + 7) % 7;
    const first = offsetDays(month.value, -weekday);
    return Array.from({ length: 42 }, (_, index) => {
        const date = offsetDays(first, index);
        const key = dayKey(date);
        const events = eventsByDay.value.get(key);
        const labels = events?.map(({ label }) => label).filter((label) => typeof label === 'string' && label.trim());
        return {
            date, key, count: events?.reduce((total, event) => total + (event.count ?? 1), 0),
            description: labels?.length ? eventList.value.format(labels) : '',
            inMonth: date.getUTCMonth() === month.value.getUTCMonth(), disabled: !available(date),
        };
    });
});
const weeks = computed(() => Array.from({ length: 6 }, (_, index) => days.value.slice(index * 7, index * 7 + 7)));
const canPrevious = computed(() => !props.disabled && (!props.min || dayKey(offsetDays(month.value, -1)) >= props.min));
const canNext = computed(() => !props.disabled && (!props.max || dayKey(offsetMonths(month.value, 1)) <= props.max));

function available(date) {
    const key = dayKey(date);
    return !props.disabled && (!props.min || key >= props.min) && (!props.max || key <= props.max);
}

function clamp(date) {
    const min = asDay(props.min);
    const max = asDay(props.max);
    if (min && date < min) return min;
    if (max && date > max) return max;
    return date;
}

function go(date, focus = false) {
    const target = clamp(date);
    focused.value = target;
    const start = startOfMonth(target);
    if (Number(start) !== Number(month.value)) {
        month.value = start;
        emit('month-change', dayKey(start));
    }

    if (focus) nextTick(() => document.getElementById(`${id}-${dayKey(target)}`)?.focus());
}

watch(() => props.modelValue, (value) => {
    const target = asDay(value);
    if (target) go(target);
});

function select(date) {
    if (props.readonly || !available(date)) return;
    const value = dayKey(date);
    chosen.value = value;
    go(date, true);
    emit('update:modelValue', value);
    emit('change', value);
}

function keydown(event, date) {
    const relativeDay = (date.getUTCDay() - props.weekStart + 7) % 7;
    const right = getComputedStyle(event.currentTarget).direction === 'rtl' ? -1 : 1;
    const target = {
        ArrowLeft: () => offsetDays(date, -right),
        ArrowRight: () => offsetDays(date, right),
        ArrowUp: () => offsetDays(date, -7),
        ArrowDown: () => offsetDays(date, 7),
        Home: () => offsetDays(date, -relativeDay),
        End: () => offsetDays(date, 6 - relativeDay),
        PageUp: () => offsetMonths(date, event.shiftKey ? -12 : -1),
        PageDown: () => offsetMonths(date, event.shiftKey ? 12 : 1),
    }[event.key];
    if (!target || props.disabled) return;
    event.preventDefault();
    go(target(), true);
}
</script>

<template>
  <section class="ui-calendar" :data-size="size" :aria-label="label ?? t('components.calendar.label')">
    <div class="ui-calendar-header">
      <UiIconButton :label="previousLabel ?? t('components.calendar.previousMonth')" variant="ghost" size="sm" :disabled="!canPrevious" @click="go(offsetMonths(focused, -1))">
        <UiIcon name="chevron-left" size="button" class="rtl:rotate-180" />
      </UiIconButton>
      <h2 :id="id + '-month'" aria-live="polite">{{ monthLabel }}</h2>
      <UiIconButton :label="nextLabel ?? t('components.calendar.nextMonth')" variant="ghost" size="sm" :disabled="!canNext" @click="go(offsetMonths(focused, 1))">
        <UiIcon name="chevron-right" size="button" class="rtl:rotate-180" />
      </UiIconButton>
    </div>

    <table class="ui-calendar-table" role="grid" :aria-labelledby="id + '-month'" :aria-readonly="readonly || undefined">
      <thead>
        <tr><th v-for="day in weeks[0]" :key="day.key" scope="col" :aria-label="fullWeekday.format(day.date)">{{ shortWeekday.format(day.date) }}</th></tr>
      </thead>
      <tbody>
        <tr v-for="week in weeks" :key="week[0].key">
          <td v-for="day in week" :key="day.key" role="gridcell" :aria-selected="selected === day.key" :data-outside-month="!day.inMonth || undefined">
            <UiButton unstyled :id="`${id}-${day.key}`" type="button" class="ui-calendar-day" :data-date="day.key" :data-selected="selected === day.key"
              :data-has-events="day.count > 0 || undefined"
              :tabindex="day.key === dayKey(focused) ? 0 : -1" :disabled="day.disabled" :aria-label="fullDate.format(day.date)"
              :aria-describedby="day.description ? `${id}-events-${day.key}` : undefined"
              :aria-current="day.key === dayKey(currentDate) ? 'date' : undefined"
              @keydown="keydown($event, day.date)" @click="select(day.date)">
              <UiIcon name="calendar" size="inline" /> <slot name="day" :day="day">{{ dayNumbers.format(day.date.getUTCDate()) }}</slot>
            </UiButton>
            <span v-if="day.count" class="ui-calendar-event-count" aria-hidden="true">{{ dayNumbers.format(day.count) }}</span>
            <span v-if="day.description" :id="`${id}-events-${day.key}`" class="sr-only">{{ day.description }}</span>
          </td>
        </tr>
      </tbody>
    </table>

    <ul v-if="selectedEvents.length" class="ui-calendar-events">
      <li v-for="event in selectedEvents" :key="event.id ?? event.label">
        <slot name="event" :event="event">
          <UiButton unstyled type="button" class="ui-calendar-event" :disabled="disabled || readonly" @click="emit('event-click', event)"><UiIcon name="calendar" size="inline" /> {{ event.label }}</UiButton>
        </slot>
      </li>
    </ul>
  </section>
</template>
