<script setup>
import UiHeading from '@/components/ui/UiHeading.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiLink from '@/components/ui/UiLink.vue';
import { computed, watch } from 'vue';
import { useRoute } from 'vue-router';
import PageHeader from '@/components/layouts/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import { card, day, link, useCandidateResource } from '@/composables/candidateWorkspace';
import { listOfferInbox } from '@/modules/offers/api';
import CandidateOfferPanel from '@/components/applications/CandidateOfferPanel.vue';
import { useLanguageStore } from '@/stores/language';

const route = useRoute();
const { text: t } = useLanguageStore();
const filter = computed(() => typeof route.query.offer_id === 'string' ? route.query.offer_id : undefined);
const { data, meta, busy, error, errorState, refresh } = useCandidateResource((page) =>
    listOfferInbox({ page, ...(filter.value !== undefined ? { offer_id: filter.value } : {}) }));

watch(filter, () => refresh());

function updateOffer(updated) {
    data.value = data.value.map((offer) => offer.id === updated.id ? { ...offer, status: updated.status } : offer);
}
</script>

<template>
    <PageHeader :title="t('offers.heading')" :description="t('candidate.offers.description')">
        <template v-if="filter !== undefined" #actions>
            <UiButton :to="{ name: 'candidate.offers' }" icon="offer" variant="ghost" size="sm">{{ t('candidate.offers.all') }}</UiButton>
        </template>
    </PageHeader>

    <StateBlock v-if="busy" state="loading" />
    <StateBlock v-else-if="error" :state="errorState" :message="error" :action-label="t('jobs.search.retry')" @action="refresh()" />
    <StateBlock v-else-if="!data?.length" state="empty" :message="t('candidate.offers.empty')" />
    <template v-else>
        <ul class="grid gap-4">
            <li v-for="offer in data" :key="offer.id" :class="card">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="min-w-0 space-y-1 wrap-anywhere">
                        <UiHeading as="h2" class="text-card-title">
                            <UiLink v-if="filter === undefined" :to="{ name: 'candidate.offers', query: { offer_id: offer.id } }" purpose="record" :class="link">
                                {{ offer.title }}
                            </UiLink>
                            <template v-else>{{ offer.title }}</template>
                        </UiHeading>
                        <p class="text-sm text-secondary">{{ offer.job }} · {{ offer.company }}</p>
                    </div>
                    <div class="text-sm text-secondary">
                        <p>{{ t('offers.status.' + offer.status) }}</p>
                        <time :datetime="offer.sent_at">{{ day(offer.sent_at) }}</time>
                    </div>
                </div>
                <CandidateOfferPanel v-if="filter !== undefined" :key="offer.id" :application-id="offer.application_id"
                    :offer-id="offer.id" @responded="updateOffer" />
            </li>
        </ul>
        <UiPagination class="mt-5" :page="meta.current_page" :last-page="meta.last_page" :loading="busy" size="md" compact @update:page="refresh" />
    </template>
</template>
