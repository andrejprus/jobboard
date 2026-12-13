<script setup lang="ts">
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import UiRegion from '@/components/layouts/UiRegion.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { useLanguageStore } from '@/stores/language';
import { useAuthStore } from '@/stores/auth';
import { usePlatformUi } from '@/composables/usePlatformUi';
import { appFeatures } from '../content/appFeatures';

const route = useRoute();
const auth = useAuthStore();
const platform = usePlatformUi();
const { text: t } = useLanguageStore();
const features = computed(() => appFeatures.map(feature => {
    let name = feature.route;
    if (name === 'companies' && !platform.settings.ui_company_navigation) return null;
    if (name === 'register-candidate' && auth.isAuthenticated) name = auth.isSeeker ? 'candidate.applications' : '';
    if (name === 'register-employer' && auth.isAuthenticated) name = auth.isEmployer ? 'employer.dashboard' : '';
    return { ...feature, name };
}).filter(feature => feature !== null));
</script>

<template>
    <section class="android-features" aria-labelledby="mobile-app-features">
        <UiRegion layout="flow">
            <UiHeading as="h2" id="mobile-app-features">{{ t('public.app.featuresTitle') }}</UiHeading>
            <p class="text-secondary">{{ t('public.app.featuresIntro') }}</p>
        </UiRegion>
        <ul class="android-tools" role="list">
            <li v-for="item in features" :key="item.id">
                <span class="android-symbol"><UiIcon :name="item.icon" size="primary" /></span>
                <div>
                    <UiHeading as="h3" size="sm">
                        <UiButton v-if="item.name" unstyled class="android-tool-link" icon="forward"
                            :to="{ name: item.name, query: { lang: route.query.lang } }">
                            <span>{{ t(item.titleKey) }}</span>
                        </UiButton>
                        <template v-else>{{ t(item.titleKey) }}</template>
                    </UiHeading>
                    <p class="text-secondary">{{ t(item.descriptionKey) }}</p>
                </div>
            </li>
        </ul>
        <div class="android-shortcut">
            <UiIcon name="website" size="category" />
            <p>{{ t('public.app.features.europeText') }}</p>
            <UiButton icon="website" variant="secondary" :to="{ name: 'jobs-in-europe', query: { lang: route.query.lang } }">
                {{ t('jobs.europe.title') }}
            </UiButton>
        </div>
    </section>
</template>
