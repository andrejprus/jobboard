<script setup>
import { searchSkills } from '@/api/skills';
import { useLanguageStore } from '@/stores/language';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { errorMessage } from '@/localization/apiErrors';
import { fieldProps, useFormControl } from './formContext';
import FormCombobox from './FormCombobox.vue';
import FormError from './FormError.vue';
import FormLabel from './FormLabel.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    label: String,
    options: Array,
    maxSkills: Number,
    debounce: { type: Number, default: 300 },
    searchPlaceholder: String,
    suggestOnOpen: Boolean,
});
const model = defineModel({ type: Array, default: () => [] });
const emit = defineEmits(['select', 'remove']);
const control = useFormControl(props);
const { id, name, locked, unavailable, required } = control;
const matches = ref([]);
const pending = ref(false);
const error = ref('');
const term = ref('');
const open = ref(false);
const language = useLanguageStore();
const { text: uiText } = language;
let timeout;
let request;

const choices = computed(() => (props.options ?? matches.value).filter((skill) => !model.value.some((entry) => entry.id === skill.id))
    .map((skill) => ({ value: skill.id, label: skill.name, skill })));
const limitReached = computed(() => props.maxSkills != null && model.value.length >= props.maxSkills);
const placeholder = computed(() => limitReached.value
    ? uiText('components.ui.selected-skills')
    : props.searchPlaceholder ?? uiText('components.skills.searchPrompt'));

function search(query) {
    clearTimeout(timeout);
    request?.abort();
    error.value = '';
    matches.value = [];
    const text = query.trim();
    term.value = text;
    pending.value = !props.options && !locked.value && (Boolean(text) || (props.suggestOnOpen && open.value));
    if (!pending.value) return;
    const controller = new AbortController();
    request = controller;
    timeout = setTimeout(async () => {
        try {
            const skills = await searchSkills(text, language.current, controller.signal);
            if (!controller.signal.aborted) matches.value = skills;
        } catch (reason) {
            if (!controller.signal.aborted) error.value = errorMessage(reason, uiText('components.ui.could-not-search-skills'));
        } finally {
            if (!controller.signal.aborted) pending.value = false;
        }
    }, text ? props.debounce : 0);
}

function setOpen(value) {
    open.value = value;
    if (props.suggestOnOpen) search('');
}

watch(() => language.current, () => search(term.value));

function select(choice) {
    if (locked.value || limitReached.value) return;
    model.value = [...model.value, choice.skill];
    emit('select', choice.skill);
}

function remove(skill) {
    if (locked.value) return;
    model.value = model.value.filter((entry) => entry.id !== skill.id);
    emit('remove', skill);
}

onBeforeUnmount(() => {
    clearTimeout(timeout);
    request?.abort();
});
</script>

<template>
    <div class="form-stack">
        <FormLabel v-if="label" :for="id" :required="required">{{ label }}</FormLabel>
        <FormCombobox reset-on-select clearable v-bind="{ ...$attrs, ...control.attributes($attrs, { errorId: error ? `${id}-skill-error` : undefined }) }"
            :filter="Boolean(options)" :name="undefined" :options="choices" :disabled="unavailable || limitReached"
            :required="required" :satisfied="model.length > 0" :placeholder="placeholder" :aria-busy="pending || undefined"
            :aria-autocomplete="options ? undefined : 'list'" @open="setOpen(true)" @close="setOpen(false)" @search="search" @select="select">
            <template #empty>
                <template v-if="pending">{{ uiText('components.ui.searching-skills') }}</template>
                <template v-else-if="options">{{ uiText('components.ui.no-matching-options') }}</template>
                <template v-else-if="term && !error">{{ uiText('components.ui.no-skills-match-value1', undefined, { value1: term }) }}</template>
                <template v-else-if="!error">{{ uiText('components.skills.searchPrompt') }}</template>
            </template>
        </FormCombobox>
        <FormError v-if="error" :id="`${id}-skill-error`" :messages="error" />
        <ul v-if="model.length" class="form-chip-list" :aria-label="uiText('components.ui.selected-skills')">
            <li v-for="skill in model" :key="skill.id" class="form-chip">
                <span class="wrap-anywhere"><slot name="skill" :skill="skill">{{ skill.name }}</slot></span>
                <button v-if="!locked" type="button" class="form-action" :aria-label="uiText('common.actions.removeNamed', undefined, { name: skill.name })" @click="remove(skill)">{{ uiText('common.ui.remove') }}</button>
                <input v-if="name && !unavailable" type="hidden" :name="name" :value="skill.id">
            </li>
        </ul>
        <slot v-else name="empty-selection" />
    </div>
</template>
