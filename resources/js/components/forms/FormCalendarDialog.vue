<script setup lang="ts">
import { computed, provide, ref } from 'vue';
import UiCalendar from '@/components/data-display/UiCalendar.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import { formFieldKey } from './formContext';
import { liveFormKey } from './liveValidation';
import FormInput from './FormInput.vue';

const props = defineProps<{
    value?: string | null;
    min?: string;
    max?: string;
    step?: string | number;
    withTime?: boolean;
    isDateUnavailable?: (day: string) => boolean;
}>();
const emit = defineEmits<{ select: [value: string]; close: [] }>();
provide(formFieldKey, null);
provide(liveFormKey, null);
const { text: t } = useLanguageStore();
// datetime-local represents wall time. Do not convert through Date or the browser time zone.
const day = ref(props.value?.slice(0, 10) ?? '');
const time = ref(props.value?.slice(11) ?? '');
const first = computed(() => props.min?.slice(0, 10));
const last = computed(() => props.max?.slice(0, 10));
const earliest = computed(() => day.value === first.value ? props.min?.slice(11) : undefined);
const latest = computed(() => day.value === last.value ? props.max?.slice(11) : undefined);
const validDay = computed(() => Boolean(day.value) && (!first.value || day.value >= first.value)
    && (!last.value || day.value <= last.value) && !props.isDateUnavailable?.(day.value));
const clock = (value: string) => value.padEnd(8, ':00').padEnd(9, '.').padEnd(12, '0');
const validTime = computed(() => Boolean(time.value) && (!earliest.value || clock(time.value) >= clock(earliest.value))
    && (!latest.value || clock(time.value) <= clock(latest.value)));

function choose(value: string) {
    day.value = value;
    if (!props.withTime && validDay.value) emit('select', value);
}

function applyTime() {
    if (validDay.value && validTime.value) emit('select', day.value + 'T' + time.value);
}
</script>

<template>
    <UiModal open size="sm" editor-icon="calendar" :title="t('components.calendar.chooseDate')" @close="emit('close')">
        <div class="form-calendar grid gap-3">
            <UiCalendar :model-value="day" :min="first" :max="last" :is-date-unavailable="isDateUnavailable"
                size="sm" initial-focus @update:model-value="choose" />
            <label v-if="withTime" class="grid gap-1">
                <span class="form-label">{{ t('components.calendar.time') }}</span>
                <FormInput v-model="time" type="time" :min="earliest" :max="latest" :step="step" required
                    :invalid="Boolean(time) && !validTime" :clearable="false" @keydown.enter.prevent="applyTime" />
                <span v-if="earliest || latest" class="text-sm text-secondary" role="status">{{ earliest || '00:00' }} – {{ latest || '23:59' }}</span>
            </label>
        </div>
        <template v-if="withTime" #footer>
            <UiButton icon="confirm" data-calendar-apply :disabled="!validDay || !validTime" @click="applyTime">
                {{ t('components.calendar.apply') }}
            </UiButton>
        </template>
    </UiModal>
</template>
