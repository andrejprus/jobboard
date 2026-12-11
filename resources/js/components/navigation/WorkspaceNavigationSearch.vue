<script setup>
import { computed, inject, onMounted, onUnmounted, ref, shallowRef, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import { useLanguageStore } from '@/stores/language';
import { usePlatformUi } from '@/composables/usePlatformUi';
import UiCommandPalette from '../overlays/UiCommandPalette.vue';
import UiButton from '../ui/UiButton.vue';
import UiIcon from '../icons/UiIcon.vue';
import UiIconButton from '../ui/UiIconButton.vue';

const props = defineProps({
    sections: { type: Array, required: true },
    destination: { type: Function, default: (to) => to },
    mobileTarget: /** @type {import('vue').PropType<HTMLElement>} */ (Object),
});
const language = useLanguageStore();
const { text: t } = language;
const auth = useAuthStore();
const company = inject('selectedEmployerCompany', null);
const platform = usePlatformUi();
const route = useRoute();
const router = useRouter();
const open = ref(false);
const shortcut = ref('Ctrl');
const items = computed(() => props.sections.flatMap((section) => section.items
    .filter((item) => item.to && !item.soon)
    .map((item) => ({
        id: item.id, label: t(item.labelKey), icon: item.icon, to: item.to,
        group: section.labelKey ? { id: section.id, label: t(section.labelKey) } : undefined,
    }))));
const available = computed(() => platform.settings.ui_navigation_search && items.value.length > 0);
const byId = computed(() => new Map(items.value.map((item) => [item.id, item])));
const query = ref('');
const entityQuery = computed(() => Array.from(query.value.trim().replace(/\s+/gu, ' ')).slice(0, 100).join(''));
const candidateCompanyId = computed(() => auth.isEmployer && byId.value.has('candidate-search')
    && company?.value?.abilities?.includes('candidates.search') ? company.value.id : null);
const includeCompanies = computed(() => platform.settings.ui_company_navigation);
const searchDescription = computed(() => includeCompanies.value ? (candidateCompanyId.value
    ? t('components.command.employerPlaceholder') : t('components.command.workspacePlaceholder')) : undefined);
const entityResults = shallowRef({});
const searching = ref(false);
const searchFailed = ref(false);
const retrySearch = ref(0);
const entities = computed(() => [
    ...(entityResults.value.vacancies ?? []).map((item) => ({ ...item, group: { id: 'entity-vacancies', label: t('jobs.search.results') } })),
    ...(entityResults.value.companies ?? []).map((item) => ({ ...item, group: { id: 'entity-companies', label: t('navigation.public.companies') } })),
    ...(entityResults.value.candidates ?? []).map((item) => ({ ...item, group: { id: 'entity-candidates', label: t('navigation.admin.candidates') } })),
]);
const recentLimit = 5;
const pinned = ref([]);
const recent = ref([]);
const preferenceKey = computed(() => {
    const accountId = auth.user?.id;
    const audience = auth.cabinet;
    const companyId = company?.value?.id;
    if (!accountId || !audience || (audience === 'employer' && !companyId)) return '';
    return `jobboard:workspace-menu:v1:${accountId}:${audience}${audience === 'employer' ? `:${companyId}` : ''}`;
});

const idleItems = computed(() => {
    const used = new Set();
    function group(ids, id, label) {
        return ids.flatMap((itemId) => {
            const item = byId.value.get(itemId);
            if (!item || used.has(itemId)) return [];
            used.add(itemId);
            return [{ ...item, group: { id, label } }];
        });
    }
    return [
        ...group(pinned.value, 'command-pinned', t('components.command.pinned')),
        ...group(recent.value, 'command-recent', t('components.command.recent')),
        ...items.value.filter((item) => !used.has(item.id)),
    ];
});

function readPreferences() {
    let data;
    try { data = preferenceKey.value && JSON.parse(localStorage.getItem(preferenceKey.value)); }
    catch { /* The menu also works with unavailable or invalid browser storage. */ }
    const ids = (values) => Array.isArray(values)
        ? [...new Set(values.filter((value) => typeof value === 'string' && /^[a-z0-9][a-z0-9_-]{0,63}$/u.test(value)))] : [];
    pinned.value = ids(data?.pinned);
    recent.value = ids(data?.recent).slice(0, recentLimit);
}

function savePreferences() {
    try {
        localStorage.setItem(preferenceKey.value, JSON.stringify({
            pinned: pinned.value.filter((id) => byId.value.has(id)),
            recent: recent.value.filter((id) => byId.value.has(id)),
        }));
    } catch { /* Keep the active workspace usable for this visit. */ }
}

function updateFromStorage(event) {
    if (preferenceKey.value && (event.key === preferenceKey.value || event.key === null)) readPreferences();
}

watch(preferenceKey, (key, previous) => {
    if (previous && key !== previous) open.value = false;
    readPreferences();
}, { immediate: true, flush: 'sync' });

watch([preferenceKey, available, () => route.path, items], ([key, enabled, path, routes]) => {
    if (!key || !enabled) return;
    const active = routes.find(({ to }) => to === path);
    if (!active || recent.value[0] === active.id) return;
    recent.value = [active.id, ...recent.value.filter((id) => id !== active.id)].slice(0, recentLimit);
    savePreferences();
}, { immediate: true });

function togglePinned(item) {
    if (!preferenceKey.value || !available.value || !byId.value.has(item.id)) return;
    pinned.value = pinned.value.includes(item.id)
        ? pinned.value.filter((id) => id !== item.id)
        : [item.id, ...pinned.value];
    savePreferences();
}

watch(available, (enabled) => {
    if (!enabled) open.value = false;
});

watch([entityQuery, open, available, () => auth.user?.id, () => auth.cabinet, preferenceKey,
    candidateCompanyId, includeCompanies, () => language.current, retrySearch], ([text, isOpen, enabled, account, audience, , companyId, companies], _, onCleanup) => {
    entityResults.value = {};
    searchFailed.value = false;
    searching.value = Boolean(isOpen && enabled && account && audience && Array.from(text).length >= 2);
    if (!searching.value) return;

    const controller = new AbortController();
    const { signal } = controller;
    const kinds = ['vacancies', ...(companies ? ['companies'] : []), ...(companyId ? ['candidates'] : [])];
    const request = setTimeout(async () => {
        try {
            const { searchWorkspaceEntities } = await import('./workspaceEntitySearch');
            if (signal.aborted) return;
            await Promise.all(kinds.map(async (kind) => {
                try {
                    const results = await searchWorkspaceEntities[kind]({ query: text, companyId, signal });
                    if (!signal.aborted) entityResults.value = { ...entityResults.value, [kind]: results };
                } catch {
                    if (!signal.aborted) searchFailed.value = true;
                }
            }));
        } catch {
            if (!signal.aborted) searchFailed.value = true;
        } finally {
            if (!signal.aborted) searching.value = false;
        }
    }, 250);

    onCleanup(() => {
        clearTimeout(request);
        controller.abort();
    });
}, { flush: 'sync' });

function navigate(item) {
    if (!available.value) return;
    const entity = entities.value.find(({ id, to }) => id === item.id && to === item.to);
    if (entity) return router.push(entity.to);
    const current = items.value.find(({ id, to }) => id === item.id && to === item.to);
    if (current) return router.push(props.destination(current.to));
}

function retryEntitySearch(event) {
    event.currentTarget.closest('dialog')?.querySelector('[role="combobox"]')?.focus();
    retrySearch.value++;
}

function handleShortcut(event) {
    if (!available.value || event.defaultPrevented || event.isComposing || event.repeat || event.altKey || event.shiftKey
        || event.metaKey === event.ctrlKey || event.key.toLowerCase() !== 'k') return;
    if (!open.value && (document.querySelector('dialog[open], [role="alertdialog"][aria-modal="true"], [role="dialog"][aria-modal="true"]')
        || (event.target instanceof HTMLElement && (event.target.isContentEditable || event.target.matches('input, textarea, select'))))) return;

    event.preventDefault();
    open.value = !open.value;
}

onMounted(() => {
    if (/Mac|iPhone|iPad|iPod/u.test(navigator.platform)) shortcut.value = '⌘';
    window.addEventListener('keydown', handleShortcut);
    window.addEventListener('storage', updateFromStorage);
});
onUnmounted(() => {
    window.removeEventListener('keydown', handleShortcut);
    window.removeEventListener('storage', updateFromStorage);
});
</script>

<template>
  <div v-if="available" class="workspace-search">
    <div class="flex items-center gap-1">
      <UiButton variant="ghost" size="sm" class="workspace-search-trigger" :aria-label="t('navigation.workspaceSearch')"
        :title="t('navigation.workspaceSearch')" aria-haspopup="dialog" :aria-expanded="open"
        aria-keyshortcuts="Control+K Meta+K" @click="open = true">
        <UiIcon name="search" size="button" />
        <span class="workspace-nav-label min-w-0 flex-1 text-start wrap-anywhere">{{ t('navigation.workspaceSearch') }}</span>
      </UiButton>
      <kbd dir="ltr" aria-hidden="true" class="workspace-nav-label me-2 rounded-sm border border-subtle bg-surface-muted px-1 text-meta text-secondary whitespace-nowrap">{{ shortcut }}+K</kbd>
    </div>
    <Teleport v-if="mobileTarget" :to="mobileTarget">
      <UiIconButton variant="ghost" class="min-h-11 min-w-11" :label="t('navigation.workspaceSearch')"
        :title="t('navigation.workspaceSearch')" aria-haspopup="dialog" :aria-expanded="open"
        aria-keyshortcuts="Control+K Meta+K" @click="open = true">
        <UiIcon name="search" size="navigation" />
      </UiIconButton>
    </Teleport>
    <UiCommandPalette v-model:open="open" :title="t('navigation.workspaceSearch')" :description="searchDescription" :items="items" :idle-items="idleItems"
      :remote-items="entities" :searching="searching" :secondary-action="Boolean(preferenceKey)"
      @query="query = $event" @select="navigate" @secondary="togglePinned">
      <template v-if="searchFailed" #feedback>
        <div class="mt-2 flex flex-wrap items-center gap-2 text-sm text-secondary">
          <span role="status">{{ t('components.command.entitySearchError') }}</span>
          <UiButton icon="refresh" variant="ghost" size="sm" @click="retryEntitySearch">{{ t('jobs.search.retry') }}</UiButton>
        </div>
      </template>
      <template v-if="preferenceKey" #footer="{ current }">
        <UiButton variant="ghost" tabindex="0" aria-keyshortcuts="Shift+Enter" class="min-h-11 max-w-full whitespace-normal text-start wrap-anywhere" @click="togglePinned(current)">
          <template #leading>
            <UiIcon :name="pinned.includes(current.id) ? 'tabler:pinned-off' : 'tabler:pinned'" size="button" class="shrink-0" />
          </template>
          {{ pinned.includes(current.id) ? t('components.command.unpin', undefined, { destination: current.label })
            : t('components.command.pin', undefined, { destination: current.label }) }}
          <template #trailing>
            <kbd dir="ltr" aria-hidden="true" class="hidden shrink-0 rounded-sm border border-subtle bg-surface-muted px-1 text-meta text-secondary sm:inline">⇧↵</kbd>
          </template>
        </UiButton>
      </template>
    </UiCommandPalette>
  </div>
</template>
