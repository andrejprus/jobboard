<script setup>
import UiLink from '@/components/ui/UiLink.vue';
import UiButton from '@/components/ui/UiButton.vue';
import { computed } from 'vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { useLanguageStore } from '@/stores/language';

const props = defineProps({
    latitude: { type: [Number, String], required: true },
    longitude: { type: [Number, String], required: true },
    address: { type: String, default: '' },
});
const { text: t } = useLanguageStore();
const streets = [
    ['vilnius', 54.6858, 25.2878], ['kaunas', 54.8995, 23.9136],
    ['klaipeda', 55.7086, 21.1318], ['siauliai', 55.9313, 23.3159],
    ['panevezys', 55.7287, 24.3634],
];
const map = computed(() => {
    const lat = Number(props.latitude);
    const lon = Number(props.longitude);
    if (!Number.isFinite(lat) || Math.abs(lat) > 90 || !Number.isFinite(lon) || Math.abs(lon) > 180) return null;
    const street = streets.find(([, y, x]) => Math.abs(lat - y) <= .0039 && Math.abs(lon - x) <= .0089);
    if (street) {
        const [city, y, x] = street;
        return { name: city, x: 400 + (lon - x) * 800 / .018, y: 270 - (lat - y) * 540 / .008,
            width: 800, height: 540, view: '0 0 800 540', markerSize: 44 };
    }
    const x = (lon + 180) * 6;
    const y = (90 - lat) * 6;
    const left = Math.max(-12, Math.min(1892, x - 140));
    const top = Math.max(-18, Math.min(903, y - 94.5));
    return { name: 'world', x, y, width: 2160, height: 1080, view: [left, top, 280, 189].join(' '), markerSize: 16 };
});
const openMap = computed(() => `https://www.openstreetmap.org/?mlat=${Number(props.latitude)}&mlon=${Number(props.longitude)}#map=17/${Number(props.latitude)}/${Number(props.longitude)}`);
</script>

<template>
    <figure v-if="map" class="overflow-hidden rounded-lg border border-subtle bg-surface">
        <svg :viewBox="map.view" class="block w-full bg-surface-muted" role="img"
            :aria-label="[t('company.public.officeMap'), address].filter(Boolean).join(' · ')">
            <image :href="`/maps/${map.name}.webp`" :width="map.width" :height="map.height" />
            <foreignObject :x="map.x - map.markerSize / 2" :y="map.y - map.markerSize"
                :width="map.markerSize" :height="map.markerSize">
                <UiIcon name="location" class="h-full w-full rounded-full bg-surface text-primary" />
            </foreignObject>
        </svg>
        <figcaption class="flex flex-wrap items-center justify-between gap-2 p-3 text-sm text-secondary">
            <UiButton :href="openMap" icon="map" variant="secondary" size="sm" rel="noopener" target="_blank">{{ t('company.public.openMap') }}</UiButton>
            <UiLink v-if="map.name === 'world'" purpose="reference" href="https://www.naturalearthdata.com/">{{ t('company.public.naturalEarth') }}</UiLink>
            <UiLink v-else purpose="reference" href="https://www.openstreetmap.org/copyright">{{ t('company.public.openStreetMap') }}</UiLink>
        </figcaption>
    </figure>
</template>
