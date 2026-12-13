<script setup lang="ts">
import { computed } from 'vue';
import type { RouteLocationRaw } from 'vue-router';
import { useLanguageStore } from '@/stores/language';
import UiCountryFlag from '../data-display/UiCountryFlag.vue';
import UiIcon from '../icons/UiIcon.vue';
import type { IconName } from '../icons/registry';
import UiLink from '../ui/UiLink.vue';

type Breadcrumb = {
    id?: string | number;
    label: string;
    href?: string;
    to?: RouteLocationRaw;
    country?: string | null;
    icon?: IconName;
};

const { text: t } = useLanguageStore();
const props = defineProps<{ items: Breadcrumb[]; label?: string }>();
const trail = computed(() => props.items.map((item, index) => {
    const current = index === props.items.length - 1;
    const link = !current && (item.to || item.href);
    return {
        item,
        component: link ? UiLink : 'span',
        attributes: link
            ? { to: item.to, href: item.href, purpose: 'text', variant: 'muted' } as const
            : { 'aria-current': current ? 'page' : undefined } as const,
    };
}));
</script>

<template>
    <nav v-if="trail.length" class="ui-breadcrumbs" :aria-label="label ?? t('components.breadcrumbs.label')">
        <ol role="list">
            <li v-for="({ item, component, attributes }, index) in trail" :key="item.id ?? index">
                <UiIcon v-if="index" name="chevron-right" size="metadata" class="ui-breadcrumb-separator rtl:rotate-180" decorative />
                <component :is="component" v-bind="attributes">
                    <slot name="item" :item="item">
                        <UiCountryFlag v-if="item.country" :code="item.country" />
                        <UiIcon v-else-if="item.icon" :name="item.icon" decorative />
                        {{ item.label }}
                    </slot>
                </component>
            </li>
        </ol>
    </nav>
</template>
