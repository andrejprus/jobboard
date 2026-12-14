<script setup>
import { computed, onUpdated, provide, ref, shallowRef, watch } from 'vue';
import { trackAction } from '@/api/pendingAction';
import { loadRouteFieldRules } from '@/generated/validation/loadRouteFieldRules';
import { useLanguageStore } from '@/stores/language';
import { liveFormKey, useLiveValidation } from './liveValidation';
import { fieldPath, isFormControl } from './liveRules';
import UiIcon from '../icons/UiIcon.vue';
import FormErrorSummary from './FormErrorSummary.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    validationRoute: String, validationRouteParams: Object, validationValues: Object, validationIssues: Object,
    onSubmit: [Function, Array],
});
const language = useLanguageStore();
const form = ref(null);
const rules = shallowRef({});
const validation = useLiveValidation(form, () => rules.value, () => props.validationValues, () => props.validationIssues);
const bare = computed(() => validation.issues.value.filter((entry) => entry.anchor));
const bareGuidance = computed(() => validation.guidance.value?.anchor ? validation.guidance.value : null);
const attempted = ref(false);
const messages = computed(() => {
    if (!attempted.value) return [];
    const fields = new Map();
    for (const { element, issue } of validation.issues.value) {
        const key = fieldPath(element) || element.id || String(fields.size);
        if (!fields.has(key)) fields.set(key, { field: key, id: element.id || key, local: true,
            message: issue.message ?? language.text(issue.key, undefined, issue.values), element });
    }
    return [...fields.values()];
});
provide(liveFormKey, validation);
const validating = ref(false);
const pendingAction = ref(false);
const busy = computed(() => validating.value || pendingAction.value);
provide('jobboard:submitting', busy);

let loading;
let generation = 0;
let ready = false;
let unavailable = false;

function loadRules(retry = false) {
    const name = props.validationRoute;
    if (!name || ready || (unavailable && !retry)) return;
    if (loading) return loading;
    const version = generation;
    const params = props.validationRouteParams;
    loading = loadRouteFieldRules(name, params)
        .then((result) => {
            if (version !== generation) return;
            rules.value = result;
            ready = true;
            validation.refresh();
        }).catch(() => {
            if (version === generation) unavailable = true;
        }).finally(() => { if (version === generation) loading = undefined; });
    return loading;
}

function prepareRules(event) {
    if (isFormControl(event.target)) loadRules();
}

watch([() => props.validationRoute, () => JSON.stringify(props.validationRouteParams)], () => {
    ++generation;
    rules.value = {};
    loading = undefined;
    ready = false;
    unavailable = false;
    reset();
    if (form.value?.contains(form.value.ownerDocument.activeElement)) loadRules();
});

watch(() => language.current, validation.schedule, { flush: 'post' });
onUpdated(validation.schedule);

function validate() {
    if (validation.isComposing()) return false;
    const invalid = validation.refresh(true);
    attempted.value = invalid.length > 0;
    if (invalid.length) validation.focus(invalid[0].element);
    return !invalid.length;
}

function reset() {
    attempted.value = false;
    validation.reset();
}

function focusField(path) {
    validation.focus(messages.value.find(({ field }) => field === path)?.element);
}

function dispatch(event) {
    // Vue emit() discards the handler's return value. Preserve it for handlers
    // that await a prerequisite before starting their request.
    if (Array.isArray(props.onSubmit)) return Promise.all(props.onSubmit.map(handler => handler(event)));
    return props.onSubmit?.(event);
}

async function submit(event) {
    if (busy.value || validation.isComposing()) return;
    validating.value = true;
    const version = generation;
    try {
        if (!event.submitter?.formNoValidate) {
            const pending = loadRules(true);
            if (pending) await pending;
            if (!form.value || version !== generation || !validate()) return;
        }
        validation.beginSubmission();
        return trackAction(() => dispatch(event), value => { pendingAction.value = value; });
    } finally {
        validating.value = false;
    }
}

defineExpose({ validate });
</script>

<template>
    <form ref="form" v-bind="$attrs" :aria-busy="busy || $attrs['aria-busy'] || undefined"
        novalidate v-on="validation.events" @focusin.capture="prepareRules" @focusout.capture="prepareRules"
        @input.capture="prepareRules" @change.capture="prepareRules" @reset="reset" @submit.prevent="submit">
        <FormErrorSummary v-if="messages.length" :errors="messages" :on-field-focus="focusField" />
        <slot />
        <Teleport v-for="entry in bare" :key="entry.id" :to="entry.anchor">
            <span :id="entry.id" class="form-error form-live-hint" aria-live="polite">
                <UiIcon name="error" decorative />
                {{ entry.issue.message ?? language.text(entry.issue.key, undefined, entry.issue.values) }}
            </span>
        </Teleport>
        <Teleport v-if="bareGuidance" :to="bareGuidance.anchor">
            <span :id="bareGuidance.id" class="form-description form-live-hint" data-live-guidance aria-live="polite">
                {{ language.text(bareGuidance.issue.key, undefined, bareGuidance.issue.values) }}
            </span>
        </Teleport>
    </form>
</template>
