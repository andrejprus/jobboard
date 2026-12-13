<script setup lang="ts">
import UiSkeleton from '@/components/feedback/UiSkeleton.vue';
import { onScopeDispose, provide, ref, useId } from 'vue';
import Cropper from 'cropperjs';
import 'cropperjs/dist/cropper.css';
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
const hintId = useId();
const source = URL.createObjectURL(props.file);
const ready = ref(false);
const square = ref(false);
const busy = ref(false);
const error = ref('');
let cropper: Cropper | undefined;
let closed = false;

function initialize(event: Event) {
    const image = event.target as HTMLImageElement;
    if (image.naturalWidth * image.naturalHeight > 24_000_000) {
        error.value = t('components.files.imageTooLargeToEdit');
        return;
    }
    cropper = new Cropper(image, {
        viewMode: 1, autoCropArea: 1, zoomable: false, toggleDragModeOnDblclick: false,
        ready() { ready.value = true; },
    });
}

onScopeDispose(() => {
    closed = true;
    cropper?.destroy();
    URL.revokeObjectURL(source);
});

function useSquare(value: boolean) {
    square.value = value;
    cropper?.setAspectRatio(value ? 1 : NaN);
}

function rotate() {
    if (!cropper) return;
    const frame = cropper.getData();
    const previousHeight = cropper.getCanvasData().naturalHeight;
    cropper.clear().rotate(90);
    const image = cropper.getCanvasData();
    const viewport = cropper.getContainerData();
    const scale = Math.min(viewport.width / image.naturalWidth, viewport.height / image.naturalHeight);
    const width = image.naturalWidth * scale;
    const height = image.naturalHeight * scale;
    cropper.setCanvasData({ width, left: (viewport.width - width) / 2, top: (viewport.height - height) / 2 });
    cropper.crop().setData({
        x: previousHeight - frame.y - frame.height,
        y: frame.x,
        width: frame.height,
        height: frame.width,
    });
}

function adjust(event: KeyboardEvent) {
    if (!cropper || !ready.value || busy.value) return;
    const offsets: Record<string, [number, number]> = {
        ArrowLeft: [-4, 0], ArrowRight: [4, 0], ArrowUp: [0, -4], ArrowDown: [0, 4],
    };
    const delta = offsets[event.key];
    if (!delta) return;
    event.preventDefault();
    const [dx, dy] = delta;
    const box = cropper.getCropBoxData();
    cropper.setCropBoxData(event.shiftKey
        ? { width: Math.max(1, box.width + dx), height: Math.max(1, box.height + dy) }
        : { left: box.left + dx, top: box.top + dy });
}

async function apply() {
    if (!cropper || !ready.value || busy.value) return;
    busy.value = true;
    error.value = '';
    try {
        const area = cropper.getData(true);
        const image = cropper.getImageData();
        if (area.x === 0 && area.y === 0 && area.width === image.naturalWidth
            && area.height === image.naturalHeight && !(area.rotate % 360)) {
            emit('apply', props.file);
            return;
        }
        const canvas = cropper.getCroppedCanvas({ imageSmoothingEnabled: true, imageSmoothingQuality: 'high' });
        const encoded = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/webp', 0.8));
        if (closed) return;
        if (!encoded || encoded.type !== 'image/webp') {
            error.value = t('errors.actionFailed');
            return;
        }
        if (props.maxSize != null && encoded.size > props.maxSize) {
            error.value = t('components.files.tooLarge', undefined, { name: props.file.name, limit: formatNumber(props.maxSize) });
            return;
        }
        const name = props.file.name.replace(/\.[^.]*$/, '') + '.webp';
        emit('apply', new File([encoded], name, { type: encoded.type }));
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
            <div class="relative h-64 min-w-0 overflow-hidden rounded-lg bg-canvas sm:h-80"
                role="group" tabindex="0" :aria-describedby="hintId" :aria-label="t('components.inputActions.editImage')" @keydown="adjust">
                <div v-if="!ready && !error" class="absolute inset-0 pointer-events-none"><UiSkeleton shape="card" height="100%" /></div>
                <img :src="source" :alt="t('components.files.selectedImage', undefined, { name: file.name })"
                    class="block max-h-full max-w-full" @load="initialize" @error="error = t('errors.actionFailed')">
            </div>
            <p :id="hintId" class="form-description">{{ t('components.files.cropKeyboardHelp') }}</p>
            <p v-if="!ready && !error" role="status" class="form-description">{{ t('common.ui.loading') }}</p>
            <div v-if="ready" class="flex flex-wrap items-center gap-3">
                <InputActionButton action="rotate_image" :disabled="busy" @click="rotate" />
                <FormCheckbox icon="photo" :model-value="square" :label="t('components.files.squareCrop')" :disabled="busy" @update:model-value="useSquare" />
            </div>
            <FormError v-if="error" :messages="error" />
        </div>
        <template #footer>
            <UiButton icon="close" variant="secondary" :disabled="busy" @click="emit('close')">{{ t('editor.cancel') }}</UiButton>
            <UiButton icon="confirm" :disabled="!ready" :loading="busy" @click="apply">{{ t('components.files.useEditedImage') }}</UiButton>
        </template>
    </UiModal>
</template>
