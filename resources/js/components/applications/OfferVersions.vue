<script setup lang="ts">
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import UiEmptyState from '@/components/feedback/UiEmptyState.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import UiStatusBadge from '@/components/data-display/UiStatusBadge.vue';
import { useLanguageStore } from '@/stores/language';
import { formatDate, formatNumber } from '@/localization/format';
import type { OfferPageMeta, OfferVersion } from '@/modules/offers/types/offer';

defineProps<{ offers: OfferVersion[]; meta: OfferPageMeta; busy?: boolean }>();
const emit = defineEmits<{ page: [page: number] }>();
defineSlots<{ actions?: (props: { offer: OfferVersion }) => unknown }>();
const language = useLanguageStore();
const label = (key: string) => language.text(`offers.${key}`);
const number = (value: number) => formatNumber(value, undefined, language.current);
const pageLabel = (page: number) => `${label('page')} ${number(page)}`;
const date = (value: string) => formatDate(value, { dateStyle: 'medium' }, language.current);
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
                {{ label('version') }} {{ number(offer.version) }} ·
                {{ label('deadline') }} <time :datetime="offer.expires_on">{{ date(offer.expires_on) }}</time>
            </p>
            <RichTextContent :value="offer.terms_document ?? offer.terms" class="text-sm text-strong" />
            <slot name="actions" :offer="offer" />
        </li>
    </ul>
    <UiPagination :page="meta.current_page" :last-page="meta.last_page" :disabled="busy" size="md"
        :label="label('pagination')" :previous-label="label('previous')" :next-label="label('next')"
        :page-label="pageLabel" @change="emit('page', $event)" />
</template>
