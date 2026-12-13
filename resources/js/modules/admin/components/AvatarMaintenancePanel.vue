<script setup>
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { ref } from 'vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import { errorMessage } from '@/localization/apiErrors';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import { auditAvatarMedia, downloadAvatarMediaReport, synchronizeTablerAvatars } from '../api/avatar-media';
import { download } from '../download';

const { text: t } = useLanguageStore();
const pending = ref('');
const audit = ref(null);
const auditError = ref('');
const sync = ref(null);
const syncError = ref('');

async function checkIntegrity() {
    pending.value = 'audit';
    auditError.value = '';
    try {
        audit.value = (await auditAvatarMedia()).data;
    } catch (failure) {
        auditError.value = errorMessage(failure);
    } finally {
        pending.value = '';
    }
}

async function exportReport() {
    pending.value = 'export';
    auditError.value = '';
    try {
        download(await downloadAvatarMediaReport(), 'avatar-media-report.json');
    } catch (failure) {
        auditError.value = errorMessage(failure);
    } finally {
        pending.value = '';
    }
}

async function synchronize(dryRun) {
    pending.value = dryRun ? 'sync-preview' : 'sync-apply';
    syncError.value = '';
    sync.value = null;
    try {
        sync.value = await synchronizeTablerAvatars(dryRun);
        if (!dryRun) audit.value = null;
    } catch (failure) {
        syncError.value = errorMessage(failure);
    } finally {
        pending.value = '';
    }
}
</script>

<template>
  <div class="grid items-start gap-4 xl:grid-cols-2">
    <UiCard :title="t('admin.avatar-media.audit-title')">
      <div class="space-y-4">
        <UiRegion layout="actions">
          <UiButton icon="audit" :loading="pending === 'audit'" :disabled="!!pending" @click="checkIntegrity">
            {{ t('admin.avatar-media.audit') }}
          </UiButton>
          <UiButton variant="secondary" :loading="pending === 'export'" :disabled="!!pending" @click="exportReport">
            <template #leading><UiIcon name="download" size="button" /></template>
            {{ t('admin.avatar-media.report') }}
          </UiButton>
        </UiRegion>
        <UiAlert v-if="auditError" variant="danger" :message="auditError" announce />
        <div v-if="audit" class="space-y-3">
          <UiAlert v-if="!audit.missing.length && !audit.corrupt.length && !audit.duplicates.length"
            variant="success" :message="t('admin.avatar-media.audit-clean')" announce />
          <dl class="grid grid-cols-2 gap-3 text-sm">
            <UiDescriptionItem icon="statistics" :label="t('admin.avatar-media.total')" term-class="text-secondary" value-class="font-semibold">
                {{ formatNumber(audit.total) }}
            </UiDescriptionItem>
            <UiDescriptionItem icon="photo" :label="t('admin.avatar-media.unused')" term-class="text-secondary" value-class="font-semibold">
                {{ formatNumber(audit.unassigned) }}
            </UiDescriptionItem>
          </dl>
          <ul class="space-y-3">
            <li v-if="audit.missing.length" class="ui-section-flow">
              <UiHeading as="h3" class="font-semibold">{{ t('admin.avatar-media.missing') }}</UiHeading>
              <ul class="list-inside list-disc wrap-anywhere text-sm text-secondary">
                <li v-for="item in audit.missing" :key="item.id">{{ item.key }}</li>
              </ul>
            </li>
            <li v-if="audit.corrupt.length" class="ui-section-flow">
              <UiHeading as="h3" class="font-semibold">{{ t('admin.avatar-media.corrupt') }}</UiHeading>
              <ul class="list-inside list-disc wrap-anywhere text-sm text-secondary">
                <li v-for="item in audit.corrupt" :key="item.id">{{ item.key }}</li>
              </ul>
            </li>
            <li v-if="audit.duplicates.length" class="ui-section-flow">
              <UiHeading as="h3" class="font-semibold">{{ t('admin.avatar-media.duplicates') }}</UiHeading>
              <ul class="list-inside list-disc wrap-anywhere text-sm text-secondary">
                <li v-for="item in audit.duplicates" :key="item.sha256">{{ item.sha256 }} ({{ item.ids.join(', ') }})</li>
              </ul>
            </li>
          </ul>
        </div>
      </div>
    </UiCard>

    <UiCard :title="t('admin.avatar-media.sync-title')">
      <div class="space-y-4">
        <p class="text-sm text-secondary">{{ t('admin.avatar-media.sync-help') }}</p>
        <UiRegion layout="actions">
          <UiButton icon="view" variant="secondary" :loading="pending === 'sync-preview'" :disabled="!!pending" @click="synchronize(true)">
            {{ t('admin.avatar-media.sync-preview') }}
          </UiButton>
          <UiButton icon="confirm" v-if="sync?.dry_run || pending === 'sync-apply'" :loading="pending === 'sync-apply'"
            :disabled="!!pending" @click="synchronize(false)">{{ t('admin.avatar-media.sync-apply') }}</UiButton>
        </UiRegion>
        <UiAlert v-if="syncError" variant="danger" :message="syncError" announce />
        <div v-if="sync" class="space-y-3">
          <UiAlert :variant="sync.dry_run ? 'info' : 'success'" :message="sync.dry_run
            ? t('admin.avatar-media.sync-ready') : t('admin.avatar-media.sync-complete')" announce />
          <dl class="grid grid-cols-2 gap-3 text-sm">
            <UiDescriptionItem icon="photo" :label="t('admin.avatar-media.sync-added')" term-class="text-secondary" value-class="font-semibold">
                {{ formatNumber(sync.created) }}
            </UiDescriptionItem>
            <UiDescriptionItem icon="photo" :label="t('admin.avatar-media.sync-repaired')" term-class="text-secondary" value-class="font-semibold">
                {{ formatNumber(sync.repaired) }}
            </UiDescriptionItem>
            <UiDescriptionItem icon="photo" :label="t('admin.avatar-media.sync-unchanged')" term-class="text-secondary" value-class="font-semibold">
                {{ formatNumber(sync.unchanged) }}
            </UiDescriptionItem>
          </dl>
        </div>
      </div>
    </UiCard>
  </div>
</template>
