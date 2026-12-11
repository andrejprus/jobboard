<script setup lang="ts">
import { computed } from 'vue';
import UiKanbanBoard from '@/components/data-display/UiKanbanBoard.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import ApplicationStageBadge from '@/modules/applications/components/ApplicationStageBadge.vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import UiTabs from '@/components/navigation/UiTabs.vue';
import UiDataTable from '@/components/tables/UiDataTable.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import { formatDate, formatRelative } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import type { RecruitmentPipelineCard, RecruitmentPipelineResponse } from '@/types/openapi.generated';
import PipelineStageSelect from './PipelineStageSelect.vue';

const props = defineProps<{
    columns: RecruitmentPipelineResponse['data'];
    allowMoves: boolean;
    disabled: boolean;
}>();
const view = defineModel<string>({ required: true });
const emit = defineEmits<{
    inspect: [application: RecruitmentPipelineCard];
    move: [id: number, stage: string];
}>();
const language = useLanguageStore();
const { text: t } = language;
const views = computed(() => [
    { id: 'board', icon: 'ats', label: t('employer.pipeline.board') },
    { id: 'table', icon: 'file-spreadsheet', label: t('employer.jobs.table') },
    { id: 'list', icon: 'list-details', label: t('employer.pipeline.list') },
]);
const rows = computed(() => props.columns.flatMap(({ name, status_key, applications }) =>
    applications.map((application) => ({ ...application, stage_name: name, status_key })))
    .sort((left, right) => Date.parse(right.created_at) - Date.parse(left.created_at) || right.id - left.id));
const fields = [
    { key: 'candidate', labelKey: 'common.ui.candidate' },
    { key: 'job', labelKey: 'common.ui.vacancy' },
    { key: 'stage_name', labelKey: 'employer.ui.stage' },
    { key: 'created_at', labelKey: 'applications.history.submittedAt' },
    { key: 'actions', labelKey: 'common.ui.actions' },
];
const tableFields = computed(() => props.allowMoves ? fields : fields.slice(0, -1));
const tableCard = (row: unknown) => row as (typeof rows.value)[number];
const stageColumn = (column: unknown) => column as RecruitmentPipelineResponse['data'][number];
const permits = (item: RecruitmentPipelineCard, _from: string, to: string) => item.allowed_stage_keys?.includes(to) ?? false;
const targetOptions = (item: RecruitmentPipelineCard) => props.columns
    .filter(({ key }) => item.allowed_stage_keys?.includes(key))
    .map(({ key, name }) => ({ value: key, label: name }));
const dateLabel = (iso: string) => formatDate(iso, { dateStyle: 'medium' }, language.current);

function movedLabel(iso: string) {
    const minutes = Math.floor(Math.max(0, Date.now() - Date.parse(iso)) / 60000);
    const unit = minutes >= 1440 ? 'day' : minutes >= 60 ? 'hour' : 'minute';
    const amount = unit === 'day' ? minutes / 1440 : unit === 'hour' ? minutes / 60 : minutes;
    return t('employer.pipeline.moved', undefined, { time: formatRelative(-Math.floor(amount), unit, language.current) });
}
</script>

<template>
  <UiTabs v-model="view" :items="views" :label="t('employer.pipeline.view')">
    <template #board>
      <UiKanbanBoard v-if="view === 'board'" :columns="columns" :movable="allowMoves" :disabled="disabled" :can-move="permits"
        :label="t('employer.ui.recruitment-pipeline')" :move-label="t('employer.ui.update-stage')"
        :empty-text="t('employer.ui.no-applications-found')" @move="emit('move', $event.item.id, $event.to)">
        <template #column-title="{ column }">
          <ApplicationStageBadge :name="stageColumn(column).name" :status-key="stageColumn(column).status_key" />
        </template>
        <template #card="{ item }">
          <UiButton unstyled type="button" class="workspace-action flex items-center gap-2 wrap-anywhere rounded text-start font-semibold text-info hover:underline"
            aria-haspopup="dialog" @click="emit('inspect', item)">
            <UiAvatar :name="item.candidate.name" :src="item.candidate.avatar_url" :size="32" decorative />
            <span class="min-w-0">{{ item.candidate.name }}</span>
          </UiButton>
          <p class="mt-1 wrap-anywhere text-secondary">{{ item.job.title }}</p>
          <time :datetime="item.created_at" class="block text-sm text-secondary">{{ dateLabel(item.created_at) }}</time>
          <time v-if="item.stage_changed_at" :datetime="item.stage_changed_at" class="block text-sm text-secondary">
            {{ movedLabel(item.stage_changed_at) }}
          </time>
        </template>
      </UiKanbanBoard>
    </template>
    <template #table>
      <UiDataTable table-key="employer.pipeline" v-if="view === 'table'" :columns="tableFields" :rows="rows" :caption="t('employer.ui.recruitment-pipeline')"
        :empty-title="t('employer.ui.no-applications-found')">
        <template #cell-candidate="{ row }">
          <UiButton unstyled type="button" class="workspace-action flex items-center gap-2 wrap-anywhere rounded text-start font-semibold text-info hover:underline"
            aria-haspopup="dialog" @click="emit('inspect', tableCard(row))">
            <UiAvatar :name="tableCard(row).candidate.name" :src="tableCard(row).candidate.avatar_url" :size="24" decorative />
            <span class="min-w-0">{{ tableCard(row).candidate.name }}</span>
          </UiButton>
        </template>
        <template #cell-job="{ row }">{{ tableCard(row).job.title }}</template>
        <template #cell-stage_name="{ row }">
          <ApplicationStageBadge :name="tableCard(row).stage_name" :status-key="tableCard(row).status_key" />
        </template>
        <template #cell-created_at="{ row }">
          <time :datetime="tableCard(row).created_at">{{ dateLabel(tableCard(row).created_at) }}</time>
        </template>
        <template #cell-actions="{ row }">
          <PipelineStageSelect :candidate="tableCard(row).candidate.name" :targets="targetOptions(tableCard(row))" :disabled="disabled"
            @move="emit('move', tableCard(row).id, $event)" />
        </template>
      </UiDataTable>
    </template>
    <template #list>
      <template v-if="view === 'list'">
        <StateBlock v-if="!rows.length" :title="t('employer.ui.no-applications-found')" />
        <ul v-else class="grid gap-3">
          <li v-for="row in rows" :key="row.id" class="min-w-0">
            <UiCard class="flex flex-wrap items-center justify-between gap-3">
              <div class="min-w-0">
                <UiButton variant="ghost" class="wrap-anywhere text-start" aria-haspopup="dialog" @click="emit('inspect', row)">
                  <UiAvatar :name="row.candidate.name" :src="row.candidate.avatar_url" :size="32" decorative />
                  <span class="min-w-0">{{ row.candidate.name }}</span>
                </UiButton>
                <p class="wrap-anywhere text-secondary">{{ row.job.title }}</p>
                <time :datetime="row.created_at" class="text-sm text-secondary">{{ dateLabel(row.created_at) }}</time>
                <time v-if="row.stage_changed_at" :datetime="row.stage_changed_at" class="block text-sm text-secondary">{{ movedLabel(row.stage_changed_at) }}</time>
              </div>
              <div class="flex min-w-0 flex-wrap items-center gap-2">
                <ApplicationStageBadge :name="row.stage_name" :status-key="row.status_key" />
                <PipelineStageSelect v-if="allowMoves" :candidate="row.candidate.name" :targets="targetOptions(row)"
                  :disabled="disabled" @move="emit('move', row.id, $event)" />
              </div>
            </UiCard>
          </li>
        </ul>
      </template>
    </template>
  </UiTabs>
</template>
