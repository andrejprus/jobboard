<script setup>
import '../../../scss/components/_kanban.scss';
import { useLanguageStore } from '@/stores/language';
import { ref } from 'vue';
import FormSelect from '../forms/FormSelect.vue';
import UiBadge from './UiBadge.vue';
import UiSkeleton from '../feedback/UiSkeleton.vue';

const { text: t } = useLanguageStore();
const props = defineProps({
    columns: { type: Array, required: true },
    columnKey: { type: String, default: 'key' },
    labelKey: { type: String, default: 'name' },
    itemsKey: { type: String, default: 'applications' },
    itemKey: { type: String, default: 'id' },
    label: String,
    emptyText: String,
    moveLabel: String,
    movable: { type: Boolean, default: true },
    draggable: { type: Boolean, default: true },
    disabled: Boolean,
    readonly: Boolean,
    loading: Boolean,
    canMove: { type: Function, default: () => true },
});
const emit = defineEmits(['move']);
const moving = ref(null);
const keyOf = (column) => column[props.columnKey];
const labelOf = (column) => column[props.labelKey];
const itemsOf = (column) => Array.isArray(column[props.itemsKey]) ? column[props.itemsKey] : [];
const itemName = (item) => item.label ?? item.title ?? item.name ?? item.candidate?.name ?? String(item[props.itemKey]);

function permitted(item, from, to) {
    return props.movable && !props.disabled && !props.readonly && !props.loading && from !== to && props.canMove(item, from, to);
}

function move(item, from, to) {
    if (permitted(item, from, to)) emit('move', { item, from, to });
}

function dragStart(event, item, column) {
    moving.value = { item, from: keyOf(column) };
    if (event.dataTransfer) {
        event.dataTransfer.effectAllowed = 'move';
        event.dataTransfer.setData('text/plain', String(item[props.itemKey]));
    }
}

function dragOver(event, column) {
    const entry = moving.value;
    if (!entry || !permitted(entry.item, entry.from, keyOf(column))) return;
    event.preventDefault();
    if (event.dataTransfer) event.dataTransfer.dropEffect = 'move';
}

function drop(event, column) {
    const entry = moving.value;
    if (!entry) return;
    event.preventDefault();
    move(entry.item, entry.from, keyOf(column));
    moving.value = null;
}

function choose(event, item, column) {
    const target = props.columns.find((entry) => String(keyOf(entry)) === event.target.value);
    event.target.value = '';
    if (target) move(item, keyOf(column), keyOf(target));
}

function targets(item, column) {
    return props.columns.filter((target) => permitted(item, keyOf(column), keyOf(target)));
}
</script>

<template>
  <div class="ui-kanban" role="region" tabindex="0" :aria-label="label ?? t('components.kanban.label')" :aria-busy="loading || undefined">
    <section v-for="column in columns" :key="keyOf(column)" class="ui-kanban-column"
      :data-drop-target="moving && permitted(moving.item, moving.from, keyOf(column)) || undefined"
      @dragover="dragOver($event, column)" @drop="drop($event, column)">
      <header class="ui-kanban-heading">
        <h2><slot name="column-title" :column="column">{{ labelOf(column) }}</slot></h2>
        <UiBadge v-if="!loading || column.count != null || itemsOf(column).length" size="sm">{{ column.count ?? itemsOf(column).length }}</UiBadge>
      </header>
      <div v-if="loading && !itemsOf(column).length" class="ui-kanban-cards" aria-hidden="true">
        <div v-for="row in 2" :key="row" class="ui-kanban-card space-y-2">
          <UiSkeleton width="70%" /><UiSkeleton width="45%" />
        </div>
      </div>
      <p v-else-if="!itemsOf(column).length" class="ui-kanban-empty"><slot name="empty" :column="column">{{ emptyText ?? t('components.kanban.empty') }}</slot></p>
      <ul class="ui-kanban-cards">
        <li v-for="item in itemsOf(column)" :key="item[itemKey]" class="ui-kanban-card"
          :draggable="draggable && targets(item, column).length > 0" @dragstart="dragStart($event, item, column)" @dragend="moving = null">
          <slot name="card" :item="item" :column="column">{{ itemName(item) }}</slot>
          <FormSelect v-if="targets(item, column).length" icon="ats" class="ui-kanban-move" model-value="" :clearable="false"
            :options="targets(item, column).map(target => ({ value: keyOf(target), label: labelOf(target) }))"
            :placeholder="moveLabel ?? t('components.kanban.move')"
            :aria-label="t('components.kanban.moveItem', undefined, { action: moveLabel ?? t('components.kanban.move'), item: itemName(item) })"
            @change="choose($event, item, column)" />
        </li>
      </ul>
    </section>
  </div>
</template>
