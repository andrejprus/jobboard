<script setup>
import { computed, onMounted, ref } from 'vue';
import { fetchReferenceOptions } from '@/components/forms/formCatalog';
import candidateApi from '../../api';
import { card, primary, useMutation } from '../../career';
import { fieldPayload, formValues, preferences } from '../../profileFields';
import CandidateFields from '../CandidateFields.vue';

const props = defineProps({ profile: { type: Object, required: true } });
const emit = defineEmits(['saved']);
const lookups = ref({});
const form = ref(formValues(props.profile.profile?.preferences, preferences));
const { saving, issue, notice, mutate } = useMutation();

const fields = computed(() => preferences.map((field) => ({
    ...field, options: lookups.value[field.key] ?? field.options,
})));

onMounted(async () => {
    const [categories, types] = await Promise.allSettled([fetchReferenceOptions('categories'), fetchReferenceOptions('employment_types')]);
    lookups.value = {
        category_ids: categories.status === 'fulfilled' ? categories.value : [],
        job_type_ids: types.status === 'fulfilled' ? types.value : [],
    };
});

async function save() {
    await mutate(async () => {
        const response = await candidateApi.patch('/profile', { preferences: fieldPayload(form.value, fields.value) });
        emit('saved', response.data);
    }, 'Job preferences saved.');
}
</script>

<template>
    <section :class="card" class="space-y-4">
        <h2 class="text-xl font-semibold text-strong">Job preferences</h2>
        <form class="space-y-4" @submit.prevent="save">
            <CandidateFields v-model="form" :fields="fields" />
            <p v-if="issue" role="alert" class="text-sm text-danger">{{ issue }}</p>
            <p v-if="notice" role="status" class="text-sm text-success">{{ notice }}</p>
            <button :class="primary" :disabled="saving">Save job preferences</button>
        </form>
    </section>
</template>
