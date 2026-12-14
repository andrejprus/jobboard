<script setup lang="ts">
import { computed, nextTick, onMounted, onUnmounted, provide, ref, shallowRef, useId, watch } from 'vue';
import { getLocalTimeZone, isSameMonth, today, type DateValue } from '@internationalized/date';
import {
    CalendarCell, CalendarCellTrigger, CalendarGrid, CalendarGridBody, CalendarGridHead, CalendarGridRow,
    CalendarHeadCell, CalendarHeader, CalendarHeading, CalendarNext, CalendarPrev, CalendarRoot,
} from 'reka-ui';
import FormInput from '@/components/forms/FormInput.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import { formFieldKey, selectSearchKey } from '@/components/forms/formContext';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIconButton from '@/components/ui/UiIconButton.vue';
import { useLanguageStore } from '@/stores/language';
import { calendarDate, calendarEvents, clampDay, firstDay, lastDay, monthOptions, type CalendarEvent } from './calendar';
import '../../../scss/components/_calendar.scss';

const props = withDefaults(defineProps<{
    modelValue?: string | null;
    initialMonth?: string;
    initialFocus?: boolean;
    events?: CalendarEvent[];
    min?: string;
    max?: string;
    locale?: string | string[];
    weekStart?: 0 | 1 | 2 | 3 | 4 | 5 | 6;
    label?: string;
    previousLabel?: string;
    nextLabel?: string;
    size?: string;
    disabled?: boolean;
    readonly?: boolean;
    isDateUnavailable?: (day: string) => boolean;
}>(), { events: () => [], size: 'md' });
const emit = defineEmits<{
    'update:modelValue': [day: string];
    'change': [day: string];
    'month-change': [month: string];
    'event-click': [event: CalendarEvent];
}>();

// The calendar's navigation must never inherit the enclosing form field's name or validation.
provide(formFieldKey, null);
provide(selectSearchKey, null);
const language = useLanguageStore();
const { text: t } = language;
const id = useId();
const locale = computed(() => Intl.DateTimeFormat(props.locale ?? language.current).resolvedOptions().locale);
const direction = ref<'ltr' | 'rtl'>('ltr');
const currentDate = today(getLocalTimeZone());
const minimum = computed(() => calendarDate(props.min) ?? firstDay);
const maximum = computed(() => calendarDate(props.max) ?? lastDay);
const emptyRange = computed(() => minimum.value.compare(maximum.value) > 0);
const blocked = computed(() => props.disabled || emptyRange.value);
const chosen = ref<string>();
const selected = computed(() => calendarDate(props.modelValue === undefined ? chosen.value : props.modelValue));
const anchor = shallowRef(clamp(selected.value ?? calendarDate(props.initialMonth) ?? currentDate));
const year = ref(String(anchor.value.year));
const months = computed(() => monthOptions(anchor.value.year, locale.value, minimum.value, maximum.value));
const eventsByDay = computed(() => calendarEvents(props.events, locale.value));
const selectedEvents = computed(() => selected.value && eventsByDay.value.get(selected.value.toString())?.rows);
const weekday = computed(() => new Intl.DateTimeFormat(locale.value, { weekday: 'long', timeZone: 'UTC' }));
const numbers = computed(() => new Intl.NumberFormat(locale.value));
const previousMonth = computed(() => props.previousLabel ?? t('components.calendar.previousMonth'));
const nextMonth = computed(() => props.nextLabel ?? t('components.calendar.nextMonth'));
const previousYear = computed(() => t('components.calendar.previousYear'));
const nextYear = computed(() => t('components.calendar.nextYear'));

function clamp(value: DateValue) {
    return clampDay(value, minimum.value, maximum.value);
}

function unavailable(value: DateValue) {
    return props.isDateUnavailable?.(value.toString()) ?? false;
}

function navigate(value: DateValue) {
    const target = clamp(value);
    const changed = !isSameMonth(anchor.value, target);
    anchor.value = target;
    year.value = String(target.year);
    if (changed) emit('month-change', target.set({ day: 1 }).toString());
}

function jumpYear(event: Event) {
    if (!(event.currentTarget instanceof HTMLInputElement)) return;
    const input = event.currentTarget;
    const target = Number(input.value);
    if (/^\d{1,4}$/.test(input.value) && target > 0) {
        navigate(anchor.value.set({ year: target }));
        if (event.type === 'keydown') nextTick(focusDay);
    }
    year.value = String(anchor.value.year);
    input.value = year.value;
}

const priorYear = (date: DateValue) => date.subtract({ years: 1 });
const followingYear = (date: DateValue) => date.add({ years: 1 });

function focusDay() {
    document.getElementById(`${id}-${anchor.value}`)?.focus({ preventScroll: true });
}

function select(value?: DateValue) {
    if (!value || blocked.value || props.readonly || unavailable(value) || clamp(value).compare(value)) return;
    const day = value.toString();
    chosen.value = day;
    navigate(value);
    emit('update:modelValue', day);
    emit('change', day);
    nextTick(focusDay);
}

function days(week: DateValue[], month: DateValue) {
    return week.map(value => {
        const key = value.toString();
        const events = eventsByDay.value.get(key);
        return {
            value, key, date: value.toDate('UTC'), inMonth: isSameMonth(value, month),
            disabled: blocked.value || value.compare(minimum.value) < 0 || value.compare(maximum.value) > 0,
            count: events?.count, description: events?.description,
        };
    });
}

watch(selected, value => { if (value) navigate(value); });
watch([minimum, maximum], () => navigate(anchor.value));
watch(() => props.initialMonth, value => {
    const target = calendarDate(value);
    if (target && !isSameMonth(target, anchor.value)) navigate(target);
});

let observation: MutationObserver;
onMounted(() => {
    const sync = () => { direction.value = document.documentElement.dir === 'rtl' ? 'rtl' : 'ltr'; };
    sync();
    observation = new MutationObserver(sync);
    observation.observe(document.documentElement, { attributeFilter: ['dir'] });
    if (props.initialFocus && !blocked.value) focusDay();
});
onUnmounted(() => observation.disconnect());

let start: Touch | undefined;
function swipe(event: TouchEvent) {
    const from = start;
    start = undefined;
    if (!from || blocked.value || event.touches.length) return;
    const { clientX, clientY } = event.changedTouches[0];
    const distance = from.clientX - clientX;
    if (Math.abs(distance) < 48 || Math.abs(distance) < 2 * Math.abs(clientY - from.clientY)) return;
    navigate(anchor.value.add({ months: Math.sign(distance) * (direction.value === 'rtl' ? -1 : 1) }));
}
</script>

<template>
    <CalendarRoot v-slot="{ grid, weekDays }" as="section" class="ui-calendar" :data-size="size"
        :calendar-label="label ?? t('components.calendar.label')" :locale="locale" :dir="direction" :week-starts-on="weekStart"
        :model-value="selected ?? null" :placeholder="anchor" :min-value="minimum" :max-value="maximum"
        :is-date-unavailable="unavailable" :readonly="readonly" :disabled="blocked" prevent-deselect
        :fixed-weeks="!isSameMonth(anchor, lastDay)" weekday-format="short"
        @update:model-value="select" @update:placeholder="navigate">
        <CalendarHeader class="ui-calendar-header">
            <CalendarHeading :id="id + '-month'" class="sr-only" aria-live="polite" aria-atomic="true" />
            <div class="ui-calendar-jump">
                <FormSelect :model-value="anchor.month" :options="months" :clearable="false" :disabled="blocked"
                    icon="calendar" data-calendar-month :aria-label="t('components.calendar.chooseMonth')"
                    @update:model-value="navigate(anchor.set({ month: $event }))" />
                <FormInput v-model="year" :clearable="false" :disabled="blocked" icon="calendar" data-calendar-year
                    inputmode="numeric" maxlength="4" autocomplete="off" :aria-label="t('components.calendar.chooseYear')"
                    @change="jumpYear" @keydown.enter.prevent.stop="jumpYear" />
            </div>
            <div class="ui-calendar-navigation">
                <CalendarPrev as-child :prev-page="priorYear" v-slot="{ disabled: inactive }">
                    <UiIconButton icon="lucide:chevrons-left" :label="previousYear" :aria-label="previousYear"
                        data-calendar-action="previous-year" variant="ghost" size="sm" :disabled="inactive || anchor.year <= minimum.year" />
                </CalendarPrev>
                <CalendarPrev as-child v-slot="{ disabled: inactive }">
                    <UiIconButton icon="chevron-left" :label="previousMonth" :aria-label="previousMonth"
                        data-calendar-action="previous-month" variant="ghost" size="sm" :disabled="inactive || isSameMonth(anchor, minimum)" />
                </CalendarPrev>
                <UiButton icon="availability" data-calendar-action="today" size="sm" variant="secondary"
                    :disabled="blocked || readonly || unavailable(currentDate) || clamp(currentDate).compare(currentDate) !== 0"
                    :aria-label="t('components.calendar.today')" @click="select(currentDate)">
                    <span>{{ t('components.calendar.today') }}</span>
                </UiButton>
                <CalendarNext as-child v-slot="{ disabled: inactive }">
                    <UiIconButton icon="chevron-right" :label="nextMonth" :aria-label="nextMonth"
                        data-calendar-action="next-month" variant="ghost" size="sm" :disabled="inactive || isSameMonth(anchor, maximum)" />
                </CalendarNext>
                <CalendarNext as-child :next-page="followingYear" v-slot="{ disabled: inactive }">
                    <UiIconButton icon="lucide:chevrons-right" :label="nextYear" :aria-label="nextYear"
                        data-calendar-action="next-year" variant="ghost" size="sm" :disabled="inactive || anchor.year >= maximum.year" />
                </CalendarNext>
            </div>
        </CalendarHeader>

        <CalendarGrid v-for="month in grid" :key="month.value.toString()" class="ui-calendar-table" role="grid" :aria-labelledby="id + '-month'"
            @touchstart.passive="start = $event.touches.length === 1 ? $event.touches[0] : undefined" @touchend.passive="swipe">
            <CalendarGridHead>
                <CalendarGridRow>
                    <CalendarHeadCell v-for="(day, index) in weekDays" :key="index" scope="col"
                        :aria-label="weekday.format(month.rows[0][index].toDate('UTC'))">{{ day }}</CalendarHeadCell>
                </CalendarGridRow>
            </CalendarGridHead>
            <CalendarGridBody>
                <CalendarGridRow v-for="week in month.rows" :key="week[0].toString()">
                    <CalendarCell v-for="day in days(week, month.value)" :key="day.key" :date="day.value"
                        :aria-selected="selected?.toString() === day.key" :data-outside-month="!day.inMonth || undefined">
                        <CalendarCellTrigger v-slot="{ dayValue, today: isToday, unavailable: excluded }" :day="day.value" :month="month.value" as-child>
                            <UiButton unstyled :id="`${id}-${day.key}`" class="ui-calendar-day" :data-date="day.key"
                                :data-autofocus="initialFocus && anchor.toString() === day.key || undefined"
                                :disabled="day.disabled" :tabindex="!day.disabled && anchor.toString() === day.key ? 0 : -1"
                                :data-has-events="day.count || undefined" :aria-current="isToday ? 'date' : undefined"
                                :aria-describedby="day.description || excluded ? `${id}-events-${day.key}` : undefined">
                                <UiIcon name="calendar" size="metadata" /><slot name="day" :day="day">{{ dayValue }}</slot>
                            </UiButton>
                        </CalendarCellTrigger>
                        <span v-if="day.count" class="ui-calendar-event-count" aria-hidden="true">{{ numbers.format(day.count) }}</span>
                        <span v-if="day.description || unavailable(day.value)" :id="`${id}-events-${day.key}`" class="sr-only">
                            {{ day.description }} {{ unavailable(day.value) ? t('components.calendar.unavailable') : '' }}
                        </span>
                    </CalendarCell>
                </CalendarGridRow>
            </CalendarGridBody>
        </CalendarGrid>

        <ul v-if="selectedEvents?.length" class="ui-calendar-events">
            <li v-for="event in selectedEvents" :key="event.id ?? event.label">
                <slot name="event" :event="event">
                    <UiButton unstyled class="ui-calendar-event" :disabled="blocked || readonly" @click="emit('event-click', event)">
                        <UiIcon name="calendar" size="inline" /> {{ event.label }}
                    </UiButton>
                </slot>
            </li>
        </ul>
    </CalendarRoot>
</template>
