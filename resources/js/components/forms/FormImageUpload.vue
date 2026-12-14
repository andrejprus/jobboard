<script setup>
import { defineAsyncComponent, onBeforeUnmount, ref, watch } from 'vue';
import FormFileUpload from './FormFileUpload.vue';
import { useLanguageStore } from '@/stores/language';

defineOptions({ inheritAttrs: false });
const props = defineProps({
    accept: { type: String, default: 'image/*' },
    previewLabel: String,
    maxSize: Number,
    multiple: Boolean,
    picker: Boolean,
});
const { text: t } = useLanguageStore();
const emit = defineEmits(['ready']);
const model = defineModel({ type: [Object, Array], default: null });
const previews = ref([]);
const upload = ref(null);
const editing = ref(null);
const ImageEditor = defineAsyncComponent(() => import('./FormImageEditor.vue'));
function select(file) {
    if (file instanceof File && !props.multiple && !props.picker) {
        editing.value = file;
        return;
    }
    model.value = file;
}

function closeEditor() {
    editing.value = null;
    upload.value?.showSelection(model.value ? [model.value] : []);
}

function apply(file) {
    model.value = file;
    editing.value = null;
    upload.value?.showSelection([file]);
    emit('ready', file);
}

function release() {
    for (const preview of previews.value) URL.revokeObjectURL(preview.url);
    previews.value = [];
}

function rejectPreview(url) {
    URL.revokeObjectURL(url);
    previews.value = previews.value.filter((preview) => preview.url !== url);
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
        <FormFileUpload ref="upload" :model-value="model" @update:model-value="select" v-bind="$attrs" :accept="accept" :max-size="maxSize"
            :multiple="multiple" :picker="picker">
            <template v-if="$slots.trigger" #trigger="data"><slot name="trigger" v-bind="data" /></template>
            <template v-if="$slots.file" #file="data"><slot name="file" v-bind="data" /></template>
            <template v-if="$slots.actions" #actions="data"><slot name="actions" v-bind="data" /></template>
        </FormFileUpload>
        <ImageEditor v-if="editing" :file="editing" :max-size="maxSize" @close="closeEditor" @apply="apply" />
        <div v-if="previews.length" class="form-grid">
            <template v-for="preview in previews" :key="preview.url">
                <slot name="preview" v-bind="preview">
                    <img :src="preview.url" :alt="previewLabel ? `${previewLabel}: ${preview.name}` : t('components.files.selectedImage', undefined, { name: preview.name })" class="form-preview" @error="rejectPreview(preview.url)">
                </slot>
            </template>
        </div>
    </div>
</template>
