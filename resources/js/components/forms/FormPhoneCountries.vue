<script setup>
import * as apiRoutes from '@/generated/apiRoutes';

import UiFlagLabel from '@/components/data-display/UiFlagLabel.vue';
import { computed, provide, ref, watch } from 'vue';
import { fetchGeography } from '@/modules/geography/api';
import { geographicName, useGeographyLabels } from '@/modules/geography/labels';
import FormSearchInput from './FormSearchInput.vue';
import { isCallingCode } from './phoneValue';
import UiModal from '../overlays/UiModal.vue';
import UiButton from '../ui/UiButton.vue';
import StateBlock from '../feedback/StateBlock.vue';
import { formFieldKey } from './formContext';

const emit = defineEmits(['close', 'select']);
provide(formFieldKey, null);
const { locale, text: t } = useGeographyLabels();
const query = ref('');
const countries = ref([]);
const failed = ref(false);
const loading = ref(false);
const revision = ref(0);

const options = computed(() => {
    const language = locale.value;
    const term = query.value.trim().toLocaleLowerCase(language);
    return countries.value.filter(({ label, code, phone_code }) => !term || label.toLocaleLowerCase(language).includes(term)
        || code.toLowerCase().includes(term) || phone_code.includes(term));
});

watch([locale, revision], async ([language], _, onCleanup) => {
    const controller = new AbortController();
    const { signal } = controller;
    onCleanup(() => controller.abort());
    loading.value = true;
    failed.value = false;
    try {
        const loaded = [];
        let last = 1;
        for (let page = 1; page <= last; page += 1) {
            const result = await fetchGeography(apiRoutes.geographyCountries(), { signal, params: { locale: language, page, per_page: 50 } });
            if (signal.aborted) return;
            loaded.push(...result.data);
            last = result.meta?.last_page ?? 1;
        }
        countries.value = loaded.filter(({ phone_code }) => isCallingCode(phone_code))
            .map((country) => ({ code: country.code, phone_code: country.phone_code, label: geographicName(country) }));
    } catch {
        if (!signal.aborted) failed.value = true;
    } finally {
        if (!signal.aborted) loading.value = false;
    }
}, { immediate: true });
</script>

<template>
    <UiModal open :title="t('phone')" size="sm" @update:open="!$event && emit('close')">
        <div class="form-stack">
            <FormSearchInput v-model="query" :aria-label="t('search')" :placeholder="t('searchPlaceholder')" data-autofocus />
            <StateBlock v-if="loading" state="loading" :title="t('loading')" />
            <StateBlock v-else-if="failed" state="error" :action-label="t('retry')" @action="revision++" />
            <p v-else-if="!options.length" role="status" class="form-description">{{ t('empty') }}</p>
            <ul v-else class="max-h-64 overflow-auto">
                <li v-for="country in options" :key="country.code">
                    <UiButton variant="ghost" class="w-full justify-between text-start" @click="emit('select', country.phone_code, countries.map(({ phone_code }) => phone_code))">
                        <UiFlagLabel :code="country.code" :label="country.label" /><bdi>{{ country.phone_code }}</bdi>
                    </UiButton>
                </li>
            </ul>
        </div>
    </UiModal>
</template>
