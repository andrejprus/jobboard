<script setup>
import PageHeader from '@/components/ui/PageHeader.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import CandidatePagination from '../components/CandidatePagination.vue';
import candidateApi from '../api';
import { button, card, moment, useCandidateResource, useMutation } from '../career';

const { data, meta, busy, error, refresh } = useCandidateResource((page) => candidateApi.get('/notifications', { params: { page } }));
const { issue, saving, mutate } = useMutation();

async function markRead(id) {
    await mutate(async () => {
        await candidateApi.patch(`/notifications/${id}/read`, {});
        await refresh(meta.value.current_page);
    });
}
</script>

<template>
    <PageHeader title="Notifications" :description="meta.unread ? `${meta.unread} unread` : 'Updates from JobBoard and your applications.'" />
    <p v-if="issue" role="alert" class="mb-3 text-sm text-red-700">{{ issue }}</p>
    <StateBlock v-if="busy" state="loading" />
    <StateBlock v-else-if="error" state="error" :message="error" action-label="Try again" @action="refresh()" />
    <StateBlock v-else-if="!data?.length" title="No notifications" />
    <ul v-else class="space-y-3">
        <li v-for="entry in data" :key="entry.id" :class="[card, !entry.read_at && 'border-l-4 border-l-primary-600']">
            <div class="flex flex-wrap items-start justify-between gap-2">
                <h2 class="font-semibold">{{ entry.title }}</h2>
                <time :datetime="entry.created_at" class="text-sm text-slate-600">{{ moment(entry.created_at) }}</time>
            </div>
            <p class="mt-2 text-sm whitespace-pre-wrap text-slate-700">{{ entry.message }}</p>
            <button v-if="!entry.read_at" type="button" :class="button" class="mt-3" :disabled="saving" @click="markRead(entry.id)">Mark as read</button>
        </li>
    </ul>
    <CandidatePagination :meta="meta" :busy="busy" @page="refresh" />
</template>
