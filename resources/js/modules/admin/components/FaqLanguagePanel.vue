<script setup lang="ts">
import { computed, watch } from 'vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import { formatDate } from '@/localization/format';
import { readFaq } from '@/modules/public/content/faq';
import { useLanguageStore } from '@/stores/language';
import type { PlatformContentRevision } from '@/types/openapi.generated';
import { starterFaqDraft } from '../faqDraft';
import { useAdminQuery } from '../composables/useAdminQuery';
import FaqDirectory from './faq/FaqDirectory.vue';
import '../../../../scss/layouts/_admin-faq.scss';

const faqLocale = defineModel<string>({ required: true });
const props = defineProps<{
    revision: PlatformContentRevision | null;
    busy: boolean;
    loading: boolean;
    loadError?: string;
    editError?: string;
    reload: () => Promise<unknown>;
    edit: (index: number, mode: string, draft?: Awaited<ReturnType<typeof starterFaqDraft>>) => Promise<void>;
}>();
const language = useLanguageStore();
const { text: t } = language;
const faqLocales = computed(() => language.languages.map((item) => ({ value: item.code, label: item.native_name ?? item.name })));
const { data: draft, loading: starting, error, load } = useAdminQuery(async (signal: AbortSignal) => {
    if (props.loading || props.loadError || props.revision) return { data: null };
    return { data: await starterFaqDraft(faqLocale.value, signal) };
});
watch([faqLocale, () => props.revision, () => props.loading, () => props.loadError], () => {
    draft.value = null;
    void load();
}, { immediate: true });

const document = computed(() => props.revision?.body_document ?? props.revision?.body ?? draft.value?.body_document);
const rows = computed(() => readFaq(document.value));
function open(index = 0, mode = 'edit') {
    return props.edit(index, mode, draft.value ?? undefined);
}
</script>

<template>
    <UiCard variant="surface" class="admin-faq">
        <UiRegion class="faq-admin-toolbar">
            <FormField icon="languages" id="faq-language" name="locale" :label="t('candidate.settings.language')" :disabled="busy" required>
                <FormSelect v-model="faqLocale" flag-kind="language" :options="faqLocales" />
            </FormField>
            <template v-if="!loading && !starting && !loadError && !error">
                <UiRegion class="faq-publication">
                    <template v-if="revision">
                        <span class="faq-status" :data-status="revision.status">
                            <UiIcon :name="revision.status === 'published' ? 'lucide:circle-check' : 'document'" size="inline" />
                            {{ t('enums.translation_status.' + revision.status + '.label') }}
                        </span>
                        <time v-if="revision.published_at" :datetime="revision.published_at">
                            {{ formatDate(revision.published_at, { dateStyle: 'medium' }, language.current) }}
                        </time>
                    </template>
                    <span v-else>{{ t('admin.faq.starter') }}</span>
                </UiRegion>
                <UiButton icon="edit" aria-haspopup="dialog" :disabled="busy" @click="open()">{{ t('admin.faq.edit') }}</UiButton>
            </template>
        </UiRegion>
        <UiLoadingState v-if="loading || starting" :label="t('common.ui.loading')" layout="list" :count="4" />
        <UiRegion v-else-if="loadError || error" class="grid gap-3 p-4">
            <UiAlert variant="danger" :message="loadError || error" announce />
            <UiButton icon="refresh" variant="secondary" class="justify-self-start" @click="loadError ? reload() : load()">
                {{ t('jobs.search.retry') }}
            </UiButton>
        </UiRegion>
        <template v-else>
            <UiAlert v-if="editError" variant="danger" :message="editError" announce />
            <FaqDirectory v-if="rows" :key="faqLocale" :rows="rows" :locale="faqLocale" :busy="busy" @edit="open" />
            <RichTextContent v-else-if="document" class="p-5" :value="document" :lang="faqLocale" />
        </template>
    </UiCard>
</template>
