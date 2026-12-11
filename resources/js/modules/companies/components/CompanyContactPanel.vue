<script setup>
import { computed } from 'vue';
import CompanyOfficeMap from '@/components/geography/CompanyOfficeMap.vue';
import RichTextContent from '@/components/data-display/RichTextContent.vue';
import { safePhoneUri } from '@/components/forms/phoneValue';
import { safeWebUrl } from '@/components/forms/safeWebUrl';
import UiIcon from '@/components/icons/UiIcon.vue';
import UiHeading from '@/components/ui/UiHeading.vue';
import { useLanguageStore } from '@/stores/language';

const props = defineProps({ company: { type: Object, required: true }, website: { type: String, default: null } });
const { text: t } = useLanguageStore();
const profile = computed(() => props.company.profile ?? {});
const address = computed(() => [...new Set([profile.value.public_address, profile.value.postal_code,
    profile.value.location?.city, profile.value.location?.region, profile.value.location?.country].filter(Boolean))].join(', '));
const hasMap = computed(() => profile.value.office_latitude != null && profile.value.office_longitude != null);
const contacts = computed(() => {
    const current = [
        { key: 'company.public.email', icon: 'email', url: profile.value.public_email && `mailto:${profile.value.public_email}`, value: profile.value.public_email },
        { key: 'company.public.phone', icon: 'phone', url: safePhoneUri(profile.value.public_phone), value: profile.value.public_phone },
        ...(props.company.sections?.contacts ?? []).map((item) => {
            const email = item.kind.endsWith('_email');
            return { key: 'enums.company_contact_kind.' + item.kind + '.label', icon: email ? 'email' : 'phone',
                url: email && item.value ? `mailto:${item.value}` : safePhoneUri(item.value), value: item.value,
                person: item.contact_person, position: item.contact_position, hours: item.contact_hours };
        }),
    ];
    return [...new Map(current.filter(({ url }) => url).map((item) => [item.url, item])).values()];
});
const links = computed(() => {
    const items = [
        { key: 'company.public.website', url: props.website },
        { key: 'company.public.field.careers_url', url: profile.value.careers_url },
        { key: 'company.public.linkedin', url: profile.value.linkedin_url },
        { key: 'company.public.facebook', url: profile.value.facebook_url },
        ...(profile.value.social_links ?? []).map((url) => ({ url })),
        ...(props.company.sections?.social_links ?? []),
    ];
    const unique = new Map();
    for (const { key, url, label, icon } of items) {
        const href = safeWebUrl(url);
        if (href && !unique.has(href)) unique.set(href, { href, key, label, icon, host: new URL(href).hostname });
    }
    return [...unique.values()];
});
const visitDetails = computed(() => [
    { key: 'company.public.field.office_hours', icon: 'calendar', value: profile.value.office_hours },
    { key: 'company.public.field.arrival_instructions', icon: 'location', value: profile.value.arrival_instructions },
    { key: 'company.public.field.accessibility_info', icon: 'info', value: profile.value.accessibility_info },
].filter(({ value }) => value));
const hasOffice = computed(() => Boolean(address.value || hasMap.value || visitDetails.value.length));
const hasDirectory = computed(() => contacts.value.length || links.value.length || !hasOffice.value);
const hasIntroduction = computed(() => Boolean(props.company.description || profile.value.products_services));
</script>

<template>
    <div class="grid min-w-0 items-start gap-4 py-4 sm:gap-6" :class="{ 'lg:grid-cols-2': hasOffice && (hasDirectory || hasIntroduction) }">
        <div v-if="hasDirectory || hasIntroduction" class="grid min-w-0 gap-4 sm:gap-6">
            <section v-if="hasDirectory" class="ui-surface min-w-0 space-y-4 p-4 sm:p-6" aria-labelledby="company-contact-heading">
                <UiHeading as="h2" size="md" id="company-contact-heading">{{ t('company.public.contact') }}</UiHeading>
                <dl v-if="contacts.length" class="grid gap-3">
                    <div v-for="item in contacts" :key="item.url" class="grid min-w-0 layout-icon-content items-start gap-x-3">
                        <dt class="col-span-2 grid grid-cols-subgrid items-center text-sm text-secondary">
                            <UiIcon :name="item.icon" class="text-primary" size="navigation" />
                            {{ t(item.key) }}
                        </dt>
                        <dd class="col-start-2 min-w-0">
                            <a class="inline-flex min-h-11 items-center wrap-anywhere font-semibold text-info underline" :href="item.url"
                                :aria-label="t(item.key) + ': ' + item.value">{{ item.value }}</a>
                            <p v-if="item.person || item.position" class="text-sm text-secondary wrap-anywhere">{{ [item.person, item.position].filter(Boolean).join(' · ') }}</p>
                            <p v-if="item.hours" class="text-sm text-secondary wrap-anywhere">{{ item.hours }}</p>
                        </dd>
                    </div>
                </dl>
                <div v-if="links.length" :class="{ 'border-t border-subtle pt-4': contacts.length }" class="space-y-2">
                    <UiHeading as="h3" size="sm">{{ t('company.public.online') }}</UiHeading>
                    <ul class="flex flex-wrap gap-2">
                        <li v-for="link in links" :key="link.href" class="min-w-0">
                            <a :href="link.href" target="_blank" rel="noopener noreferrer"
                                class="inline-flex min-h-11 max-w-full items-center gap-2 rounded-md border border-subtle px-3 py-2 text-sm font-medium text-info hover:underline">
                                <span class="min-w-0 wrap-anywhere">{{ link.label || (link.key ? t(link.key) : link.host) }}</span>
                                <UiIcon :name="link.icon || 'external'" size="inline" class="shrink-0" />
                            </a>
                        </li>
                    </ul>
                </div>
                <p v-if="!contacts.length && !links.length && !hasOffice" class="text-secondary">{{ t('company.public.contactEmpty') }}</p>
            </section>
            <section v-if="hasIntroduction" class="ui-surface min-w-0 space-y-4 p-4 sm:p-6" aria-labelledby="company-contact-about">
                <UiHeading id="company-contact-about" as="h2" size="md">{{ t('company.public.about') }}</UiHeading>
                <RichTextContent v-if="company.description" :value="company.description_document ?? company.description" class="max-w-prose wrap-anywhere text-secondary" />
                <div v-if="profile.products_services" class="space-y-2" :class="{ 'border-t border-subtle pt-4': company.description }">
                    <UiHeading as="h3" size="sm">{{ t('company.public.field.products_services') }}</UiHeading>
                    <p class="max-w-prose whitespace-pre-line wrap-anywhere text-secondary">{{ profile.products_services }}</p>
                </div>
            </section>
        </div>
        <section v-if="hasOffice" class="ui-surface min-w-0 overflow-hidden" aria-labelledby="company-visit-heading">
            <div class="space-y-3 p-4 sm:p-6">
                <UiHeading as="h2" size="md" id="company-visit-heading">{{ t('company.public.visitOffice') }}</UiHeading>
                <address v-if="address" class="flex items-start gap-2 text-secondary not-italic">
                    <UiIcon name="location" size="navigation" class="shrink-0 text-primary" /><span class="wrap-anywhere">{{ address }}</span>
                </address>
            </div>
            <div v-if="hasMap" data-test="company-office-map" class="min-w-0 px-4 pb-4 sm:px-6 sm:pb-6">
                <CompanyOfficeMap :latitude="profile.office_latitude" :longitude="profile.office_longitude" :address="address" />
            </div>
            <dl v-if="visitDetails.length" class="divide-y divide-subtle border-t border-subtle px-4 sm:px-6">
                <div v-for="item in visitDetails" :key="item.key" class="space-y-2 py-4">
                    <dt class="flex items-start gap-2 font-semibold text-strong">
                        <UiIcon :name="item.icon" size="navigation" class="shrink-0 text-primary" />{{ t(item.key) }}
                    </dt>
                    <dd class="max-w-prose whitespace-pre-line wrap-anywhere text-secondary">{{ item.value }}</dd>
                </div>
            </dl>
        </section>
    </div>
</template>
