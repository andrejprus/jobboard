<script setup>
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import { searchSkills } from '@/api/skills';
import { useLanguageStore } from '@/stores/language';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { errorMessage } from '@/localization/apiErrors';
import { fieldProps, useFormControl } from './formContext';
import FormCombobox from './FormCombobox.vue';
import InputActionButton from './InputActionButton.vue';
import InputSelections from './InputSelections.vue';
import FormError from './FormError.vue';
import FormLabel from './FormLabel.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    label: String,
    options: Array,
    single: Boolean,
    debounce: { type: Number, default: 300 },
    searchPlaceholder: String,
    clearable: { type: Boolean, default: true },
});
const model = defineModel({ type: Array, default: () => [] });
const emit = defineEmits(['select', 'remove']);
const control = useFormControl(props);
const { id, name, locked, unavailable, required } = control;
const matches = ref([]);
const pending = ref(false);
const combobox = ref(null);
const error = ref('');
const term = ref('');
const open = ref(false);
const language = useLanguageStore();
const { text: uiText } = language;
let timeout;
let request;

const selectedValues = computed(() => model.value.map(({ id }) => id));
const selectedIds = computed(() => new Set(selectedValues.value));
const singleSelected = computed(() => props.single && model.value.length > 0);
const choices = computed(() => singleSelected.value ? [] : (props.options ?? matches.value).filter((skill) => !selectedIds.value.has(skill.id))
    .map((skill) => ({ value: skill.id, label: skill.name, skill })));
const canClear = computed(() => props.clearable && model.value.length > 0 && !required.value && !locked.value);
const selections = computed(() => model.value.map((skill) => ({ value: skill.id, label: skill.name, skill })));
const placeholder = computed(() => singleSelected.value
    ? uiText('components.ui.selected-skills')
    : props.searchPlaceholder ?? uiText('components.skills.searchPrompt'));

function search(query) {
    clearTimeout(timeout);
    request?.abort();
    error.value = '';
    matches.value = [];
    const text = query.trim();
    term.value = text;
    pending.value = !props.options && !locked.value && !singleSelected.value && (Boolean(text) || open.value);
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
    search('');
}

watch(() => language.current, () => search(term.value));
watch([locked, singleSelected], ([blocked, hasSelection]) => {
    if (blocked || hasSelection) search('');
});

function select(choice) {
    if (locked.value || singleSelected.value || selectedIds.value.has(choice.skill.id)) return;
    model.value = [...model.value, choice.skill];
    emit('select', choice.skill);
}

async function remove(skill) {
    if (locked.value) return;
    model.value = model.value.filter((entry) => entry.id !== skill.id);
    emit('remove', skill);
    await nextTick();
    combobox.value?.focus(false);
}

function clear() {
    if (!canClear.value) return;
    const selected = model.value;
    model.value = [];
    for (const skill of selected) emit('remove', skill);
}

function retry() {
    const query = term.value;
    combobox.value?.focus(false);
    search(query);
}

onBeforeUnmount(() => {
    clearTimeout(timeout);
    request?.abort();
});
</script>

<template>
    <div class="form-stack">
        <FormLabel v-if="label" :for="id" :required="required">{{ label }}</FormLabel>
        <FormSearchActions>
            <FormCombobox ref="combobox" reset-on-select :selection-values="selectedValues" v-bind="{ ...$attrs, ...control.attributes($attrs, { errorId: error ? `${id}-skill-error` : undefined }) }"
                :clearable="clearable" :clearable-selection="canClear" :clear-selection-label="uiText('components.selection.clearAll')"
                :filter="Boolean(options)" :name="undefined" :options="choices" :disabled="unavailable || (singleSelected && !canClear)"
                :required="required" :satisfied="model.length > 0" :placeholder="placeholder" :aria-busy="pending || undefined"
                :options-loading="pending" :options-failed="Boolean(error)"
                :aria-autocomplete="options ? undefined : 'list'" @open="setOpen(true)" @close="setOpen(false)" @search="search" @select="select" @clear-selection="clear">
                <template v-if="error && !pending" #retry>
                    <InputActionButton action="refresh" :disabled="locked" :aria-describedby="`${id}-skill-error`" @click="retry" />
                </template>
                <template #loading>{{ uiText('components.ui.searching-skills') }}</template>
                <template #empty>
                    <template v-if="options || !term">{{ uiText('components.ui.no-matching-options') }}</template>
                    <template v-else-if="term && !error">{{ uiText('components.ui.no-skills-match-value1', undefined, { value1: term }) }}</template>
                </template>
            </FormCombobox>
            <template v-if="$slots.actions" #actions><slot name="actions" /></template>
        </FormSearchActions>
        <FormError v-if="error" :id="`${id}-skill-error`" :messages="error" />
        <InputSelections :items="selections" :locked="locked" :label="uiText('components.ui.selected-skills')" @remove="remove($event.skill)">
            <template #default="{ item }"><slot name="skill" :skill="item.skill">{{ item.label }}</slot></template>
        </InputSelections>
        <template v-if="name && !unavailable">
            <input v-for="skill in model" :key="skill.id" type="hidden" :name="name" :value="skill.id">
        </template>
        <slot v-if="!model.length" name="empty-selection" />
    </div>
</template>
