<script setup>
import { computed, ref, useId } from 'vue';
import { optionList } from './formContext';
import FormError from './FormError.vue';

const props = defineProps({
    steps: { type: Array, required: true },
    label: { type: String, default: 'Form progress' },
    previousLabel: { type: String, default: 'Back' },
    nextLabel: { type: String, default: 'Next' },
    finishLabel: String,
    disabled: Boolean,
    loading: Boolean,
    beforeChange: Function,
    beforeFinish: Function,
});
const model = defineModel({ default: null });
const emit = defineEmits(['change', 'finish', 'blocked']);
const id = useId();
const list = ref(null);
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
        error.value = reason instanceof Error ? reason.message : 'This step could not be completed.';
        emit('blocked', active.value?.value);
    } finally {
        pending.value = false;
    }
}

async function change(step) {
    if (!step || step.disabled || Object.is(step.value, active.value?.value)) return;
    await guarded(async () => {
        if (props.beforeChange && await props.beforeChange(step.value, active.value?.value) === false) {
            emit('blocked', active.value?.value);
            return;
        }
        model.value = step.value;
        emit('change', step.value);
    });
}

async function finish() {
    await guarded(async () => {
        if (props.beforeFinish && await props.beforeFinish(active.value?.value) === false) {
            emit('blocked', active.value?.value);
            return;
        }
        emit('finish');
    });
}

function focusStep(event) {
    if (!['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
    const buttons = [...(list.value?.querySelectorAll('button:not(:disabled)') ?? [])];
    const current = buttons.indexOf(event.target);
    if (current < 0) return;
    event.preventDefault();
    let target = event.key === 'Home' ? 0 : (event.key === 'End' ? buttons.length - 1 : current + (event.key === 'ArrowRight' ? 1 : -1));
    target = Math.max(0, Math.min(buttons.length - 1, target));
    buttons[target]?.focus();
}
</script>

<template>
    <div class="form-stack" :aria-busy="loading || pending || undefined">
        <nav :aria-label="label">
            <ol ref="list" class="form-actions" @keydown="focusStep">
                <li v-for="(step, index) in options" :key="index">
                    <button :id="`${id}-step-${index}`" type="button" class="form-action"
                        :class="{ 'form-action-primary': index === activeIndex }" :disabled="locked || step.disabled"
                        :aria-current="index === activeIndex ? 'step' : undefined" @click="change(step)">
                        <slot name="step" :step="step" :active="index === activeIndex">{{ step.label }}</slot>
                    </button>
                </li>
            </ol>
        </nav>
        <section v-if="active" :aria-labelledby="`${id}-step-${activeIndex}`">
            <slot :step="active" :index="activeIndex" :next="() => change(next)" :back="() => change(previous)" />
        </section>
        <FormError v-if="error" :messages="error" />
        <div v-if="active" class="form-actions">
            <slot name="actions" :previous="previous" :next="next" :change="change" :finish="finish" :disabled="locked">
                <button v-if="previous" type="button" class="form-action" :disabled="locked" @click="change(previous)">{{ previousLabel }}</button>
                <button v-if="next" type="button" class="form-action form-action-primary" :disabled="locked" @click="change(next)">{{ nextLabel }}</button>
                <button v-else-if="finishLabel" type="button" class="form-action form-action-primary" :disabled="locked" @click="finish">{{ finishLabel }}</button>
            </slot>
        </div>
    </div>
</template>
