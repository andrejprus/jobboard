<script setup>
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import { computed, nextTick, ref, useId } from 'vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { optionList } from './formContext';
import FormError from './FormError.vue';

const props = defineProps({
    steps: { type: Array, required: true },
    label: String,
    previousLabel: String,
    nextLabel: String,
    finishLabel: String,
    disabled: Boolean,
    loading: Boolean,
    focusOnChange: Boolean,
    beforeChange: Function,
    beforeFinish: Function,
});
const model = defineModel({ type: [String, Number, Boolean], default: null });
const emit = defineEmits(['change', 'finish', 'blocked']);
const id = useId();
const list = ref(null);
const panel = ref(null);
const { text: t } = useLanguageStore();
const pending = ref(false);
const error = ref('');
const options = computed(() => optionList(props.steps));
const activeIndex = computed(() => {
    const actual = options.value.findIndex((step) => Object.is(model.value, step.value) && !step.disabled);
    return actual >= 0 ? actual : options.value.findIndex((step) => !step.disabled);
});
const active = computed(() => options.value[activeIndex.value]);
const previous = computed(() => options.value.slice(0, activeIndex.value).findLast((step) => !step.disabled));
const next = computed(() => options.value.slice(activeIndex.value + 1).find((step) => !step.disabled));
const locked = computed(() => props.disabled || props.loading || pending.value);

async function guarded(action) {
    if (locked.value) return;
    pending.value = true;
    error.value = '';
    try {
        await action();
    } catch (reason) {
        error.value = reason instanceof Error ? reason.message : t('components.errorTitle');
        emit('blocked', active.value?.value);
    } finally {
        pending.value = false;
    }
}

async function change(step, source = 'sequence') {
    const from = active.value?.value;
    if (!step || step.disabled || Object.is(step.value, from)) return;
    await guarded(async () => {
        if (props.beforeChange && await props.beforeChange(step.value, from, source) === false) {
            emit('blocked', from);
            return;
        }
        if (props.disabled || props.loading || !Object.is(active.value?.value, from)
            || !options.value.some((option) => !option.disabled && Object.is(option.value, step.value))) return;
        model.value = step.value;
        emit('change', step.value);
        if (props.focusOnChange) {
            await nextTick();
            if (Object.is(active.value?.value, step.value)) panel.value?.focus();
        }
    });
}

async function finish() {
    const from = active.value?.value;
    if (!active.value) return;
    await guarded(async () => {
        if (props.beforeFinish && await props.beforeFinish(from) === false) {
            emit('blocked', from);
            return;
        }
        if (props.disabled || props.loading || !Object.is(active.value?.value, from)) return;
        emit('finish');
    });
}

function focusStep(event) {
    if (!['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End'].includes(event.key)) return;
    const buttons = [...(list.value?.querySelectorAll('button:not(:disabled)') ?? [])];
    const current = buttons.indexOf(event.target);
    if (current < 0) return;
    event.preventDefault();
    const rtl = list.value.closest('[dir]')?.getAttribute('dir') === 'rtl';
    const forward = event.key === 'ArrowDown' || event.key === (rtl ? 'ArrowLeft' : 'ArrowRight');
    let target = event.key === 'Home' ? 0 : (event.key === 'End' ? buttons.length - 1 : current + (forward ? 1 : -1));
    target = Math.max(0, Math.min(buttons.length - 1, target));
    buttons[target]?.focus();
}
</script>

<template>
    <div class="form-stack" :aria-busy="loading || pending || undefined">
        <nav class="form-stepper-nav" :aria-label="label ?? t('components.progress.label')">
            <ol ref="list" class="form-actions" @keydown="focusStep">
                <li v-for="(step, index) in options" :key="index" class="form-stepper-item flex min-w-0 flex-wrap items-center gap-1">
                    <UiButton unstyled :id="`${id}-step-${index}`" type="button" class="form-action"
                        :class="{ 'form-action-primary': index === activeIndex }" :disabled="locked || step.disabled"
                        :aria-current="index === activeIndex ? 'step' : undefined" :aria-label="step.label"
                        :aria-describedby="step.status ? `${id}-step-status-${index}` : undefined" @click="change(step, 'list')">
                        <UiIcon :name="step.icon ?? 'list-details'" size="navigation" />
                        <slot name="step" :step="step" :active="index === activeIndex"><span class="min-w-0 wrap-anywhere">{{ step.label }}</span></slot>
                    </UiButton>
                    <span v-if="step.status" :id="`${id}-step-status-${index}`" class="form-stepper-status">
                        <slot name="step-status" :step="step">{{ step.status }}</slot>
                    </span>
                </li>
            </ol>
        </nav>
        <section v-if="active" ref="panel" class="form-stepper-panel min-w-0" :aria-labelledby="`${id}-step-${activeIndex}`"
            :tabindex="focusOnChange ? -1 : undefined">
            <slot :step="active" :index="activeIndex" :next="() => change(next)" :back="() => change(previous)" />
        </section>
        <FormError v-if="error" class="form-stepper-error" :messages="error" />
        <div v-if="active" class="form-actions form-stepper-controls">
            <slot name="actions" :previous="previous" :next="next" :change="change" :finish="finish" :disabled="locked">
                <UiButton unstyled v-if="previous" type="button" class="form-action" :disabled="locked" @click="change(previous)"><UiIcon name="back" size="inline" /> {{ previousLabel ?? t('jobForm.ui.back') }}</UiButton>
                <UiButton unstyled v-if="next" type="button" class="form-action form-action-primary" :disabled="locked" @click="change(next)"><UiIcon name="forward" size="inline" /> {{ nextLabel ?? t('jobs.search.next') }}</UiButton>
                <UiButton unstyled v-else-if="finishLabel" type="button" class="form-action form-action-primary" :disabled="locked" @click="finish"><UiIcon name="confirm" size="inline" /> {{ finishLabel }}</UiButton>
            </slot>
        </div>
    </div>
</template>
