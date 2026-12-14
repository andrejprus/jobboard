<script setup>
import { ref } from 'vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiText from '@/components/ui/UiText.vue';
import { formatNumber } from '@/localization/format';
import GeographyBranch from '@/modules/geography/components/GeographyBranch.vue';
import GeographyEditor from '@/modules/geography/components/GeographyEditor.vue';
import GeographyFilters from '@/modules/geography/components/GeographyFilters.vue';
import { useGeographyDirectory } from '@/modules/geography/composables/useGeographyDirectory';
import { useGeographyLabels } from '@/modules/geography/labels';
import AdminPageHeader from '../components/AdminPageHeader.vue';
import GeographyExport from '../components/GeographyExport.vue';
import '../../../../scss/layouts/_geography-directory.scss';

const { locale, text } = useGeographyLabels();
const {
    query, kind, status, picked, matches, trail, currentCountry, filtered, filters, term,
    editor, revision, resetVersion, savedName, edit, saved, choose, change, reset, updateMatches, reconcile,
} = useGeographyDirectory();
const exportError = ref(false);
</script>

<template>
    <UiRegion as="section" class="geo-directory">
        <AdminPageHeader :title="text('title')" :description="text('description')">
            <template #actions>
                <GeographyExport :country="currentCountry" @error="exportError = $event" />
                <UiButton size="sm" icon="add" @click="edit({ kind: 'country' })">
                    {{ text('add', { kind: text('country') }) }}
                </UiButton>
            </template>
        </AdminPageHeader>
        <UiAlert v-if="exportError" variant="danger" announce dismissible :title="text('exportError')" @dismiss="exportError = false" />
        <UiAlert v-if="savedName" variant="success" announce dismissible :title="text('saved', { name: savedName })" @dismiss="savedName = ''" />
        <UiCard variant="surface" class="geo-panel">
            <GeographyFilters :query="query" :kind="kind" :status="status" :picked="picked" :matches="matches"
                :can-reset="filtered || !!picked || !!trail.length" @change="change" @choose="choose" @reset="reset" />
            <UiRegion layout="toolbar" class="geo-toolbar">
                <UiRegion class="geo-summary">
                    <UiHeading as="h2" size="sm">
                        <UiIcon :name="filtered ? 'search' : 'website'" size="navigation" />
                        {{ text(filtered ? 'results' : 'countries') }}
                    </UiHeading>
                    <UiText v-if="!matches.pending && !matches.failed" inherit role="status">
                        {{ text('matches', { count: picked ? 1 : matches.options.length, total: formatNumber(matches.total, undefined, locale) }) }}
                    </UiText>
                </UiRegion>
                <UiButton size="sm" variant="ghost" icon="refresh" :loading="matches.pending"
                    :loading-label="text('loading')" @click="revision++">{{ text('refresh') }}</UiButton>
            </UiRegion>
            <GeographyBranch :kind="filtered ? 'search' : 'countries'" :query="term" :filters="filters" :revision="revision"
                :reset-version="resetVersion" :selected-key="picked?.value" @results="updateMatches" @inspect="trail = $event"
                @editor="edit" @reset="reset" @reconcile="reconcile" />
        </UiCard>
        <GeographyEditor v-if="editor" v-bind="editor" @close="editor = null" @saved="saved" />
    </UiRegion>
</template>
