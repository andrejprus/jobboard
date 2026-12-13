<script setup lang="ts">
import UiLink from '@/components/ui/UiLink.vue';
import UiAvatar from '@/components/data-display/UiAvatar.vue';
import { computed } from 'vue';
import type { RouteLocationRaw } from 'vue-router';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiCard from '@/components/ui/UiCard.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { formatDate } from '@/localization/format';
import { useLanguageStore } from '@/stores/language';
import { isCategory, notificationCategories, type NotificationAudience, type NotificationEntry } from '@/modules/notifications/types';

const props = defineProps<{
    entry: NotificationEntry;
    audience: NotificationAudience;
    companyId?: number | string;
    busy?: boolean;
    compact?: boolean;
}>();
defineEmits<{ read: [id: number | string]; navigate: [] }>();
const language = useLanguageStore();
const { text: t } = language;
const category = computed(() => isCategory(props.entry.category) ? props.entry.category : 'system');
const presentation = computed(() => notificationCategories[category.value]);
const title = computed(() => props.entry.title
    || (props.entry.action && t(`offers.activity.${props.entry.action}`, t(presentation.value.label)))
    || t(presentation.value.label));
const created = computed(() => formatDate(props.entry.created_at, { dateStyle: 'medium', timeStyle: 'short' }, language.current));

const target = computed<RouteLocationRaw | undefined>(() => {
    const { entry, audience, companyId } = props;
    const query = companyId && audience === 'employer' ? { company_id: companyId } : {};
    if (category.value === 'messages' && entry.related_id) {
        return { name: `${audience}.messages`, query: { ...query, id: entry.related_id } };
    }
    if (category.value === 'security') return { name: 'account-security' };
    if (audience === 'candidate') {
        if (category.value === 'applications' && entry.related_id) return { name: 'candidate.applications', query: { application_id: entry.related_id } };
        if (category.value === 'interviews' && entry.related_id) return { name: 'candidate.interviews', query: { application_id: entry.related_id } };
        if (category.value === 'jobs' && entry.related_slug) return { name: 'job-details', params: { slug: entry.related_slug } };
        if (category.value === 'recommendations') return { name: 'candidate.recommendations' };
        if (category.value === 'saved_searches') return { name: 'candidate.saved-matches' };
    } else {
        if (entry.subject_type === 'application' && entry.subject_id) return { name: 'employer.applications.show', params: { id: entry.subject_id }, query };
        if (entry.subject_type === 'job' && entry.subject_id) return { name: 'employer.jobs.show', params: { id: entry.subject_id }, query };
        if (entry.subject_type === 'interview') return { name: 'employer.calendar', query };
        if (entry.subject_type === 'offer') return { name: 'employer.offers', query };
        if (entry.subject_type === 'task') return { name: 'employer.tasks', query };
        if (category.value === 'saved_searches') return { name: 'employer.saved-searches', query };
    }
    return undefined;
});
</script>

<template>
    <UiCard as="li" :padding="compact ? 'sm' : 'md'" class="min-w-0" data-test="notification-item">
        <div class="grid layout-icon-content items-center gap-x-3 gap-y-2">
            <UiIcon :name="presentation.icon" class="text-info" />
            <UiHeading :as="compact ? 'h3' : 'h2'" size="sm" class="wrap-anywhere">
                <UiLink v-if="target" purpose="record" :to="target" class="text-info underline" @click="$emit('navigate')">{{ title }}</UiLink>
                <template v-else>{{ title }}</template>
            </UiHeading>
            <div class="col-start-2 min-w-0 space-y-2">
                <div class="flex flex-wrap items-center gap-2 text-sm text-secondary">
                    <span>{{ t(presentation.label) }}</span>
                    <time v-if="created" :datetime="entry.created_at ?? undefined">{{ created }}</time>
                    <UiBadge v-if="!entry.read_at" size="sm" variant="info">{{ t('navigation.ui.unread') }}</UiBadge>
                </div>
                <div v-if="!compact && entry.actor" class="flex items-center gap-2 text-sm text-secondary">
                  <UiAvatar :src="entry.actor_avatar_url" :name="entry.actor" size="sm" decorative />
                  <span class="wrap-anywhere">{{ entry.actor }}</span>
                </div>
                <RichTextContent v-if="!compact && (entry.message_document || entry.message)"
                    :value="entry.message_document ?? entry.message" class="wrap-anywhere text-sm text-secondary" />
                <UiButton icon="confirm" v-if="!entry.read_at" size="sm" variant="secondary" :disabled="busy" @click="$emit('read', entry.id)">
                    {{ t('notifications.ui.mark-as-read') }}
                </UiButton>
            </div>
        </div>
    </UiCard>
</template>
