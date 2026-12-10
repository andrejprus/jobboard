<script setup>
import { RouterLink, useRoute } from 'vue-router';
import UiIcon from '@/components/icons/UiIcon.vue';
import { pathIsActive } from '@/modules/audiences';
import { useLanguageStore } from '@/stores/language';

defineProps({
    sections: { type: Array, required: true },
    companyRoute: { type: Function, required: true },
    unreadMessages: { type: Number, default: 0 },
    collapsed: Boolean,
});
const emit = defineEmits(['follow']);
const route = useRoute();
const { text: t } = useLanguageStore();

function follow(event, navigate) {
    navigate(event);
    if (event.defaultPrevented) emit('follow');
}

function isActive(item) {
    if (item.id === 'candidates') return route.path === item.to || route.path.startsWith('/employer/applications/');
    return pathIsActive(route.path, item.to, item);
}
</script>

<template>
    <nav :aria-label="t('navigation.employerArea')" class="px-3 py-4">
        <section v-for="section in sections" :key="section.id" class="employer-sidebar__section workspace-nav-section" :data-section="section.id">
            <h2 v-if="section.label" class="employer-sidebar__heading workspace-nav-heading px-3">{{ t('navigation.employer.section.' + section.id, section.label) }}</h2>
            <ul role="list" class="space-y-1">
                <li v-for="item in section.items" :key="item.id">
                    <RouterLink v-slot="{ href, navigate }" :to="companyRoute(item.to)" custom>
                        <a :href="href" :data-item="item.id" :aria-current="isActive(item) ? 'page' : undefined"
                            :title="collapsed ? t(item.labelKey ?? 'navigation.employer.' + item.id, item.label) : undefined"
                            class="employer-sidebar__link workspace-nav-link flex items-center justify-between gap-2 rounded-md px-3 py-2 text-sm"
                            @click="follow($event, navigate)">
                            <UiIcon :name="item.icon" size="navigation" />
                            <span class="workspace-nav-label min-w-0 flex-1 wrap-anywhere">{{ t(item.labelKey ?? 'navigation.employer.' + item.id, item.label) }}</span>
                            <template v-if="item.id === 'inbox' && unreadMessages">
                                <span aria-hidden="true" class="shrink-0 rounded bg-info-surface px-1 text-meta text-info">{{ unreadMessages > 99 ? '99+' : unreadMessages }}</span>
                                <span class="sr-only">{{ t('navigation.unreadMessages', undefined, { count: unreadMessages }) }}</span>
                            </template>
                            <span v-if="item.soon" class="employer-sidebar__soon shrink-0 rounded-sm px-2" data-test="soon-badge">{{ t('navigation.soon') }}</span>
                        </a>
                    </RouterLink>
                </li>
            </ul>
        </section>
        <RouterLink v-slot="{ href, navigate }" to="/" custom>
            <a :href="href" class="employer-sidebar__link workspace-action mt-6 flex items-center gap-2 rounded-md px-3 py-2 text-sm"
                :title="collapsed ? t('navigation.backToSite') : undefined" data-test="back-to-site" @click="follow($event, navigate)">
                <UiIcon name="home" size="navigation" />
                <span class="workspace-nav-label">{{ t('navigation.backToSite') }}</span>
            </a>
        </RouterLink>
    </nav>
</template>
