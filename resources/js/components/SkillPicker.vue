<script setup>
import { ref, watch, onBeforeUnmount } from 'vue';
import api, { errorMessage } from '@/services/api';

// Skill autocomplete shared by the job form, candidate search and the seeker profile.
// v-model is the list of selected skills ({ id, name }).
const props = defineProps({
    modelValue: {
        type: Array,
        default: () => []
    },
    label: {
        type: String,
        default: 'Skills'
    },
    inputId: {
        type: String,
        default: 'skill-search'
    },
    placeholder: {
        type: String,
        default: 'Type to search skills...'
    },
    emptyText: {
        type: String,
        default: ''
    }
});

const emit = defineEmits(['update:modelValue']);

const query = ref('');
const results = ref([]);
const searched = ref(false);
const error = ref('');
let timer = null;
let latest = '';

const search = async (term) => {
    latest = term;
    error.value = '';
    if (!term) {
        results.value = [];
        searched.value = false;
        return;
    }
    try {
        // `params` lets axios encode the query: "C#", "C++" and "R&D" reach the server intact.
        const response = await api.get('/skills', { params: { query: term } });
        if (term === latest) {
            results.value = response.data;
            searched.value = true;
        }
    } catch (e) {
        error.value = errorMessage(e, 'Could not search skills.');
    }
};

// debounce: search 300 ms after the last keystroke
watch(query, (value) => {
    clearTimeout(timer);
    timer = setTimeout(() => search(value.trim()), 300);
});

onBeforeUnmount(() => clearTimeout(timer));

const add = (skill) => {
    if (!props.modelValue.some((s) => s.id === skill.id)) {
        emit('update:modelValue', [...props.modelValue, skill]);
    }
    query.value = '';
    results.value = [];
    searched.value = false;
};

// Enter picks the first suggestion instead of submitting the surrounding form.
const addFirst = () => {
    if (results.value.length) add(results.value[0]);
};

const remove = (skillId) => {
    emit('update:modelValue', props.modelValue.filter((s) => s.id !== skillId));
};
</script>

<template>
  <div>
    <label :for="inputId" class="block text-sm font-medium text-gray-700">{{ label }}</label>
    <div class="mt-1 relative">
      <input :id="inputId" v-model="query" type="text" autocomplete="off" @keydown.enter.prevent="addFirst"
        class="block w-full rounded-md border-0 py-1.5 text-gray-900 shadow-sm ring-1 ring-inset ring-gray-300 placeholder:text-gray-400 focus:ring-2 focus:ring-inset focus:ring-primary-600 sm:text-sm sm:leading-6 px-3"
        :placeholder="placeholder">

      <ul v-if="results.length" class="absolute z-10 mt-1 w-full bg-white shadow-lg max-h-60 rounded-md py-1 text-base ring-1 ring-black/5 overflow-auto focus:outline-none sm:text-sm" role="listbox">
        <li v-for="skill in results" :key="skill.id">
          <button type="button" @click="add(skill)"
            class="w-full text-left cursor-pointer select-none relative py-2 pl-3 pr-9 hover:bg-indigo-600 hover:text-white">
            {{ skill.name }}
          </button>
        </li>
      </ul>
      <p v-else-if="searched && query" class="mt-1 text-sm text-gray-500">No skills match "{{ query }}".</p>
      <p v-if="error" class="mt-1 text-sm text-red-600">{{ error }}</p>
    </div>
    <div class="mt-2 flex flex-wrap gap-2">
      <span v-for="skill in modelValue" :key="skill.id"
        class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-indigo-100 text-indigo-800">
        {{ skill.name }}
        <button type="button" @click="remove(skill.id)" class="ml-1 text-indigo-400 hover:text-indigo-600" :aria-label="`Remove ${skill.name}`">×</button>
      </span>
      <span v-if="!modelValue.length && emptyText" class="text-gray-500 text-sm italic">{{ emptyText }}</span>
    </div>
  </div>
</template>
