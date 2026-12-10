<script setup lang="ts">
import { ref, watch } from 'vue';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';

const props = defineProps<{ keyword: string; errors?: string[] }>();
const emit = defineEmits<{ search: [keyword: string] }>();
const keyword = ref(props.keyword);
const { text: t } = useLanguageStore();

watch(() => props.keyword, (value) => { keyword.value = value; });
</script>

<template>
    <form class="job-search-bar" role="search" :aria-label="t('jobs.search.title')" @submit.prevent="emit('search', keyword.trim())">
        <FormField id="search" :label="t('home.search.keyword')" :error="keyword === props.keyword ? errors : undefined">
            <FormInput v-model="keyword" maxlength="150" type="search" :placeholder="t('home.search.keywordPrompt')" />
        </FormField>
        <UiButton type="submit"><UiIcon name="search" size="button" />{{ t('common.ui.search') }}</UiButton>
    </form>
</template>
