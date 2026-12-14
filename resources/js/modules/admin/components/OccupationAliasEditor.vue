<script setup lang="ts">
import UiLoadingState from '@/components/feedback/UiLoadingState.vue';
import { computed, nextTick, ref, shallowRef, watch } from 'vue';
import { FormCheckbox, FormField, FormInput, FormSelect } from '@/components/forms';
import UiRegion from '@/components/layouts/UiRegion.vue';
import FormEditable from '@/components/forms/FormEditable.vue';
import UiForm from '@/components/forms/UiForm.vue';
import { useFieldValidation, validationErrors } from '@/components/forms/validationErrors';
import UiButton from '@/components/ui/UiButton.vue';
import UiPagination from '@/components/navigation/UiPagination.vue';
import { OccupationAliasKind } from '@/generated/enums';
import { useLanguageStore } from '@/stores/language';
import { displayName } from '@/modules/jobs/utils/jobPresentation';
import { errorMessage } from '@/localization/apiErrors';
import type { AdminOccupationAlias, AdminOccupationAliasInput } from '@/types/openapi.generated';
import { useOccupationAliases } from '../api/occupationAliases';

const props = defineProps<{ entry: number; disabled: boolean }>();
const emit = defineEmits<{ locked: [locked: boolean] }>();
const language = useLanguageStore();
const { text: t } = language;
const page = ref(1);
const enabled = ref(false);
const locale = ref(language.current);
const locales = computed(() => language.languages.map(({ code }) => ({ value: code, label: displayName(language.current, 'language', code) })));
const typeName = (kind: string) => t('enums.occupation_alias_kind.' + kind + '.label');
const kinds = computed(() => Object.values(OccupationAliasKind).map((value) => ({ value, label: typeName(value) })));
const { result, loading, readError, refresh, saveAlias, renameAlias, saving } = useOccupationAliases(props.entry, enabled, locale, page);
const original = shallowRef<AdminOccupationAlias>();
const name = ref('');
const kind = ref<OccupationAliasKind>(OccupationAliasKind.Alternative);
const active = ref(true);
const imported = computed(() => original.value && original.value.source !== 'editor');
const input = computed<AdminOccupationAliasInput>(() => ({ locale: locale.value, name: name.value, kind: kind.value, active: active.value }));
const values = computed(() => ({ ...input.value, revision: original.value?.revision }));
const errors = ref<Record<string, string[]>>({});
const validation = useFieldValidation(errors);
const saved = ref(false);
const message = ref('');
const editing = computed(() => Boolean(original.value || name.value || !active.value || kind.value !== OccupationAliasKind.Alternative));
const inline = ref<number>();
const locked = computed(() => props.disabled || saving.value || inline.value != null);
watch(() => saving.value || editing.value || inline.value != null, (value) => emit('locked', value));
watch(locale, () => { page.value = 1; reset(); });

function reset(item?: AdminOccupationAlias) {
    original.value = item;
    name.value = item?.name ?? '';
    kind.value = item?.kind ?? OccupationAliasKind.Alternative;
    active.value = item?.active ?? true;
    saved.value = false;
    message.value = '';
    errors.value = {};
}

async function edit(item: AdminOccupationAlias) {
    reset(item);
    await nextTick();
    document.getElementById(imported.value ? 'occupation-alias-kind' : 'occupation-alias-name')?.focus();
}

async function save() {
    if (locked.value) return;
    message.value = '';
    saved.value = false;
    errors.value = {};
    try {
        const creating = !original.value;
        await saveAlias({ original: original.value, values: input.value });
        reset();
        saved.value = true;
        if (creating && page.value !== 1) page.value = 1;
        else await refresh();
    } catch (reason) {
        errors.value = validationErrors(reason);
        message.value = errorMessage(reason);
    }
}
</script>

<template>
    <section class="ui-surface space-y-4 rounded-lg p-4" :aria-label="t('jobs.discovery.aliases')">
        <UiButton icon="languages" variant="secondary" :aria-expanded="enabled" :disabled="locked || editing"
            type="button" @click="enabled = !enabled">{{ t('jobs.discovery.aliases') }}</UiButton>
        <template v-if="enabled">
            <UiForm :validation-route="original ? 'audience.admin.taxonomy.aliases.update' : 'audience.admin.taxonomy.aliases.store'"
                :validation-route-params="{ entry, synonym: original?.id }" :validation-values="values"
                class="ui-editor-grid" @submit="save">
                <FormField id="occupation-alias-locale" name="locale" icon="languages" :label="t('candidate.profile.occupationLanguage')"
                    :error="validation.messages('locale')" :disabled="editing || locked">
                    <FormSelect v-model="locale" :options="locales" :clearable="false" />
                </FormField>
                <FormField id="occupation-alias-kind" name="kind" icon="category" :label="t('admin.taxonomy.aliasKind')"
                    :error="validation.messages('kind')" :disabled="locked">
                    <FormSelect v-model="kind" :options="kinds" :clearable="false" />
                </FormField>
                <FormField id="occupation-alias-name" name="name" icon="jobs" :label="t('common.ui.name')"
                    :description="imported ? t('admin.taxonomy.aliasOfficial') : undefined"
                    :error="validation.messages('name')" :disabled="locked" required>
                    <FormInput v-model="name" maxlength="500" dir="auto" :lang="locale" :readonly="imported" />
                </FormField>
                <FormField id="occupation-alias-active" name="active" icon="verification" :label="t('common.ui.status')"
                    :error="validation.messages('active')" :disabled="locked">
                    <FormCheckbox v-model="active" icon="verification" :label="t('common.ui.active')" />
                </FormField>
                <UiRegion class="ui-editor-actions ui-editor-wide">
                    <UiButton type="submit" :icon="original ? 'save' : 'add'" :disabled="locked || !name.trim()" :loading="saving">
                        {{ t(original ? 'admin.ui.save-entry' : 'admin.ui.add-entry') }}
                    </UiButton>
                    <UiButton v-if="editing" type="button" variant="secondary" icon="close" :disabled="locked"
                        @click="reset()">{{ t('editor.cancel') }}</UiButton>
                </UiRegion>
            </UiForm>
            <p v-if="message" role="alert" class="text-danger">{{ message }}</p>
            <p v-if="saved && !loading && !readError" role="status">{{ t('admin.taxonomy.aliasSaved') }}</p>
            <UiLoadingState v-if="loading" layout="list" :count="2" />
            <div v-else-if="readError" role="alert">
                {{ errorMessage(readError) }}
                <UiButton icon="refresh" variant="secondary" @click="refresh()">{{ t('common.retry') }}</UiButton>
            </div>
            <template v-else-if="result?.data.length">
                <ul role="list" class="divide-y divide-subtle">
                    <li v-for="alias in result.data" :key="alias.id" class="ui-split py-2">
                        <div class="min-w-0 flex-1 wrap-anywhere">
                            <FormEditable name="name" icon="jobs" :model-value="alias.name" :maxlength="500" required
                                :label="t('common.ui.name')" :edit-label="t('components.editable.rename')" :readonly="alias.source !== 'editor'"
                                :disabled="editing || (locked && inline !== alias.id)" validation-route="audience.admin.taxonomy.aliases.update"
                                :validation-route-params="{ entry, synonym: alias.id }" :save="(value: string) => renameAlias(alias, value)"
                                @editing="inline = $event ? alias.id : undefined; if ($event) reset()" @saved="saved = true">
                                <template #preview="{ value }">
                                    <p :lang="alias.locale" dir="auto" class="font-medium text-strong">{{ value }}</p>
                                </template>
                            </FormEditable>
                            <p class="text-sm text-secondary">{{ typeName(alias.kind) }} · {{ t(alias.active ? 'admin.references.active' : 'admin.references.inactive') }}</p>
                        </div>
                        <UiButton icon="edit" variant="secondary" type="button" size="sm" :disabled="locked || editing"
                            :aria-label="t('common.ui.edit') + ' · ' + alias.name" @click="edit(alias)">{{ t('common.ui.edit') }}</UiButton>
                    </li>
                </ul>
                <UiPagination v-if="result.meta.last_page > 1" v-model:page="page" :last-page="result.meta.last_page"
                    :disabled="editing || locked" :label="t('jobs.discovery.aliases')" compact />
            </template>
            <p v-else class="text-sm text-secondary">{{ t('admin.taxonomy.aliasEmpty') }}</p>
        </template>
    </section>
</template>
