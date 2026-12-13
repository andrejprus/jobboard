<script setup lang="ts">
import NavigationLink from '@/components/navigation/NavigationLink.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { usePlatformUi } from '@/composables/usePlatformUi';
import { publicLinks } from '@/modules/public/nav';
import { useLanguageStore } from '@/stores/language';

defineProps<{ wrap?: boolean }>();
const platform = usePlatformUi();
const { text: t } = useLanguageStore();
</script>

<template>
    <NavigationLink :to="publicLinks.home.to" :title="t('common.brand.name')"
        class="inline-flex min-h-11 min-w-0 max-w-48 items-center gap-2 text-card-title font-bold text-strong lg:shrink-0">
        <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-primary text-on-primary">
            <UiIcon :name="platform.settings.ui_brand_icon" size="primary" />
        </span>
        <span :class="wrap ? 'min-w-0 whitespace-normal wrap-anywhere' : 'truncate'">{{ t('common.brand.name') }}</span>
    </NavigationLink>
</template>
