<script setup lang="ts">
import { onScopeDispose, ref, watch } from 'vue';
import { searchDebounceMs } from '@/composables/searchDebounce';
import FormField from '@/components/forms/FormField.vue';
import FormInput from '@/components/forms/FormInput.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';

const props = withDefaults(defineProps<{ keyword: string; errors?: string[]; debounce?: number }>(), { debounce: searchDebounceMs });
const emit = defineEmits<{ search: [keyword: string] }>();
const keyword = ref(props.keyword);
const { text: t } = useLanguageStore();

let timer: ReturnType<typeof setTimeout> | undefined;

function submit() {
    clearTimeout(timer);
    const term = keyword.value.trim();
    if (term !== props.keyword) emit('search', term);
}

function input(value: string) {
    keyword.value = value;
    clearTimeout(timer);
    timer = setTimeout(submit, props.debounce);
}

watch(() => props.keyword, (value) => {
    clearTimeout(timer);
    keyword.value = value;
});
onScopeDispose(() => clearTimeout(timer));
</script>

<template>
    <form class="job-search-bar" role="search" :aria-label="t('jobs.search.title')" @submit.prevent="submit">
        <FormField id="search" :label="t('home.search.keyword')" :error="keyword === props.keyword ? errors : undefined">
            <FormInput :model-value="keyword" maxlength="150" type="search" :placeholder="t('home.search.keywordPrompt')" @update:model-value="input" />
        </FormField>
        <UiButton type="submit"><UiIcon name="search" size="button" />{{ t('common.ui.search') }}</UiButton>
    </form>
</template>
