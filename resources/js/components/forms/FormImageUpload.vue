<script setup>
import { onBeforeUnmount, ref, watch } from 'vue';
import FormFileUpload from './FormFileUpload.vue';
import { useLanguageStore } from '@/stores/language';

defineOptions({ inheritAttrs: false });
defineProps({
    accept: { type: String, default: 'image/*' },
    previewLabel: String,
});
const { text: t } = useLanguageStore();
const model = defineModel({ default: null });
const previews = ref([]);

function release() {
    for (const preview of previews.value) URL.revokeObjectURL(preview.url);
    previews.value = [];
}

watch(model, (value) => {
    release();
    if (typeof URL.createObjectURL !== 'function') return;
    const files = Array.isArray(value) ? value : value ? [value] : [];
    previews.value = files.filter((file) => file instanceof Blob && file.type.startsWith('image/') && file.type !== 'image/svg+xml')
        .map((file) => ({ url: URL.createObjectURL(file), name: file.name }));
}, { immediate: true });
onBeforeUnmount(release);
</script>

<template>
    <div class="form-stack">
        <FormFileUpload v-model="model" v-bind="$attrs" :accept="accept">
            <template v-if="$slots.file" #file="data"><slot name="file" v-bind="data" /></template>
        </FormFileUpload>
        <div v-if="previews.length" class="form-grid">
            <template v-for="preview in previews" :key="preview.url">
                <slot name="preview" v-bind="preview">
                    <img :src="preview.url" :alt="previewLabel ? `${previewLabel}: ${preview.name}` : t('components.files.selectedImage', undefined, { name: preview.name })" class="form-preview">
                </slot>
            </template>
        </div>
    </div>
</template>
