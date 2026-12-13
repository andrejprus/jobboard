<script setup lang="ts">
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';

defineProps<{ digest?: string }>();
const { text: t } = useLanguageStore();
</script>

<template>
    <section class="android-guide" aria-labelledby="android-install">
        <div class="ui-section-flow">
            <UiHeading as="h2" id="android-install">{{ t('public.app.installTitle') }}</UiHeading>
            <p>{{ t('public.app.installText') }}</p>
            <p class="text-secondary">{{ t('public.app.liveUpdates') }}</p>
        </div>
        <div class="android-details">
            <details>
                <summary><UiIcon name="languages" />{{ t('public.app.features.languageTitle') }}<UiIcon name="expand" /></summary>
                <p>{{ t('public.app.features.languageText') }}</p>
            </details>
            <details>
                <summary><UiIcon name="refresh" />{{ t('public.app.refreshTitle') }}<UiIcon name="expand" /></summary>
                <p>{{ t('public.app.refreshText') }}</p>
            </details>
            <details v-if="digest">
                <summary><UiIcon name="lucide:shield-check" />{{ t('public.app.digest') }}<UiIcon name="expand" /></summary>
                <code dir="ltr">{{ digest }}</code>
            </details>
        </div>
    </section>
</template>
