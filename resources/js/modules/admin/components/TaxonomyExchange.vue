<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { errorMessage } from '@/localization/apiErrors';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import { useTaxonomyExchange } from '../api/taxonomy';

defineProps<{ disabled?: boolean }>();
const language = useLanguageStore();
const { text: t } = language;
const { exportUrl, release, busy, error, preview, install } = useTaxonomyExchange();
const kinds = { isco: 'isco_groups', nace: 'industries', skills: 'skills', professions: 'professions', skill_groups: 'skill_groups' };
</script>

<template>
    <div class="space-y-3 border-y border-border py-3" data-occupation-release>
        <UiRegion layout="actions">
            <UiButton icon="database" variant="secondary" size="sm" :disabled="disabled || busy" @click="preview">
                {{ t('admin.taxonomy.verifyRelease') }}
            </UiButton>
            <UiButton icon="export" :href="exportUrl" variant="secondary" size="sm">
                {{ t('admin.taxonomy.export') }}
            </UiButton>
        </UiRegion>
        <UiLoadingState v-if="busy" layout="inline" :label="t('common.ui.loading')" />
        <p v-else-if="error" role="alert">{{ errorMessage(error) }}</p>
        <template v-else-if="release">
            <div class="flex flex-wrap items-baseline gap-x-4 gap-y-1 text-sm">
                <strong>{{ t('admin.translations.publicationVersion') }} {{ release.version }}</strong>
                <span v-for="(value, key) in release.concepts" :key="key">
                    {{ t('admin.references.kinds.' + kinds[key]) }} <b class="tabular-nums">{{ formatNumber(value, {}, language.current) }}</b>
                </span>
            </div>
            <div class="text-sm text-muted">{{ t('admin.taxonomy.checksum') }} <code class="break-all">{{ release.checksum }}</code></div>
            <p v-if="release.installed" class="flex items-center gap-2" role="status">
                <UiIcon name="success" color="success" /> {{ t('admin.taxonomy.installed') }}
            </p>
            <UiForm v-else validation-route="audience.admin.taxonomy.import" :validation-values="{ checksum: release.checksum, editorial_checksum: release.editorial_checksum }"
                class="flex flex-wrap items-center gap-3" @submit="install(release.checksum, release.editorial_checksum)">
                <p class="text-sm">{{ t('admin.taxonomy.localPackage') }}</p>
                <UiButton icon="import" type="submit" :disabled="disabled || busy">{{ t('admin.taxonomy.importRelease') }}</UiButton>
            </UiForm>
        </template>
    </div>
</template>
