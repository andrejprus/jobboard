<script setup>
import { computed, onUpdated, provide, ref, shallowRef, watch } from 'vue';
import { useLanguageStore } from '@/stores/language';
import { liveFormKey, useLiveValidation } from './liveValidation';
import { fieldPath } from './liveRules';
import FormErrorSummary from './FormErrorSummary.vue';

const props = defineProps({ validationRoute: String, validationRouteParams: Object, validationValues: Object, validationIssues: Object });
const emit = defineEmits(['submit']);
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

let loading;
let submission = 0;
watch([() => props.validationRoute, () => JSON.stringify(props.validationRouteParams)], ([name], previous, onCleanup) => {
    rules.value = {};
    ++submission;
    if (previous.length) reset();
    let active = true;
    onCleanup(() => { active = false; });
    loading = name ? import('@/generated/validationRules')
        .then(({ routeFieldRules }) => {
            if (active) { rules.value = routeFieldRules(name, props.validationRouteParams); validation.refresh(); }
        }, () => { /* The browser and the server still validate if the metadata chunk is unavailable. */ })
        .finally(() => { if (active) loading = undefined; }) : undefined;
}, { immediate: true });

watch(() => language.current, validation.schedule, { flush: 'post' });
onUpdated(validation.schedule);

function validate() {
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

async function submit(event) {
    const request = ++submission;
    if (event.submitter?.formNoValidate) { emit('submit', event); return; }
    if (loading) await loading;
    if (!form.value || request !== submission || !validate()) return;
    validation.beginSubmission();
    emit('submit', event);
}

defineExpose({ validate });
</script>

<template>
    <form ref="form" novalidate v-on="validation.events" @reset="reset" @submit.prevent="submit">
        <FormErrorSummary v-if="messages.length" :errors="messages" :on-field-focus="focusField" />
        <slot />
        <Teleport v-for="entry in bare" :key="entry.id" :to="entry.anchor">
            <span :id="entry.id" class="form-error form-live-hint" aria-live="polite">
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
