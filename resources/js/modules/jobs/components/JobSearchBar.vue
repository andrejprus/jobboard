<script setup lang="ts">
import UiForm from '@/components/forms/UiForm.vue';
import FormSearchActions from '@/components/forms/FormSearchActions.vue';
import { onScopeDispose, ref, watch } from 'vue';
import { searchDebounceMs } from '@/composables/searchDebounce';
import FormField from '@/components/forms/FormField.vue';
import FormSearchInput from '@/components/forms/FormSearchInput.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';

const props = withDefaults(defineProps<{ validationRoute?: string; keyword: string; errors?: string[]; debounce?: number; pending?: boolean }>(), { debounce: searchDebounceMs });
const emit = defineEmits<{ search: [keyword: string]; draft: [keyword: string] }>();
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
    emit('draft', value.trim());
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
    <UiForm :validation-route="validationRoute ?? 'legacy.jobs.index'" class="job-search-bar min-w-0" role="search" :aria-label="t('jobs.search.title')" @submit="submit">
        <FormField icon="search" id="search" name="q" :label="t('home.search.keyword')" :error="keyword === props.keyword ? errors : undefined">
            <FormSearchActions>
                <FormSearchInput :model-value="keyword" maxlength="150" :pending="pending" :placeholder="t('home.search.keywordPrompt')"
                    class="min-h-12" @update:model-value="input" @clear="submit" />
                <template #actions>
                    <UiButton type="submit" icon="search" class="h-12 w-full">{{ t('common.ui.search') }}</UiButton>
                </template>
            </FormSearchActions>
        </FormField>
    </UiForm>
</template>
