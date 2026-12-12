<script setup lang="ts">
import { computed, ref, shallowRef, watch } from 'vue';
import StateBlock from '@/components/feedback/StateBlock.vue';
import FormField from '@/components/forms/FormField.vue';
import FormSearchInput from '@/components/forms/FormSearchInput.vue';
import FormRadioGroup from '@/components/forms/FormRadioGroup.vue';
import FormSelect from '@/components/forms/FormSelect.vue';
import { useFormControl } from '@/components/forms/formContext';
import UiIcon from '@/components/icons/UiIcon.vue';
import type { IconName, LucideIconName } from '@/components/icons/registry';
import UiPagination from '@/components/navigation/UiPagination.vue';
import UiModal from '@/components/overlays/UiModal.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { formatNumber } from '@/localization/format';
import { useDisabledIcons, useIconLabels } from '@/composables/useIconLabels';
import { useLanguageStore } from '@/stores/language';

type IconStyle = 'outline' | 'filled';

interface CatalogIcon {
    code: LucideIconName;
    icon_name: string;
    label: string;
    category: string;
    variant: IconStyle;
    tags: string[];
    aliases: string[];
}

const model = defineModel<string>({ default: '' });
const props = defineProps<{
    id?: string;
    label?: string;
    defaultCode?: string;
    disabled?: boolean;
    readonly?: boolean;
    compact?: boolean;
}>();
const { id, locked, attributes } = useFormControl(props);
const language = useLanguageStore();
const { text: t } = language;
const pageSize = 24;
const recentKey = 'jobboard:recent-icon-codes';
const recentLimit = 6;
const previewSizes = [16, 18, 20, 24] as const;
const strokeWidths = [1, 1.5, 2, 2.5, 3];
const commonTerms = new Set([
    'home', 'briefcase', 'building', 'building-community', 'users', 'user', 'search', 'settings', 'file', 'mail',
    'calendar', 'check', 'x', 'star', 'heart', 'plus', 'download', 'upload', 'clock', 'map-pin', 'bell',
]);

const catalog = shallowRef<CatalogIcon[]>([]);
const open = ref(false);
const showValue = computed(() => !props.compact && !!model.value && !['jobs', 'companies'].includes(model.value));
const iconLabels = useIconLabels(computed(() => open.value || showValue.value));
const disabledCodes = useDisabledIcons(open);
const loading = ref(false);
const failed = ref(false);
const initial = ref('');
const search = ref('');
const category = ref('');
const variantFilter = ref<IconStyle | 'all'>('outline');
const page = ref(1);
const draft = ref('');
const previewSize = ref<typeof previewSizes[number]>(24);
const stroke = ref(2);
const recentCodes = shallowRef<Array<{ code: string; source: string }>>([]);
const valueCode = ref('');
const resolvedDefault = ref('');
const legacyNames = shallowRef(new Map<string, string[]>());

const byCode = computed(() => new Map<string, CatalogIcon>(catalog.value.map((icon) => [icon.code, icon])));
const recents = computed(() => {
    const allowed = new Map<string, CatalogIcon>();
    for (const { code, source } of recentCodes.value) {
        const icon = byCode.value.get(code);
        if (icon && !disabledCodes.value.has(code) && !disabledCodes.value.has(source)) allowed.set(code, icon);
        if (allowed.size === recentLimit) break;
    }
    return [...allowed.values()];
});
const selected = computed(() => byCode.value.get(draft.value));
const canApply = computed(() => !!selected.value && draft.value !== initial.value && !disabledCodes.value.has(draft.value));
const resetCode = computed(() => props.defaultCode || '');
const canReset = computed(() => model.value !== resetCode.value && (!resetCode.value
    || (byCode.value.has(resolvedDefault.value) && !disabledCodes.value.has(resetCode.value) && !disabledCodes.value.has(resolvedDefault.value))));
const triggerLabel = computed(() => props.label || t('icons.picker.open'));
const fieldAria = computed(() => attributes());

function stem(code: string): string {
    return code.replace(/^(?:lucide|tabler):/u, '').replace(/-filled$/u, '');
}

function labelOf(code: string, icon = byCode.value.get(code)): string {
    if (!code) return t('icons.picker.no_selection');
    if (code === 'jobs') return t('navigation.public.jobs');
    if (code === 'companies') return t('navigation.public.companies');
    const name = stem(code);
    if (Object.hasOwn(iconLabels.value, name)) return iconLabels.value[name];
    const fallback = icon?.label ?? name.replace(/-/gu, ' ');
    return commonTerms.has(name) ? t(`icons.term.${name}`, fallback) : fallback;
}

function categoryLabel(key: string): string {
    return t(`icons.category.${key}`, key.replace(/-/gu, ' '));
}

function normalize(text: string): string {
    return text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().replace(/[^\p{L}\p{N}]+/gu, ' ').trim();
}

watch([model, showValue], async ([code, visible], _, onCleanup) => {
    valueCode.value = '';
    if (!visible || !code || !/^(?:tabler:|lucide:)?[a-z0-9-]+$/u.test(code)) return;
    let active = true;
    onCleanup(() => { active = false; });
    try {
        const { resolveAlias } = await import('virtual:lucide-icon-loader');
        const result = await resolveAlias(code);
        if (active && result) valueCode.value = result;
    } catch {
        // Keep the original value visible if the local bundle is temporarily unavailable.
    }
}, { immediate: true });

watch(search, async (phrase) => {
    if (!phrase.trim() || legacyNames.value.size) return;
    try {
        const { aliases } = await import('virtual:lucide-icon-aliases');
        const grouped = new Map<string, string[]>();
        for (const [name, code] of Object.entries(aliases)) {
            const names = grouped.get(code) ?? [];
            names.push(name);
            grouped.set(code, names);
        }
        legacyNames.value = grouped;
    } catch {
        // The current catalog and its synonyms remain available without the compatibility chunk.
    }
});

const categories = computed(() => {
    const collator = new Intl.Collator(language.current);
    return [...new Set(catalog.value.map(({ category }) => category))]
        .map((key) => ({ value: key, label: categoryLabel(key) }))
        .sort((left, right) => collator.compare(left.label, right.label));
});
function describe(icon: CatalogIcon): string {
    return t('icons.picker.description', undefined, {
        name: labelOf(icon.code, icon), category: categoryLabel(icon.category),
        style: t(icon.variant === 'filled' ? 'icons.picker.filled' : 'icons.picker.outline'),
    });
}

function synonyms(icon: CatalogIcon): string[] {
    const words = new Set<string>();
    for (const tag of icon.tags) {
        const slug = tag.replaceAll(' ', '-');
        if (Object.hasOwn(iconLabels.value, slug)) words.add(iconLabels.value[slug]);
    }
    if (stem(icon.code).startsWith('briefcase')) {
        words.add(t('icons.term.work'));
        words.add(t('navigation.public.jobs'));
    }
    return [...words];
}

const searchIndex = computed(() => !open.value ? [] : catalog.value.map((icon) => ({
    icon,
    name: normalize(`${icon.label} ${icon.code} ${icon.icon_name} ${labelOf(icon.code, icon)}`),
    terms: normalize([
        ...icon.tags, ...icon.aliases, ...(legacyNames.value.get(icon.code) ?? []), icon.category, categoryLabel(icon.category),
        ...synonyms(icon),
    ].join(' ')),
})));
const matches = computed(() => {
    const query = search.value.trim().toLowerCase();
    const phrase = normalize(query.replace(/^(?:tabler|lucide):/u, ''));
    const technical = /^(?:lucide|tabler):/u.test(query);
    const words = phrase ? phrase.split(' ') : [];
    const exact: CatalogIcon[] = [];
    const direct: CatalogIcon[] = [];
    const related: CatalogIcon[] = [];
    for (const { icon, name, terms } of searchIndex.value) {
        if (disabledCodes.value.has(icon.code)) continue;
        if (category.value && icon.category !== category.value) continue;
        if (variantFilter.value !== 'all' && icon.variant !== variantFilter.value) continue;
        if (technical && (query === icon.code || icon.aliases.includes(query) ||
            (query.startsWith('tabler:') && legacyNames.value.get(icon.code)?.includes(query.slice(7))))) exact.push(icon);
        else if (words.every((word) => name.includes(word))) direct.push(icon);
        else if (words.every((word) => name.includes(word) || terms.includes(word))) related.push(icon);
    }
    return exact.length ? exact : [...direct, ...related];
});
const pages = computed(() => Math.max(1, Math.ceil(matches.value.length / pageSize)));
const cells = computed(() => matches.value.slice((page.value - 1) * pageSize, page.value * pageSize).map((icon) => ({
    ...icon,
    value: icon.code,
    label: labelOf(icon.code, icon),
    description: describe(icon),
})));
const styleOptions = computed(() => [
    { value: 'outline', label: t('icons.picker.outline') },
    { value: 'filled', label: t('icons.picker.filled') },
    { value: 'all', label: t('icons.picker.all_styles') },
]);
const sizeOptions = computed(() => previewSizes.map((value) => ({ value, label: formatNumber(value, undefined, language.current) })));
const strokeOptions = computed(() => strokeWidths.map((value) => ({ value, label: formatNumber(value, undefined, language.current) })));

watch([search, category, variantFilter, () => language.current], () => { page.value = 1; });
watch(pages, (count) => { if (page.value > count) page.value = count; });

function readRecents(): string[] {
    try {
        const stored = localStorage.getItem(recentKey) ?? '';
        const values: unknown = stored && stored.length < 4096 ? JSON.parse(stored) : [];
        return Array.isArray(values) ? values.filter((value): value is string => typeof value === 'string').slice(0, 40) : [];
    } catch {
        return [];
    }
}

async function loadCatalog(): Promise<void> {
    if (loading.value) return;
    loading.value = true;
    failed.value = false;
    try {
        const [{ records }, { resolveAlias }] = await Promise.all([
            import('virtual:lucide-icon-catalog'), import('virtual:lucide-icon-loader'),
        ]);
        if (!catalog.value.length) {
            catalog.value = records.map(([name, icon_name, category, tags, aliases]) => {
                const code: LucideIconName = `lucide:${name}`;
                const heading = stem(code).replaceAll('-', ' ');
                return { code, icon_name, category, tags, aliases, label: heading[0].toUpperCase() + heading.slice(1),
                    variant: name.endsWith('-filled') ? 'filled' : 'outline' };
            });
        }
        const stored = readRecents();
        const [current, reset, ...recents] = await Promise.all([model.value, resetCode.value, ...stored].map(resolveAlias));
        resolvedDefault.value = reset ?? '';
        recentCodes.value = recents.flatMap((code, index) => code ? [{ code, source: stored[index] }] : []);
        initial.value = current && byCode.value.has(current) ? current : '';
        draft.value = initial.value;
        if (draft.value.endsWith('-filled')) variantFilter.value = 'filled';
    } catch {
        failed.value = true;
    } finally {
        loading.value = false;
    }
}

function resetFilters(): void {
    search.value = '';
    category.value = '';
    variantFilter.value = 'outline';
    page.value = 1;
}

function show(): void {
    if (locked.value) return;
    draft.value = initial.value = '';
    resetFilters();
    open.value = true;
    void loadCatalog();
}

function choose(): void {
    const icon = selected.value;
    if (!icon || locked.value || !canApply.value) return;
    const next = [icon.code, ...recents.value.map(({ code }) => code).filter((code) => code !== icon.code)].slice(0, recentLimit);
    recentCodes.value = next.map(code => ({ code, source: code }));
    try {
        localStorage.setItem(recentKey, JSON.stringify(next));
    } catch {
        // The selection still applies when the browser disables storage.
    }
    model.value = icon.code;
    open.value = false;
}

function restoreDefault(): void {
    if (locked.value || !canReset.value) return;
    model.value = resetCode.value;
    open.value = false;
}
</script>

<template>
  <div class="flex min-w-0 flex-wrap items-center gap-2">
    <span v-if="model && !compact" class="inline-flex min-w-0 items-center gap-2 text-sm text-secondary">
      <UiIcon :name="model as IconName" size="navigation" />
      <span class="wrap-anywhere">{{ labelOf(valueCode || model) }}</span>
    </span>
    <UiButton :id="id" :icon="model && compact ? undefined : 'icons'" variant="secondary" :disabled="locked" aria-haspopup="dialog" :aria-expanded="open"
      :aria-invalid="fieldAria['aria-invalid']" :aria-describedby="fieldAria['aria-describedby']"
      :aria-errormessage="fieldAria['aria-errormessage']" :aria-label="label" @click="show">
      <template v-if="model && compact" #leading><UiIcon :name="model as IconName" size="button" /></template>
      {{ t('icons.picker.open') }}
    </UiButton>

    <UiModal :open="open" :title="triggerLabel" size="xl" @close="open = false">
      <div class="space-y-4">
        <div class="grid min-w-0 grid-cols-2 gap-3 lg:grid-cols-4">
          <FormField icon="search" class="col-span-2 min-w-0" :label="t('icons.picker.search')">
            <FormSearchInput v-model="search" maxlength="120" data-autofocus @keydown.enter.prevent />
          </FormField>
          <FormField icon="category" class="min-w-0" :label="t('icons.picker.category')">
            <FormSelect v-model="category" :disabled="loading || failed" :options="categories"
              :placeholder="t('icons.picker.all_categories')" />
          </FormField>
          <FormField icon="palette" class="min-w-0" :label="t('icons.picker.style')">
            <FormSelect v-model="variantFilter" :options="styleOptions" />
          </FormField>
        </div>

        <div class="grid min-w-0 gap-3 rounded-lg border border-subtle bg-surface-muted p-3 sm:grid-cols-2">
          <div class="flex min-w-0 items-center gap-3">
            <span v-if="draft" class="grid size-16 shrink-0 place-items-center rounded-lg border border-subtle bg-surface text-primary">
              <UiIcon :name="draft as IconName" :size="previewSize" :stroke="stroke" />
            </span>
            <div class="min-w-0">
              <p class="text-sm text-secondary">{{ t('icons.picker.preview') }}</p>
              <p class="wrap-anywhere font-semibold text-strong">{{ labelOf(draft) }}</p>
              <p v-if="selected" class="wrap-anywhere text-xs text-secondary">{{ describe(selected) }}</p>
            </div>
          </div>
          <div class="grid min-w-0 grid-cols-2 gap-3">
            <FormField icon="statistics" class="min-w-0" :label="t('icons.picker.size')" :disabled="!draft">
              <FormSelect v-model="previewSize" :options="sizeOptions" />
            </FormField>
            <FormField icon="palette" class="min-w-0" :label="t('icons.picker.stroke')" :disabled="!draft || selected?.variant === 'filled'">
              <FormSelect v-model="stroke" :options="strokeOptions" />
            </FormField>
          </div>
        </div>

        <StateBlock v-if="loading" state="loading" />
        <StateBlock v-else-if="failed" state="error" :message="t('icons.picker.load_error')" :action-label="t('common.retry')" @action="loadCatalog" />
        <template v-else>
          <div v-if="recents.length" class="space-y-2" data-test="recent-icons">
            <p class="text-sm font-semibold text-strong">{{ t('icons.picker.recent') }}</p>
            <ul class="flex flex-wrap gap-2" :aria-label="t('icons.picker.recent')">
              <li v-for="icon in recents" :key="icon.code" class="min-w-0 max-w-full">
                <UiButton variant="secondary" size="sm" :aria-pressed="draft === icon.code" @click="draft = icon.code">
                  <template #leading><UiIcon :name="icon.code" size="button" /></template>
                  <span class="wrap-anywhere">{{ labelOf(icon.code, icon) }}</span>
                </UiButton>
              </li>
            </ul>
          </div>
          <StateBlock v-if="!cells.length" :message="t('icons.picker.empty')" :action-label="t('icons.picker.clear_filters')" @action="resetFilters" />
          <template v-else>
            <p role="status" class="text-sm text-secondary">{{ t('icons.picker.count', undefined, { count: matches.length }) }}</p>
            <FormField class="max-h-80 overflow-y-auto overscroll-contain pe-1">
              <FormRadioGroup v-model="draft" :label="t('icons.picker.results')" :options="cells"
                class="grid min-w-0 grid-cols-2 gap-2 p-1 sm:grid-cols-4 lg:grid-cols-6 [&>legend]:sr-only
                  [&_.form-choice]:relative [&_.form-choice]:min-h-20 [&_.form-choice]:justify-center
                  [&_.form-choice]:rounded-lg [&_.form-choice]:border [&_.form-choice]:border-control [&_.form-choice]:bg-surface
                  [&_.form-choice]:p-2 [&_.form-choice]:text-center
                  [&_.form-choice-input]:absolute [&_.form-choice-input]:start-2 [&_.form-choice-input]:top-2
                  [&_.form-choice-input:not(:checked):not(:focus)]:opacity-0
                  [&_.form-choice:has(:checked)]:border-info-line [&_.form-choice:has(:checked)]:bg-info-surface
                  [&_.form-choice:focus-within]:outline-2 [&_.form-choice:focus-within]:outline-offset-2">
                <template #option="{ option }">
                  <span class="flex min-w-0 max-w-full flex-col items-center gap-1" :title="option.description">
                    <UiIcon :name="option.code" :size="24" />
                    <span class="max-w-full wrap-anywhere text-sm">{{ option.label }}</span>
                    <span v-if="variantFilter === 'all'" class="max-w-full wrap-anywhere text-xs text-secondary">
                      {{ option.variant === 'filled' ? t('icons.picker.filled') : t('icons.picker.outline') }}
                    </span>
                  </span>
                </template>
              </FormRadioGroup>
            </FormField>
            <UiPagination v-model:page="page" :last-page="pages" compact />
          </template>
        </template>
      </div>
      <template #footer>
        <UiButton icon="restore" variant="ghost" :disabled="!canReset" @click="restoreDefault">
          {{ resetCode ? t('icons.picker.reset') : t('icons.picker.clear') }}
        </UiButton>
        <UiButton icon="close" variant="secondary" @click="open = false">{{ t('editor.cancel') }}</UiButton>
        <UiButton icon="confirm" :disabled="!canApply" @click="choose">{{ t('icons.picker.use') }}</UiButton>
      </template>
    </UiModal>
  </div>
</template>
