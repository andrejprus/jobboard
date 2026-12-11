<script setup lang="ts">
import { computed } from 'vue';
import { flagCodes, flagDirectory } from 'virtual:country-flags';

defineOptions({ inheritAttrs: false });
const props = defineProps<{ code?: string | null; locale?: string | null }>();

const defaultRegions = { en: 'gb', pt: 'pt' };

function localeRegion(tag: string): string | undefined {
    try {
        const locale = new Intl.Locale(tag.replaceAll('_', '-'));
        if (locale.region) return locale.region;
        if (['und', 'mul', 'zxx'].includes(locale.language)) return;
        return defaultRegions[locale.language as keyof typeof defaultRegions] ?? locale.maximize().region;
    } catch (error) {
        if (!(error instanceof RangeError)) throw error;
    }
}

const source = computed(() => {
    const code = (props.code ?? (props.locale?.trim() ? localeRegion(props.locale.trim()) : undefined))?.trim().toLowerCase() ?? '';
    return flagCodes.has(code) ? `${flagDirectory}${code}.svg` : undefined;
});
</script>

<template>
    <img v-if="source" v-bind="$attrs" :src="source" alt="" aria-hidden="true" width="20" height="15" class="ui-country-flag">
    <slot v-else />
</template>
