<script setup>
import RichTextContent from '@/components/ui/RichTextContent.vue';
import UiEmptyState from '@/components/ui/UiEmptyState.vue';
import UiPagination from '@/components/ui/UiPagination.vue';
import UiStatusBadge from '@/components/ui/UiStatusBadge.vue';
import { useLanguageStore } from '@/stores/language';

defineProps({
    offers: { type: Array, required: true },
    meta: { type: Object, required: true },
    busy: Boolean,
});
const emit = defineEmits(['page']);
const language = useLanguageStore();
const label = (key) => language.text(`offers.${key}`);

function date(value) {
    return new Intl.DateTimeFormat(language.current, { dateStyle: 'medium' }).format(new Date(`${value}T00:00:00`));
}
</script>

<template>
    <UiEmptyState v-if="!offers.length" :title="label('empty')" />
    <ul v-else class="space-y-3">
        <li v-for="offer in offers" :key="offer.id" class="space-y-3 rounded-lg border border-subtle bg-canvas p-4">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <h3 class="min-w-0 wrap-anywhere font-semibold text-strong">{{ offer.title }}</h3>
                <UiStatusBadge :status="offer.status" :label="label(`status.${offer.status}`)" />
            </div>
            <p class="text-sm text-secondary">
                {{ label('version') }} {{ offer.version }} ·
                {{ label('deadline') }} <time :datetime="offer.expires_on">{{ date(offer.expires_on) }}</time>
            </p>
            <RichTextContent :value="offer.terms_document ?? offer.terms" class="text-sm text-strong" />
            <slot name="actions" :offer="offer" />
        </li>
    </ul>
    <UiPagination :page="meta.current_page" :last-page="meta.last_page" :disabled="busy" size="md"
        :label="label('pagination')" :previous-label="label('previous')" :next-label="label('next')"
        :page-label="(page) => label('page') + ' ' + page" @change="emit('page', $event)" />
</template>
