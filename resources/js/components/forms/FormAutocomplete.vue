<script setup lang="ts">
import { computed, nextTick, ref, shallowRef, useId, useTemplateRef, watch } from 'vue';
import {
    AutocompleteAnchor, AutocompleteContent, AutocompleteGroup, AutocompleteInput,
    AutocompleteItem, AutocompleteLabel, AutocompletePortal, AutocompleteRoot,
    AutocompleteTrigger, AutocompleteViewport,
} from 'reka-ui';
import { useLanguageStore } from '@/stores/language';
import UiIcon from '../icons/UiIcon.vue';
import type { IconName } from '../icons/registry';
import UiSpinner from '../feedback/UiSpinner.vue';
import InputGroup from './InputGroup.vue';
import InputActionButton from './InputActionButton.vue';
import FormClearButton from './FormClearButton.vue';
import { useCompositeField, useFormControl } from './formContext';
import { useSuggestions, type Suggestion, type SuggestionSource } from './autocomplete';

defineOptions({ inheritAttrs: false });
const props = withDefaults(defineProps<SuggestionSource & {
    id?: string;
    name?: string;
    icon?: string;
    type?: 'text' | 'search';
    disabled?: boolean;
    readonly?: boolean;
    loading?: boolean;
    invalid?: boolean;
    required?: boolean;
    pending?: boolean;
    clearable?: boolean;
}>(), { type: 'text', clearable: true });
const model = defineModel<string | null, string, string | null | undefined, string>();
const emit = defineEmits<{ clear: []; select: [item: Suggestion]; submitText: [event: KeyboardEvent] }>();
const { text: t } = useLanguageStore();
const control = useFormControl(props);
const { id: inputId, locked } = control;
const field = useTemplateRef<HTMLInputElement>('field');
const target = shallowRef<HTMLElement>();
const text = computed(() => model.value ?? '');
const { onFocus, onBlur } = useCompositeField(control, () => field.value, () => text.value);
const icon = computed(() => (props.icon || (props.type === 'search' ? 'search' : 'edit')) as IconName);
const { requested, open, groups, eligible, loading, failed } = useSuggestions(props, () => text.value, () => locked.value);
const busy = computed(() => loading.value || props.pending || control.loading.value);
const items = computed(() => groups.value.flatMap(group => group.items));
const prefix = useId();
const ids = computed(() => new Map(items.value.map((item, index) => [item, prefix + '-option-' + index])));
const optionId = (item: typeof items.value[number]) => ids.value.get(item)!;
const active = ref(-1);
const selected = computed(() => items.value[active.value]);
const trigger = computed(() => props.type !== 'search' && eligible.value && !props.loadSuggestions && Boolean(props.suggestions?.length));
const focus = () => field.value?.focus({ preventScroll: true });
defineExpose({ focus });

function toggle(value: boolean) {
    if (value && locked.value) return;
    if (value) target.value = field.value?.closest('dialog[open]') ?? document.body;
    requested.value = value;
    active.value = -1;
}

function update(value: string) {
    if (locked.value) return;
    model.value = value;
    toggle(Boolean(value.trim()));
}

// The panel can be teleported outside UiForm. Notify live validation on its
// actual named input after Vue syncs the selected (or cleared) text.
function commit(value: string) {
    const changed = text.value !== value;
    model.value = value;
    toggle(false);
    if (changed) void nextTick(() => field.value?.dispatchEvent(new Event('change', { bubbles: true })));
    focus();
}

function select(item: typeof items.value[number]) {
    if (locked.value || !open.value || !items.value.includes(item)) return;
    commit(item.value);
    emit('select', item);
}

function clear() {
    if (locked.value) return;
    commit('');
    emit('clear');
}

// Reka highlights a match while typing. A search form must still submit the
// user's exact text until an option is deliberately chosen with the arrows.
function keyboard(event: KeyboardEvent) {
    if (locked.value) return;
    if (event.isComposing || event.keyCode === 229) {
        event.stopImmediatePropagation();
        return;
    }
    if (event.key === 'Tab') {
        toggle(false);
        return;
    }
    if (event.key === 'Escape' && open.value) {
        event.preventDefault();
        event.stopImmediatePropagation();
        toggle(false);
        return;
    }
    if (event.key === 'Enter') {
        event.stopImmediatePropagation();
        if (open.value && selected.value) {
            event.preventDefault();
            select(selected.value);
        } else {
            toggle(false);
            emit('submitText', event);
        }
        return;
    }
    if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
        active.value = -1;
        return;
    }
    if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return;
    event.stopImmediatePropagation();
    const boundary = event.key === 'Home' || event.key === 'End';
    if (event.shiftKey || (boundary && (!open.value || !(event.ctrlKey || event.metaKey)))) {
        active.value = -1;
        return;
    }
    if (!eligible.value || (event.altKey && event.key === 'ArrowUp' && !open.value)) return;
    event.preventDefault();
    if (event.altKey) {
        toggle(event.key === 'ArrowDown');
        return;
    }
    if (!open.value) toggle(true);
    const step = event.key === 'ArrowDown' || event.key === 'Home' ? 1 : -1;
    const length = items.value.length;
    if (!length) return;
    active.value = boundary || active.value < 0 ? (step > 0 ? 0 : length - 1) : (active.value + length + step) % length;
    void nextTick(() => {
        if (selected.value) document.getElementById(optionId(selected.value))?.scrollIntoView?.({ block: 'nearest' });
    });
}

watch(items, (rows, previous) => {
    if (previous.length && rows !== previous) active.value = -1;
});
</script>

<template>
    <AutocompleteRoot class="form-autocomplete" :model-value="text" :open="open" ignore-filter
        :disabled="control.unavailable.value" :highlight-on-hover="false" :open-on-click="eligible"
        @update:model-value="update" @update:open="toggle">
        <AutocompleteAnchor>
            <InputGroup :icon="icon">
                <AutocompleteInput as-child :model-value="text">
                    <input ref="field" v-bind="{ ...$attrs, ...control.attributes($attrs) }" :type="type" :maxlength="maxlength"
                        class="form-control" :enterkeyhint="type === 'search' ? 'search' : undefined"
                        :aria-activedescendant="selected ? optionId(selected) : undefined"
                        :aria-busy="busy || $attrs['aria-busy'] || undefined" @focus="onFocus" @blur="onBlur"
                        @pointerdown="active = -1" @keydown.capture="keyboard">
                </AutocompleteInput>
                <template #actions>
                    <UiSpinner v-if="busy" size="sm" class="form-input-spinner" />
                    <slot name="before-actions" :id="inputId" :locked="locked" />
                    <FormClearButton v-if="clearable && text && !locked" @click="clear" />
                    <slot name="actions" :id="inputId" :locked="locked" />
                    <AutocompleteTrigger v-if="trigger && !locked" as-child>
                        <InputActionButton :action="open ? 'collapse' : 'expand'" keep-focus tabindex="0" />
                    </AutocompleteTrigger>
                </template>
            </InputGroup>
        </AutocompleteAnchor>
        <AutocompletePortal v-if="open" :to="target">
            <AutocompleteContent position="popper" align="start" :side-offset="4" :collision-padding="8"
                class="form-option-panel form-autocomplete-panel" :aria-label="t('components.combobox.options')"
                :hide-when-empty="false" @escape-key-down.prevent="toggle(false)">
                <AutocompleteViewport>
                    <AutocompleteGroup v-for="group in groups" :key="group.label">
                        <AutocompleteLabel v-if="group.label" class="block px-3 py-2 text-sm font-semibold text-secondary">{{ group.label }}</AutocompleteLabel>
                        <AutocompleteItem v-for="item in group.items" :key="item.label" :id="optionId(item)"
                            :value="item.value" :text-value="item.label" class="form-option" :data-active="item === selected"
                            @mousedown.prevent @select.prevent="select(item)">
                            <span class="ui-row text-sm">
                                <UiIcon :name="(item.icon || icon) as IconName" decorative />
                                <span v-if="item.match" dir="auto">{{ item.match.before }}<strong>{{ item.match.hit }}</strong>{{ item.match.after }}</span>
                                <span v-else dir="auto">{{ item.label }}</span>
                            </span>
                        </AutocompleteItem>
                    </AutocompleteGroup>
                    <div v-if="!items.length" role="option" aria-disabled="true" aria-selected="false" class="form-hint px-3 py-2">
                        <span role="status">
                            {{ busy ? t('common.ui.loading') : failed ? t('common.reference.unavailable') : t('components.ui.no-matching-options') }}
                        </span>
                    </div>
                </AutocompleteViewport>
            </AutocompleteContent>
        </AutocompletePortal>
    </AutocompleteRoot>
</template>
