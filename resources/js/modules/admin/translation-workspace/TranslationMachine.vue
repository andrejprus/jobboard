<script setup lang="ts">
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiDescriptionItem from '@/components/data-display/UiDescriptionItem.vue';
import UiForm from '@/components/forms/UiForm.vue';
import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { computed, onMounted, onScopeDispose, ref } from 'vue';
import FormField from '@/components/forms/FormField.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiAlert from '@/components/feedback/UiAlert.vue';
import UiProgress from '@/components/feedback/UiProgress.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import { TranslationDomain, TranslationProvider, TranslationTaskSelection } from '@/generated/enums';
import { errorMessage } from '@/localization/apiErrors';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import { machineApi, taskOperations } from './machine';
import type { MachineProvider, MachineTask, TaskOperation } from './machine';

const props = defineProps<{ locale: string; group: string; domain: string; selectedKeys: string[] }>();
const emit = defineEmits<{ close: []; updated: [] }>();
const language = useLanguageStore();
const { text: t } = language;
const providers = ref<MachineProvider[]>([]);
const tasks = ref<MachineTask[]>([]);
const choice = ref<TranslationProvider>(TranslationProvider.Memory);
const selection = ref<TranslationTaskSelection>(props.selectedKeys.length ? TranslationTaskSelection.Selected : TranslationTaskSelection.Missing);
const task = ref<MachineTask>();
const busy = ref(false);
const failure = ref('');
const page = ref(1);
const lastPage = ref(1);
const controller = new AbortController();
const provider = computed(() => providers.value.find(({ id }) => id === choice.value));
const providerName = (value: TranslationProvider) => t(`enums.translation_provider.${value}.label`);
const statusName = (value: MachineTask['status']) => t(`enums.translation_task_status.${value}.label`);
const providerOptions = computed(() => providers.value.map(({ id, configured }) => ({ value: id, label: providerName(id), disabled: !configured })));
const selectionOptions = computed(() => Object.values(TranslationTaskSelection).map((value) => ({
    value, label: t(`enums.translation_task_selection.${value}.label`),
    disabled: value === TranslationTaskSelection.Selected && props.selectedKeys.length === 0,
})));
const operations = computed(() => taskOperations.filter((operation) => task.value?.[`can_${operation}`]));
const counters = ['completed', 'skipped', 'failed', 'remaining', 'characters'] as const;
const count = (value: number) => formatNumber(value, undefined, language.current);

async function run(action: () => Promise<void>) {
    if (busy.value) return;
    busy.value = true;
    failure.value = '';
    try { await action(); }
    catch (problem) { if (!controller.signal.aborted) failure.value = errorMessage(problem); }
    finally { busy.value = false; }
}

async function loadTasks(next = 1) {
    const result = await machineApi.tasks(props.locale, next, controller.signal);
    tasks.value = result.data;
    page.value = result.meta.current_page;
    lastPage.value = result.meta.last_page;
}

function showTask(next: MachineTask) {
    task.value = next;
    const existing = tasks.value.findIndex(({ id }) => id === next.id);
    if (existing < 0) tasks.value.unshift(next);
    else tasks.value[existing] = next;
}

function preview() {
    return run(async () => {
        const domain = Object.values(TranslationDomain).find((value) => value === props.domain);
        const { data } = await machineApi.preview({
            locale: props.locale, provider: choice.value, selection: selection.value,
            ...(props.group && { group: props.group }), ...(domain && domain !== TranslationDomain.Dictionaries && { domain }),
            ...(selection.value === TranslationTaskSelection.Selected && { keys: props.selectedKeys }),
        }, controller.signal);
        showTask(data);
    });
}

function operate(operation: TaskOperation) {
    const id = task.value?.id;
    if (id === undefined) return;
    return run(async () => {
        const { data } = await machineApi.operate(id, operation, controller.signal);
        showTask(data);
        if (operation === 'process') emit('updated');
    });
}

onMounted(() => run(async () => {
    const [{ data }] = await Promise.all([machineApi.providers(controller.signal), loadTasks()]);
    providers.value = data;
}));
onScopeDispose(() => controller.abort());
</script>

<template>
  <UiModal open scrollable editor-icon="languages" size="lg" :busy="busy" :title="t('admin.translations.machine.title')" @close="$emit('close')">
    <div class="space-y-5">
      <UiForm validation-route="audience.admin.translation-workspace.machine.preview" class="ui-editor-form" @submit="preview">
        <div class="ui-editor-grid">
          <FormField name="provider" icon="languages" id="translation-provider" :label="t('admin.translations.machine.provider')" :disabled="busy">
            <FormSelect v-model="choice" :options="providerOptions" />
          </FormField>
          <FormField name="selection" icon="languages" id="translation-selection" :label="t('admin.translations.machine.selection')" :disabled="busy">
            <FormSelect v-model="selection" :options="selectionOptions" />
          </FormField>
        </div>
        <p class="text-sm text-secondary"><UiFlagLabel :locale="locale" /><template v-if="group"> · <bdi>{{ group }}</bdi></template></p>
        <p v-if="provider?.external" class="text-sm text-secondary">{{ t('admin.translations.machine.externalNotice') }}</p>
        <UiRegion class="ui-editor-actions">
          <UiButton icon="integrations" type="submit" :disabled="busy || !provider?.configured">{{ t('admin.translations.machine.prepare') }}</UiButton>
        </UiRegion>
      </UiForm>
      <UiAlert v-if="failure" variant="danger" :message="failure" announce />
      <section v-if="task" class="space-y-3 rounded-lg border border-subtle p-4" aria-live="polite">
        <div class="flex flex-wrap items-center gap-2">
          <UiHeading as="h3" size="sm">{{ providerName(task.provider) }} · <UiFlagLabel :locale="task.locale" /></UiHeading>
          <UiBadge>{{ statusName(task.status) }}</UiBadge>
        </div>
        <UiProgress :value="task.total - task.remaining" :max="task.total" :label="t('admin.translations.machine.progress')" show-value />
        <dl class="grid grid-cols-2 gap-3 sm:grid-cols-3">
          <UiDescriptionItem v-for="metric in counters" :key="metric" icon="statistics" :label="t(`admin.translations.machine.${metric}`)" term-class="text-sm text-secondary">
              {{ count(task[metric]) }}
          </UiDescriptionItem>
          <UiDescriptionItem v-if="task.external" icon="statistics" :label="t('admin.translations.machine.estimatedCharacters')" term-class="text-sm text-secondary">
              {{ count(task.estimated_characters) }}
          </UiDescriptionItem>
        </dl>
        <p v-if="task.external && task.estimated_cost === null" class="text-sm text-secondary">{{ t('admin.translations.machine.priceUnavailable') }}</p>
        <p v-if="task.truncated" class="text-sm text-secondary">{{ t('admin.translations.machine.truncated') }}</p>
        <p v-if="task.uncertain_characters > 0" class="text-sm text-secondary">{{ t('admin.translations.machine.uncertain') }} · {{ count(task.uncertain_characters) }}</p>
        <p v-if="task.can_process" class="text-sm text-secondary">{{ t('admin.translations.machine.stepHint') }}</p>
        <ul v-if="task.errors.length" class="space-y-1 text-sm text-secondary">
          <li v-for="item in task.errors" :key="item.key" class="wrap-anywhere"><bdi>{{ item.key }}</bdi> · {{ t(`translations.machine.errors.${item.code}`, t('translations.machine.errors.provider_error')) }}</li>
        </ul>
        <UiRegion layout="actions">
          <UiButton icon="settings" v-for="operation in operations" :key="operation" :variant="operation === 'process' ? 'primary' : 'secondary'"
            :disabled="busy" @click="operate(operation)">{{ t(`admin.translations.machine.${operation}`) }}</UiButton>
        </UiRegion>
      </section>
      <section class="space-y-3">
        <UiHeading as="h3" size="sm">{{ t('admin.translations.machine.jobs') }}</UiHeading>
        <p v-if="!tasks.length && !busy" class="text-sm text-secondary">{{ t('admin.translations.machine.empty') }}</p>
        <ul class="space-y-2">
          <li v-for="item in tasks" :key="item.id">
            <UiButton icon="tasks" variant="ghost" :disabled="busy" :aria-pressed="item.id === task?.id" @click="showTask(item)">
              {{ providerName(item.provider) }} · {{ statusName(item.status) }} · {{ count(item.total - item.remaining) }}/{{ count(item.total) }}
            </UiButton>
          </li>
        </ul>
        <UiPagination :page="page" :last-page="lastPage" :disabled="busy" @update:page="(next: number) => run(() => loadTasks(next))" />
      </section>
    </div>
  </UiModal>
</template>
