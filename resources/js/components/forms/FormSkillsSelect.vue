<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import api, { errorMessage } from '@/services/api';
import { fieldProps, useFormControl } from './formContext';
import FormCombobox from './FormCombobox.vue';
import FormError from './FormError.vue';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    ...fieldProps,
    options: Array,
    maxSkills: Number,
    debounce: { type: Number, default: 300 },
    searchPlaceholder: { type: String, default: 'Search skills' },
});
const model = defineModel({ type: Array, default: () => [] });
const control = useFormControl(props);
const { id, name, locked, unavailable, required } = control;
const selector = ref(null);
const matches = ref([]);
const pending = ref(false);
const error = ref('');
let timeout;
let request;

const choices = computed(() => (props.options ?? matches.value).filter((skill) => !model.value.some((entry) => entry.id === skill.id))
    .map((skill) => ({ value: skill.id, label: skill.name, skill })));
const limitReached = computed(() => props.maxSkills != null && model.value.length >= props.maxSkills);
const placeholder = computed(() => limitReached.value ? `Selected ${props.maxSkills} skills` : props.searchPlaceholder);

function search(query) {
    if (props.options || locked.value) return;
    clearTimeout(timeout);
    request?.abort();
    error.value = '';
    pending.value = Boolean(query.trim());
    if (!pending.value) {
        matches.value = [];
        return;
    }
    const controller = new AbortController();
    request = controller;
    timeout = setTimeout(async () => {
        try {
            const response = await api.get('/skills', { params: { query: query.trim() }, signal: controller.signal });
            if (!controller.signal.aborted) matches.value = response.data;
        } catch (reason) {
            if (!controller.signal.aborted) error.value = errorMessage(reason, 'Skills could not be loaded.');
        } finally {
            if (!controller.signal.aborted) pending.value = false;
        }
    }, props.debounce);
}

function select(choice) {
    if (!locked.value && !limitReached.value) model.value = [...model.value, choice.skill];
    selector.value = null;
}

function remove(skill) {
    if (!locked.value) model.value = model.value.filter((entry) => entry.id !== skill.id);
}

onBeforeUnmount(() => {
    clearTimeout(timeout);
    request?.abort();
});
</script>

<template>
    <div class="form-stack">
        <FormCombobox v-model="selector" v-bind="{ ...$attrs, ...control.attributes($attrs, { errorId: error ? `${id}-skill-error` : undefined }) }"
            :filter="Boolean(options)" :name="undefined" :options="choices" :disabled="unavailable || limitReached"
            :required="required" :satisfied="model.length > 0" :placeholder="placeholder" :aria-busy="pending || undefined"
            :empty-message="pending ? 'Searching skills…' : (options ? 'No matching options.' : 'Enter a skill to search.')"
            @search="search" @select="select" />
        <FormError v-if="error" :id="`${id}-skill-error`" :messages="error" />
        <ul v-if="model.length" class="form-chip-list" aria-label="Selected skills">
            <li v-for="skill in model" :key="skill.id" class="form-chip">
                <slot name="skill" :skill="skill">{{ skill.name }}</slot>
                <button v-if="!locked" type="button" class="form-action" :aria-label="`Remove ${skill.name}`" @click="remove(skill)">Remove</button>
                <input v-if="name && !unavailable" type="hidden" :name="name" :value="skill.id">
            </li>
        </ul>
    </div>
</template>
