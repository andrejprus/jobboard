<script setup>
import { autoUpdate, computePosition, flip, offset, shift, size } from '@floating-ui/dom';
import { computed, onBeforeUnmount, onMounted, provide, useTemplateRef } from 'vue';
import { useLanguageStore } from '@/stores/language';
import UiIcon from '../icons/UiIcon.vue';
import UiCountryFlag from '../data-display/UiCountryFlag.vue';
import { formFieldKey } from './formContext';
import { fieldIcon } from './fieldIcons';
import FormCombobox from './FormCombobox.vue';
import '../../../scss/components/_admin-select.scss';

const props = defineProps({
    trigger: { type: Object, required: true },
    opening: { type: Object, required: true },
    listId: { type: String, required: true },
    options: { type: Array, required: true },
    remote: Boolean,
    results: Array,
    optionsLoading: Boolean,
    optionsFailed: Boolean,
    hasMore: Boolean,
    placeholder: String,
    flagKind: String,
    icon: String,
});
const emit = defineEmits(['choose', 'close', 'search', 'more', 'retry']);
// The search string is local. Only the original select submits and validates the field.
provide(formFieldKey, null);
const { text: t } = useLanguageStore();
const panel = useTemplateRef('panel');
const search = useTemplateRef('search');
// Page changes can reorder the native options while the search panel stays open.
const key = (value) => typeof value + ':' + String(value);
const offsetIndex = Number(Boolean(props.placeholder));
const selected = props.placeholder && props.trigger.selectedIndex === 0
    ? 'placeholder' : key(props.options[props.trigger.selectedIndex - offsetIndex]?.value);
const actionIcons = {
    admin: 'admin', candidate: 'candidate', employer: 'companies', active: 'success', pending: 'pending',
    block: 'blocked', blocked: 'blocked', unblock: 'success', revoke_sessions: 'security', notify: 'notifications',
    approve: 'confirm', reject: 'reject', hide: 'hide', archive: 'archive', restore: 'restore',
};
const choices = computed(() => {
    const indexes = new Map(props.options.map(({ value }, index) => [value, index + offsetIndex]));
    const options = props.results ?? props.options;
    const rows = options.filter(({ value }) => indexes.has(value)).map((option) => {
        const code = option.code ?? option.value;
        const icon = option.icon ?? (Object.hasOwn(actionIcons, code) ? actionIcons[code] : fieldIcon(code, props.icon));
        const flag = props.flagKind && typeof code === 'string'
            ? props.flagKind === 'language' ? { locale: code } : { code }
            : null;
        const index = indexes.get(option.value);
        const original = props.options[index - offsetIndex];
        return { ...option, disabled: original.disabled || option.disabled, index, value: key(option.value), icon, flag };
    });
    if (props.placeholder && !props.results && (!props.remote || rows.length)) {
        rows.unshift({ value: 'placeholder', index: 0, label: props.placeholder, disabled: props.trigger.required, icon: props.icon });
    }
    return rows;
});

let stop;
function outside(event) {
    if (event.target !== props.trigger && !panel.value?.contains(event.target)) emit('close');
}

onMounted(() => {
    const anchor = props.trigger;
    const element = panel.value;
    // Keep the search in the same form/dialog for focus handling, above scroll containers.
    if (typeof element.showPopover === 'function') {
        element.setAttribute('popover', 'manual');
        element.showPopover();
    }
    document.addEventListener('pointerdown', outside, true);
    const padding = 8;
    stop = autoUpdate(anchor, element, async () => {
        const { x, y } = await computePosition(anchor, element, {
            placement: 'bottom-start',
            strategy: 'fixed',
            middleware: [
                offset(4), flip({ padding }), shift({ padding }),
                size({ padding, apply({ availableHeight, rects }) {
                    element.style.maxHeight = Math.max(0, availableHeight) + 'px';
                    element.style.width = rects.reference.width + 'px';
                } }),
            ],
        });
        Object.assign(element.style, { left: x + 'px', top: y + 'px' });
    });
    search.value.openSearchPanel(props.opening);
});

onBeforeUnmount(() => {
    document.removeEventListener('pointerdown', outside, true);
    stop?.();
});
</script>

<template>
    <div ref="panel" class="form-select-search" @keydown.esc.capture.stop.prevent="emit('close', true)"
        @keydown.alt.up.capture.stop.prevent="emit('close', true)" @input.stop @change.stop @compositionstart.stop @compositionend.stop>
        <FormCombobox ref="search" search-panel :clearable="false" :options="choices" :filter="!remote"
            :options-loading="optionsLoading" :options-failed="optionsFailed" :has-more="hasMore"
            @search="emit('search', $event)" @more="emit('more')" @retry="emit('retry')"
            :listbox-id="listId" :model-value="selected" :data-validation-field="listId"
            :aria-label="t('common.ui.search')" :placeholder="t('common.ui.search')"
            @close="emit('close')" @select="emit('choose', $event.index)">
            <template #option="{ option }">
                <span class="form-select-choice" :lang="option.lang" :dir="option.dir">
                    <UiCountryFlag v-if="option.flag" v-bind="option.flag">
                        <UiIcon :name="option.icon" decorative />
                    </UiCountryFlag>
                    <UiIcon v-else :name="option.icon" decorative />
                    <span>{{ option.label }}</span>
                </span>
            </template>
        </FormCombobox>
    </div>
</template>
