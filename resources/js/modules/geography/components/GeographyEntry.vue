<script setup>
import UiBadge from '@/components/data-display/UiBadge.vue';
import UiCountryFlag from '@/components/data-display/UiCountryFlag.vue';
import UiButton from '@/components/ui/UiButton.vue';
import UiIconButton from '@/components/ui/UiIconButton.vue';
import UiIcon from '@/components/icons/UiIcon.vue';
import { formatNumber } from '@/localization/format';
import { useGeographyLabels } from '../labels';

defineProps({
    entry: { type: Object, required: true }, expanded: Boolean, controls: String, showContext: Boolean,
});
const emit = defineEmits(['inspect', 'editor']);
const { text, locale } = useGeographyLabels();
const count = number => formatNumber(number, undefined, locale.value);
</script>

<template>
    <div class="geo-entry" :class="{ 'geo-entry-open': expanded }">
        <div class="geo-place">
            <UiButton unstyled class="geo-place-trigger"
                :aria-expanded="entry.expandable ? expanded : undefined" :aria-controls="expanded ? controls : undefined"
                @click="emit('inspect')">
                <UiIcon :name="entry.expandable ? (expanded ? 'expand' : 'chevron-right') : 'location'" size="inline" />
                <UiCountryFlag v-if="entry.kind === 'country' || showContext" :code="entry.code" />
                <UiIcon v-else-if="entry.kind === 'region'" name="map" size="navigation" />
                <span>{{ entry.label }}</span>
            </UiButton>
            <span v-if="showContext || entry.blocked" class="geo-place-trail">
                <template v-if="showContext">{{ [text(entry.kind), ...entry.context].join(' · ') }}</template>
                <span v-if="entry.blocked">{{ text('parentInactive') }}</span>
            </span>
        </div>
        <div class="geo-counts">
            <span v-if="entry.kind === 'country' && entry.row.regions_count != null">
                <UiIcon name="map" size="inline" /> {{ text('regionsCount', { count: count(entry.row.regions_count) }) }}
            </span>
            <span v-if="entry.kind !== 'city' && entry.row.cities_count != null">
                <UiIcon name="location" size="inline" /> {{ text('citiesCount', { count: count(entry.row.cities_count) }) }}
            </span>
            <span v-if="entry.kind === 'city' && entry.row.type">
                {{ text('locationType.' + entry.row.type) ?? entry.row.type }}
            </span>
        </div>
        <UiBadge class="geo-state" size="sm" dot :variant="entry.row.is_active ? 'success' : 'neutral'">
            {{ text(entry.row.is_active ? 'active' : 'inactive') }}
        </UiBadge>
        <div class="geo-entry-actions">
            <UiIconButton v-if="entry.canAdd" variant="ghost" size="sm" icon="add"
                :label="text('add', { kind: text(entry.child === 'regions' ? 'region' : 'city') })"
                @click="emit('editor', { kind: entry.child === 'regions' ? 'region' : 'city', trail: entry.trail })" />
            <UiIconButton variant="ghost" size="sm" icon="edit" :label="text('edit', { name: entry.label })"
                @click="emit('editor', { kind: entry.kind, record: entry.row, trail: entry.trail })" />
        </div>
    </div>
</template>
