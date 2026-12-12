<script setup lang="ts">
import NavigationLink from '@/components/navigation/NavigationLink.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { usePlatformUi } from '@/composables/usePlatformUi';
import { publicLinks } from '@/modules/public/nav';
import { useLanguageStore } from '@/stores/language';

defineProps<{ footer?: boolean; wrap?: boolean }>();
const platform = usePlatformUi();
const { text: t } = useLanguageStore();
</script>

<template>
    <NavigationLink :to="publicLinks.home.to" :title="footer ? undefined : t('common.brand.name')"
        class="inline-flex items-center text-card-title font-bold"
        :class="footer ? 'max-w-full gap-3 rounded-md' : 'min-h-11 min-w-0 max-w-48 gap-2 text-strong lg:shrink-0'">
        <span v-if="footer" class="grid size-11 shrink-0 place-items-center rounded-lg border border-info-line bg-info-surface text-primary">
            <UiIcon :name="platform.settings.ui_brand_icon" size="navigation" />
        </span>
        <UiIcon v-else :name="platform.settings.ui_brand_icon" size="navigation" class="text-primary" />
        <span :class="footer || wrap ? 'min-w-0 whitespace-normal wrap-anywhere' : 'truncate'">{{ t('common.brand.name') }}</span>
    </NavigationLink>
</template>
