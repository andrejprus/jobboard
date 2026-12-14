import { computed, onMounted, onUnmounted, ref, shallowRef, useId, watch, watchEffect } from 'vue';
import { ApiError, apiValidationErrors } from '@/api/errors';
import { errorMessage } from '@/localization/apiErrors';
import { useLanguageStore } from '@/stores/language';
import type { PlatformThemePublication, PlatformThemeResponse, PlatformThemeTokens, PlatformThemeTypography } from '@/types/openapi.generated';
import { loadPlatformTheme, publishPlatformTheme, restorePlatformTheme, savePlatformTheme } from '@/modules/settings/theme/api';
import { defaultTypography, maximumTypeSize, minimumTypeSize, roles, typographyFields, typographyRoles, validColor, validTypeSize } from '@/modules/settings/components/themeFields';


export function useThemeStudio() {
    const { text: t } = useLanguageStore();

    const workspace = ref<PlatformThemeResponse['data']>();
    const draft = ref<PlatformThemeTokens>();
    const typographyDraft = ref<Record<keyof PlatformThemeTypography, number | null>>({ ...defaultTypography });
    const loading = ref(true);
    const error = ref('');
    const errors = ref<Record<string, string[]>>({});
    const conflict = ref(false);
    const notice = ref('');
    const clipboardStatus = ref<{ variant: 'success' | 'warning'; key: string }>();
    const busy = ref<'save' | 'publish' | 'restore' | 'history'>();
    const selected = ref<PlatformThemePublication>();
    const previewId = useId();
    const previewSample = ref('search');
    const previewSheet = shallowRef<CSSStyleSheet>();
    const changed = computed(() => Boolean(workspace.value) && (roles.some((role) => draft.value?.[role] !== workspace.value?.tokens[role])
        || typographyRoles.some((role) => typographyDraft.value[role] !== (workspace.value?.typography?.[role] ?? defaultTypography[role]))));

    watchEffect(() => {
        if (!previewSheet.value) return;
        const declarations = roles.flatMap((role) => {
            const value = draft.value?.[role];
            return validColor(value) ? [`--ui-color-${role}: ${value};`] : [];
        });
        for (const role of typographyRoles) {
            const { property } = typographyFields[role];
            const value = typographyDraft.value[role];
            if (validTypeSize(value)) declarations.push(`${property}: calc(var(${property}-default) * ${value / 100});`);
        }
        previewSheet.value.replaceSync(`#${CSS.escape(previewId)} { ${declarations.join(' ')} }`);
    });

    function apply(data: PlatformThemeResponse['data']) {
        workspace.value = data;
        draft.value = { ...data.tokens };
        typographyDraft.value = { ...defaultTypography, ...data.typography };
    }

    function clearFeedback() {
        error.value = '';
        errors.value = {};
        notice.value = '';
        clipboardStatus.value = undefined;
    }

    async function load() {
        loading.value = true;
        clearFeedback();
        try {
            apply((await loadPlatformTheme()).data);
            conflict.value = false;
        } catch (failure) {
            error.value = errorMessage(failure);
        } finally {
            loading.value = false;
        }
    }

    async function navigateHistory(page: number) {
        if (!workspace.value || busy.value || conflict.value) return;
        busy.value = 'history';
        clearFeedback();
        try {
            const { data } = await loadPlatformTheme(page);
            if (data.revision !== workspace.value.revision) {
                conflict.value = true;
            } else {
                workspace.value = data;
            }
        } catch (failure) {
            error.value = errorMessage(failure);
        } finally {
            busy.value = undefined;
        }
    }

    function refreshStylesheet(publicationId: number) {
        const stylesheet = document.querySelector<HTMLLinkElement>('#platform-theme-stylesheet');
        if (!stylesheet) return;
        const url = new URL(stylesheet.href);
        url.searchParams.set('v', String(publicationId));
        stylesheet.href = url.href;
    }

    async function write(command: { operation: 'save' | 'publish' } | { operation: 'restore'; publicationId: number }) {
        if (!workspace.value || !draft.value || busy.value || conflict.value) return;
        const { operation } = command;
        if (operation === 'save' ? !changed.value || Object.keys(issues.value).length : changed.value) return;
        busy.value = operation;
        clearFeedback();
        const revision = workspace.value.revision;
        try {
            let response;
            if (operation === 'save') {
                const { page_heading, section_heading, card_heading, body_text } = typographyDraft.value;
                if (!validTypeSize(page_heading) || !validTypeSize(section_heading) || !validTypeSize(card_heading) || !validTypeSize(body_text)) return;
                response = await savePlatformTheme({
                    revision,
                    tokens: draft.value,
                    typography: { page_heading, section_heading, card_heading, body_text },
                });
                notice.value = t('platform_theme.saved');
            } else if (operation === 'restore') {
                response = await restorePlatformTheme({ revision, publication_id: command.publicationId });
                notice.value = t('platform_theme.restored');
            } else {
                response = await publishPlatformTheme({ revision });
                notice.value = t('platform_theme.published');
            }
            apply(response.data);
            if (response.data.publication && operation !== 'save') refreshStylesheet(response.data.publication.id);
        } catch (failure) {
            errors.value = apiValidationErrors(failure);
            conflict.value = failure instanceof ApiError && failure.status === 409;
            if (!conflict.value && Object.keys(errors.value).length === 0) error.value = errorMessage(failure);
        } finally {
            busy.value = undefined;
        }
    }

    const issues = computed(() => {
        const problems: Record<string, string> = {};
        if (draft.value) {
            for (const role of roles) {
                if (!validColor(draft.value[role])) problems['tokens.' + role] = t('platform_theme.draft_help');
            }
            for (const role of typographyRoles) {
                if (!validTypeSize(typographyDraft.value[role])) {
                    problems['typography.' + role] = t('platform_theme.typography.help', undefined,
                        { minimum: minimumTypeSize, maximum: maximumTypeSize });
                }
            }
        }
        return problems;
    });

    watch([draft, typographyDraft], () => {
        if (!busy.value && !loading.value) clearFeedback();
    }, { deep: true, flush: 'sync' });

    function undo() {
        if (!busy.value && workspace.value) apply(workspace.value);
    }

    function restoreSelected() {
        if (selected.value) void write({ operation: 'restore', publicationId: selected.value.id });
    }

    onMounted(() => {
        previewSheet.value = new CSSStyleSheet();
        document.adoptedStyleSheets = [...document.adoptedStyleSheets, previewSheet.value];
        void load();
    });
    onUnmounted(() => {
        document.adoptedStyleSheets = document.adoptedStyleSheets.filter((sheet) => sheet !== previewSheet.value);
    });

    return {
        workspace, draft, typographyDraft, previewSample, previewId, selected, clipboardStatus,
        changed, loading, busy, error, errors, issues, notice, conflict,
        load, undo, write, restoreSelected, navigateHistory,
    };
}
