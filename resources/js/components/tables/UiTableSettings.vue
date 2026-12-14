<script setup>
import { computed, nextTick, useId } from 'vue';
import { useLanguageStore } from '@/stores/language';
import UiForm from '../forms/UiForm.vue';
import FormCheckboxGroup from '../forms/FormCheckboxGroup.vue';
import FormCheckbox from '../forms/FormCheckbox.vue';
import FormField from '../forms/FormField.vue';
import FormInput from '../forms/FormInput.vue';
import FormSelect from '../forms/FormSelect.vue';
import UiIcon from '../icons/UiIcon.vue';
import UiButton from '../ui/UiButton.vue';
import UiIconButton from '../ui/UiIconButton.vue';
import UiPopover from '../overlays/UiPopover.vue';
import { tableViewNameLimit } from './tableViewPreferences';

const props = defineProps({
    presentation: { type: Object, required: true },
    table: { type: Object, required: true },
    label: { type: Function, required: true },
    locked: Boolean,
    canPin: Boolean,
});
const { text: t } = useLanguageStore();
const {
    activePin, columnSizes, density, layoutEnabled, showColumnOptions,
    columnOptions, currentColumn, editedColumn, changeWidth, pinColumn,
    activeView, views, viewName, viewNameIssue, viewMessage, storageAvailable,
    selectView, selectDensity, saveView, resetView,
} = props.presentation;
const viewSelectId = useId();
const savedViews = computed(() => views.value.map(({ name }) => ({ label: name, value: name })));
const orderedColumns = computed(() => props.table.getAllLeafColumns());
const optionalColumns = computed(() => orderedColumns.value.filter(column => column.getCanHide()).map(column => column.id));
const shown = computed({
    get: () => orderedColumns.value.filter(column => column.getIsVisible()).map(column => column.id),
    set: ids => props.table.setColumnVisibility(Object.fromEntries(optionalColumns.value.filter(id => !ids.includes(id)).map(id => [id, false]))),
});
const widthOptions = computed(() => [
    { value: 'auto', label: t('components.table.widthAuto') },
    { value: 'narrow', label: t('components.table.widthNarrow') },
    { value: 'standard', label: t('components.table.widthStandard') },
    { value: 'wide', label: t('components.table.widthWide') },
]);
const densityOptions = computed(() => [
    { value: 'compact', label: t('components.table.compact') },
    { value: 'comfortable', label: t('components.table.comfortable') },
    { value: 'spacious', label: t('components.table.spacious') },
]);

function moveColumn(index, direction, { currentTarget }) {
    const next = orderedColumns.value.map(({ id }) => id);
    const target = index + direction;
    if (props.locked || target < 0 || target >= next.length) return;
    [next[index], next[target]] = [next[target], next[index]];
    props.table.setColumnOrder(next);
    // Keep this local action synchronous so UiButton stays focusable during the DOM update.
    nextTick(() => currentTarget.focus({ preventScroll: true }));
}

function removeView() {
    props.presentation.removeView();
    nextTick(() => document.getElementById(viewSelectId)?.focus());
}
</script>

<template>
  <div class="ui-table-presentation">
    <UiPopover v-if="showColumnOptions" placement="bottom-end">
      <template #trigger="{ attrs }">
        <UiButton v-bind="attrs" variant="ghost" size="sm">
          <UiIcon name="lucide:columns-3" size="inline" />{{ t('components.table.columns') }}
        </UiButton>
      </template>
      <fieldset class="ui-table-options grid gap-2">
        <legend class="sr-only">{{ t('components.table.columns') }}</legend>
        <FormCheckboxGroup v-if="optionalColumns.length > 1" v-model="shown" :values="optionalColumns"
          :disabled="locked" icon="lucide:columns-3" :all-label="t('components.table.showAllColumns')" />
        <div v-for="(column, index) in orderedColumns" :key="column.id" class="flex items-center justify-between gap-2">
          <FormCheckbox icon="confirm" :model-value="column.getIsVisible()" :label="label(column.columnDef.meta)"
            :disabled="locked || !column.getCanHide()" @update:model-value="column.toggleVisibility($event)" />
          <div class="flex gap-1">
            <UiIconButton variant="ghost" size="sm" :label="t('components.table.moveUp', undefined, { column: label(column.columnDef.meta) })"
              :aria-disabled="locked || index === 0" @click="moveColumn(index, -1, $event)"><UiIcon name="collapse" /></UiIconButton>
            <UiIconButton variant="ghost" size="sm" :label="t('components.table.moveDown', undefined, { column: label(column.columnDef.meta) })"
              :aria-disabled="locked || index === orderedColumns.length - 1" @click="moveColumn(index, 1, $event)"><UiIcon name="expand" /></UiIconButton>
          </div>
        </div>
        <div v-if="canPin && columnOptions.length" class="grid gap-2 border-t border-subtle pt-2">
          <FormField icon="layout" :label="t('components.table.columnLayout')" :disabled="locked">
            <FormSelect :model-value="currentColumn" :options="columnOptions" :clearable="false" @update:model-value="editedColumn = $event" />
          </FormField>
          <FormField icon="layout" :label="t('components.table.columnWidth')" :disabled="locked">
            <FormSelect :model-value="columnSizes[currentColumn] ?? 'auto'" :options="widthOptions" :clearable="false" @update:model-value="changeWidth" />
          </FormField>
          <FormCheckbox icon="confirm" :model-value="activePin === currentColumn" :label="t('components.table.pinColumn')" :disabled="locked"
            @update:model-value="pinColumn" />
        </div>
      </fieldset>
    </UiPopover>
    <UiPopover v-if="layoutEnabled" placement="bottom-end">
      <template #trigger="{ attrs }">
        <UiButton v-bind="attrs" variant="ghost" size="sm">
          <UiIcon name="lucide:panels-top-left" size="inline" />{{ t('components.table.views') }}
        </UiButton>
      </template>
      <div class="ui-table-views grid gap-3">
        <FormField icon="layout" :label="t('components.table.savedView')" :id="viewSelectId" :disabled="locked">
          <FormSelect :model-value="activeView" :options="savedViews"
            :placeholder="t('components.table.customView')" :clearable="false" @update:model-value="selectView" />
        </FormField>
        <FormField icon="layout" :label="t('components.table.density')" :disabled="locked">
          <FormSelect :model-value="density" :options="densityOptions" :clearable="false" @update:model-value="selectDensity" />
        </FormField>
        <UiForm :validation-issues="{ name: viewNameIssue && t(viewNameIssue) }" class="ui-table-view-form grid gap-2" @submit="saveView">
          <FormField icon="edit" :label="t('components.table.viewName')" name="name" :disabled="locked" required>
            <FormInput v-model="viewName" :maxlength="tableViewNameLimit" :clearable="false" autocomplete="off" />
          </FormField>
          <div class="ui-table-view-actions">
            <UiButton icon="save" type="submit" size="sm" :disabled="locked || !viewName.trim()">{{ t('components.table.saveView') }}</UiButton>
            <UiButton icon="delete" type="button" size="sm" variant="secondary" :disabled="locked || !activeView" @click="removeView">
              {{ t('components.table.removeView') }}
            </UiButton>
            <UiButton icon="restore" type="button" size="sm" variant="ghost" :disabled="locked" @click="resetView">
              {{ t('components.table.resetView') }}
            </UiButton>
          </div>
        </UiForm>
        <p class="text-meta text-secondary" :class="{ 'sr-only': !viewMessage && storageAvailable }" role="status">
          {{ !storageAvailable ? t('components.table.viewStorageUnavailable') : viewMessage ? t(viewMessage) : '' }}
        </p>
      </div>
    </UiPopover>
  </div>
</template>
