<script setup lang="ts">
import { computed, onMounted, onScopeDispose, provide, ref, shallowRef, watchPostEffect } from 'vue';
import { formatNumber } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import UiModal from '../overlays/UiModal.vue';
import UiButton from '../ui/UiButton.vue';
import FormError from './FormError.vue';
import FormCheckbox from './FormCheckbox.vue';
import InputActionButton from './InputActionButton.vue';
import { formFieldKey } from './formContext';

const props = defineProps<{ file: File; maxSize?: number }>();
const emit = defineEmits<{ close: []; apply: [file: File] }>();
provide(formFieldKey, null);
const { text: t } = useLanguageStore();
const bitmap = shallowRef<ImageBitmap>();
const preview = ref<HTMLCanvasElement>();
const turns = ref(0);
const square = ref(false);
const busy = ref(false);
const error = ref('');
const changed = computed(() => turns.value !== 0 || square.value);
let closed = false;

onMounted(async () => {
    try {
        const decoded = await createImageBitmap(props.file);
        if (closed) {
            decoded.close();
            return;
        }
        if (decoded.width * decoded.height > 24_000_000) {
            decoded.close();
            error.value = t('components.files.imageTooLargeToEdit');
            return;
        }
        bitmap.value = decoded;
    } catch {
        if (!closed) error.value = t('errors.actionFailed');
    }
});

onScopeDispose(() => {
    closed = true;
    bitmap.value?.close();
});

function render(canvas: HTMLCanvasElement, image: ImageBitmap, maximum?: number) {
    const side = Math.min(image.width, image.height);
    const width = square.value ? side : image.width;
    const height = square.value ? side : image.height;
    const sideways = turns.value % 2 !== 0;
    const scale = maximum ? Math.min(1, maximum / Math.max(width, height)) : 1;
    const paintedWidth = Math.max(1, Math.round(width * scale));
    const paintedHeight = Math.max(1, Math.round(height * scale));
    canvas.width = sideways ? paintedHeight : paintedWidth;
    canvas.height = sideways ? paintedWidth : paintedHeight;
    const context = canvas.getContext('2d');
    if (!context) return false;
    context.translate(canvas.width / 2, canvas.height / 2);
    context.rotate(turns.value * Math.PI / 2);
    context.drawImage(image, (image.width - width) / 2, (image.height - height) / 2, width, height,
        -paintedWidth / 2, -paintedHeight / 2, paintedWidth, paintedHeight);
    return true;
}

watchPostEffect(() => {
    if (!bitmap.value || !preview.value) return;
    try {
        if (!render(preview.value, bitmap.value, 960)) error.value = t('errors.actionFailed');
    } catch {
        error.value = t('errors.actionFailed');
    }
});

async function apply() {
    if (!bitmap.value || !changed.value || busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        const canvas = document.createElement('canvas');
        if (!render(canvas, bitmap.value)) {
            error.value = t('errors.actionFailed');
            return;
        }
        const encoded = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, props.file.type, 0.9));
        if (closed) return;
        if (!encoded || encoded.type !== props.file.type) {
            error.value = t('errors.actionFailed');
            return;
        }
        if (props.maxSize != null && encoded.size > props.maxSize) {
            error.value = t('components.files.tooLarge', undefined, { name: props.file.name, limit: formatNumber(props.maxSize) });
            return;
        }
        emit('apply', new File([encoded], props.file.name, { type: encoded.type }));
    } catch {
        if (!closed) error.value = t('errors.actionFailed');
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <UiModal open :title="t('components.inputActions.editImage')" :busy="busy" @close="emit('close')">
        <div class="form-stack">
            <canvas v-if="bitmap" ref="preview" class="mx-auto block max-h-80 max-w-full object-contain"
                role="img" :aria-label="t('components.files.selectedImage', undefined, { name: file.name })" />
            <p v-else-if="!error" role="status" class="form-description">{{ t('common.ui.loading') }}</p>
            <div v-if="bitmap" class="flex flex-wrap items-center gap-3">
                <InputActionButton action="rotate_image" :disabled="busy" @click="turns = (turns + 1) % 4" />
                <FormCheckbox v-model="square" :label="t('components.files.squareCrop')" :disabled="busy" />
            </div>
            <FormError v-if="error" :messages="error" />
        </div>
        <template #footer>
            <UiButton variant="secondary" :disabled="busy" @click="emit('close')">{{ t('editor.cancel') }}</UiButton>
            <UiButton :disabled="!changed" :loading="busy" @click="apply">{{ t('components.files.useEditedImage') }}</UiButton>
        </template>
    </UiModal>
</template>
