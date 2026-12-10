<script setup lang="ts">
import { computed } from 'vue';
import type { PublicEnumGroup } from '@/generated/enums';
import { useLanguageStore } from '@/stores/language';
import FormSelect from './FormSelect.vue';
import { enumOptions } from './enumOptions';
import type { EnumOptionRestrictions } from './enumOptions';

defineOptions({ inheritAttrs: false });

const props = defineProps<{
    group: PublicEnumGroup;
    restrictions?: EnumOptionRestrictions;
    fallbackKeys?: Readonly<Record<string, string>>;
}>();
const model = defineModel<string | null>();
const language = useLanguageStore();
const options = computed(() => enumOptions(props.group, (key, value) => {
    const fallbackKey = props.fallbackKeys?.[value];
    return language.text(key, fallbackKey ? language.text(fallbackKey) : undefined);
}, props.restrictions));
</script>

<template>
    <FormSelect v-model="model" v-bind="$attrs" :options="options" />
</template>
