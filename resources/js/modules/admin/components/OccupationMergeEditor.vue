<script setup lang="ts">
import { computed, nextTick, ref, shallowRef, toRef, watch } from 'vue';
import { FormCheckbox, FormField, FormSelect } from '@/components/forms';
import UiForm from '@/components/forms/UiForm.vue';
import { useFieldValidation, validationErrors } from '@/components/forms/validationErrors';
import UiButton from '@/components/ui/UiButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';
import { errorMessage } from '@/localization/apiErrors';
import type { AdminOccupationMergeInput, AdminOccupationMergeResponse } from '@/types/openapi.generated';
import { useOccupationMerge } from '../api/taxonomy';

const props = defineProps<{ entry: number; code: string; disabled?: boolean }>();
const emit = defineEmits<{ locked: [locked: boolean]; merged: [canonicalId: number] }>();
const language = useLanguageStore();
const { text: t } = language;
const { run, busy } = useOccupationMerge(toRef(props, 'entry'));
const preview = shallowRef<AdminOccupationMergeResponse['data']>();
const target = ref<number | ''>('');
const confirmed = ref(false);
const errors = ref<Record<string, string[]>>({});
const validation = useFieldValidation(errors);
const message = ref('');
const options = computed(() => preview.value?.targets.map(({ id, name, code }) => ({ value: id, label: name + ' · ' + code })) ?? []);
const selected = computed(() => options.value.find(({ value }) => value === target.value));
const values = computed(() => ({ target_id: target.value, revision: preview.value?.revision, confirmed: confirmed.value }));
const locked = computed(() => Boolean(props.disabled || busy.value));

watch(() => busy.value || Boolean(preview.value), (value) => emit('locked', value), { flush: 'sync' });
watch(target, () => { confirmed.value = false; });
watch(() => language.current, () => { if (preview.value && !locked.value) void check(); });

async function request(input?: AdminOccupationMergeInput) {
    if (locked.value) return;
    message.value = '';
    errors.value = {};
    confirmed.value = false;
    try {
        const result = await run(input);
        if (result.canonical_id) {
            emit('merged', result.canonical_id);
            return;
        }
        preview.value = result;
        if (!result.targets.some(({ id }) => id === target.value)) target.value = '';
        await nextTick();
        document.getElementById(options.value.length && !result.blocked ? 'merge-occupation-target' : 'merge-occupation-cancel')?.focus();
    } catch (reason) {
        errors.value = validationErrors(reason);
        message.value = errorMessage(reason);
    }
}

function check() {
    return request();
}

function save() {
    if (!target.value || !confirmed.value || !preview.value || preview.value.blocked) return;
    return request({ target_id: target.value, revision: preview.value.revision, confirmed: true });
}

async function close() {
    preview.value = undefined;
    target.value = '';
    message.value = '';
    errors.value = {};
    await nextTick();
    document.getElementById('merge-occupation-preview')?.focus();
}
</script>

<template>
    <div class="min-w-0 space-y-3">
        <UiButton v-if="!preview" id="merge-occupation-preview" type="button" icon="lucide:git-merge" variant="secondary"
            size="sm" :disabled="locked" :loading="busy" @click="check">{{ t('admin.taxonomy.merge.preview') }}</UiButton>
        <template v-else>
            <p v-if="preview.blocked" role="status">{{ t('admin.taxonomy.merge.blocked') }}</p>
            <p v-else-if="!options.length" role="status">{{ t('admin.taxonomy.merge.none') }}</p>
            <UiForm v-else validation-route="audience.admin.taxonomy.merge.apply" :validation-route-params="{ entry }"
                :validation-values="values" class="grid min-w-0 grid-cols-1 gap-3" @submit="save">
                <FormField id="merge-occupation-target" name="target_id" icon="jobs" :label="t('admin.taxonomy.merge.target')"
                    :disabled="locked" :error="validation.messages('target_id')" required>
                    <FormSelect v-model="target" :options="options" clear-required
                        :placeholder="t('admin.taxonomy.merge.target')" />
                </FormField>
                <dl v-if="selected" class="grid min-w-0 gap-2 text-sm" role="status">
                    <div class="grid min-w-0 gap-1">
                        <dt class="flex items-center gap-1 text-secondary"><UiIcon name="lucide:hash" size="inline" />{{ t('admin.ui.stable-code') }}</dt>
                        <dd class="wrap-anywhere"><bdi>{{ code }}</bdi></dd>
                    </div>
                    <div class="grid min-w-0 gap-1">
                        <dt class="flex items-center gap-1 text-secondary"><UiIcon name="lucide:git-merge" size="inline" />{{ t('admin.taxonomy.merge.target') }}</dt>
                        <dd class="wrap-anywhere font-semibold"><bdi>{{ selected.label }}</bdi></dd>
                    </div>
                </dl>
                <FormField name="confirmed" icon="verification" required
                    :disabled="locked || !target" :error="validation.messages('confirmed')">
                    <FormCheckbox v-model="confirmed" icon="verification" :label="t('admin.taxonomy.merge.confirm')" />
                </FormField>
                <div>
                    <UiButton icon="lucide:git-merge" type="submit" :disabled="locked || !target || !confirmed"
                        :loading="busy">{{ t('admin.taxonomy.merge.apply') }}</UiButton>
                </div>
            </UiForm>
            <UiButton id="merge-occupation-cancel" icon="close" type="button" variant="secondary"
                :disabled="busy" @click="close">{{ t('editor.cancel') }}</UiButton>
        </template>
        <p v-if="message" role="alert" class="text-danger">{{ message }}</p>
    </div>
</template>
