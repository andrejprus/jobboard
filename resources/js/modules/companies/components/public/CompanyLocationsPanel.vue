<script setup>
import UiCard from '@/components/ui/UiCard.vue';
import UiLink from '@/components/ui/UiLink.vue';
import CompanyOfficeMap from '@/components/geography/CompanyOfficeMap.vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { safePhoneUri } from '@/components/forms/phoneValue';
import { useLanguageStore } from '@/stores/language';

defineProps({ locations: { type: Array, required: true } });
const { text: t } = useLanguageStore();
</script>

<template>
    <div class="grid min-w-0 items-start gap-4 py-4 lg:grid-cols-2 lg:[&>:last-child:nth-child(odd)]:col-span-full">
        <UiCard variant="surface" as="article" v-for="office in locations" :key="office.id" class="ui-section-flow p-4 sm:p-6">
            <UiHeading as="h2" size="md" class="flex items-center gap-2 wrap-anywhere">
                <UiCountryFlag :code="office.country_code"><UiIcon name="location" /></UiCountryFlag>
                {{ office.name }}
            </UiHeading>
            <p v-if="office.location_type" class="text-sm text-secondary">{{ t('enums.company_location_type.' + office.location_type + '.label') }}</p>
            <address v-if="office.address" class="not-italic wrap-anywhere">{{ office.address }}</address>
            <p v-if="office.description" class="whitespace-pre-line text-secondary wrap-anywhere">{{ office.description }}</p>
            <p v-if="office.opening_hours" class="flex items-center gap-2 text-sm text-secondary">
                <UiIcon name="time" /><span class="whitespace-pre-line wrap-anywhere">{{ office.opening_hours }}</span>
            </p>
            <p v-if="office.accessibility_description" class="whitespace-pre-line text-secondary wrap-anywhere">{{ office.accessibility_description }}</p>
            <div v-if="office.email || office.phone" class="flex flex-wrap gap-3 text-info wrap-anywhere">
                <UiLink purpose="text" v-if="office.email" :href="'mailto:' + office.email" class="underline">{{ office.email }}</UiLink>
                <UiLink purpose="text" v-if="safePhoneUri(office.phone)" :href="safePhoneUri(office.phone)" class="underline">{{ office.phone }}</UiLink>
            </div>
            <ul v-if="office.facilities?.length" class="grid gap-2 sm:grid-cols-2">
                <li v-for="facility in office.facilities" :key="facility.id" class="flex items-center gap-2 text-sm text-secondary wrap-anywhere">
                    <UiIcon :name="facility.icon || 'companies'" />{{ facility.label }}
                </li>
            </ul>
            <CompanyOfficeMap v-if="office.latitude != null && office.longitude != null"
                :latitude="office.latitude" :longitude="office.longitude" :address="office.address ?? office.name" />
        </UiCard>
    </div>
</template>
