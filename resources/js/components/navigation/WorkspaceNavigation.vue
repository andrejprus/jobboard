<script setup>
import { RouterLink, useRoute } from 'vue-router';
import WorkspaceNavigationSearch from './WorkspaceNavigationSearch.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';

defineOptions({ inheritAttrs: false });
defineProps({
    searchable: Boolean,
    searchClass: { type: String, default: 'mx-2 mt-2' },
    mobileTarget: { type: Object, default: undefined },
    sections: { type: Array, required: true },
    label: { type: String, required: true },
    destination: { type: Function, default: (to) => to },
    active: { type: Function, required: true },
    messagesItem: String,
    unreadMessages: { type: Number, default: 0 },
    collapsed: Boolean,
    backToSite: Boolean,
});
const emit = defineEmits(['follow']);
const route = useRoute();
const { text: t } = useLanguageStore();

function follow(event, navigate) {
    navigate(event);
    if (event.defaultPrevented) emit('follow');
}
</script>

<template>
    <WorkspaceNavigationSearch v-if="searchable" :sections="sections" :destination="destination" :mobile-target="mobileTarget" :class="searchClass" />
    <nav v-bind="$attrs" :aria-label="label">
        <section v-for="section in sections" :key="section.id" class="workspace-nav-section" :data-section="section.id">
            <h2 v-if="section.labelKey" class="workspace-nav-heading vertical-menu-item">
                <UiIcon :name="section.icon" size="navigation" />
                <span class="min-w-0 wrap-anywhere">{{ t(section.labelKey) }}</span>
            </h2>
            <ul role="list" class="space-y-1">
                <li v-for="item in section.items" :key="item.id">
                    <RouterLink v-slot="{ href, navigate }" :to="destination(item.to)" custom>
                        <a :href="href" :data-item="item.id" :aria-current="active(route.path, item) ? 'page' : undefined"
                            :title="collapsed ? t(item.labelKey) : undefined"
                            class="workspace-nav-link vertical-menu-item rounded-md px-3 py-2 text-sm"
                            @click="follow($event, navigate)">
                            <UiIcon :name="item.icon" size="navigation" />
                            <span class="workspace-nav-label min-w-0 flex-1 wrap-anywhere">{{ t(item.labelKey) }}</span>
                            <template v-if="item.id === messagesItem && unreadMessages">
                                <span aria-hidden="true" class="workspace-nav-count shrink-0 rounded bg-info-surface px-1 text-meta text-info">{{ unreadMessages > 99 ? '99+' : unreadMessages }}</span>
                                <span class="sr-only">{{ t('navigation.unreadMessages', undefined, { count: unreadMessages }) }}</span>
                            </template>
                            <span v-if="item.soon" class="workspace-nav-soon shrink-0 rounded-sm px-2" data-test="soon-badge">{{ t('navigation.soon') }}</span>
                        </a>
                    </RouterLink>
                </li>
            </ul>
        </section>
        <RouterLink v-if="backToSite" v-slot="{ href, navigate }" :to="{ name: 'home' }" custom>
            <a :href="href" class="workspace-action vertical-menu-item mt-6 rounded-md px-3 py-2 text-sm"
                :title="collapsed ? t('navigation.backToSite') : undefined" data-test="back-to-site" @click="follow($event, navigate)">
                <UiIcon name="home" size="navigation" />
                <span class="workspace-nav-label">{{ t('navigation.backToSite') }}</span>
            </a>
        </RouterLink>
    </nav>
</template>
