<script setup>
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';

defineProps({ node: { type: Object, required: true }, icon: { type: String, required: true } });
const { text: t } = useLanguageStore();
</script>

<template>
    <li class="space-y-2">
        <UiHeading as="h3" size="sm" class="flex items-start gap-2 wrap-anywhere">
            <UiIcon :name="node.icon || icon" class="text-primary" /> {{ node.name }}
        </UiHeading>
        <p v-if="node.description" class="max-w-prose whitespace-pre-line text-secondary wrap-anywhere">{{ node.description }}</p>
        <p v-if="node.is_optional" class="text-sm text-muted">{{ t('company.public.optionalStage') }}</p>
        <ol v-if="node.children.length" class="ms-4 space-y-3 border-s border-subtle ps-3">
            <CompanyPublicBranch v-for="child in node.children" :key="child.id" :node="child" :icon="icon" />
        </ol>
    </li>
</template>
