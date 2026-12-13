<script setup>
defineProps(['employer']);
</script>

<template>
  <UiSection v-for="(detail, index) in employer.details" :key="index" :title="detail.label">
    <p class="whitespace-pre-line wrap-anywhere">{{ detail.value }}</p>
  </UiSection>
  <UiSection v-if="count(employer.offices ?? [])" :title="employer.offices_title">
    <ul :class="count(employer.offices) > 1 ? 'grid gap-3 sm:grid-cols-2' : 'grid gap-3'">
      <li v-for="(office, index) in employer.offices" :key="index" class="ui-section-flow wrap-anywhere">
        <strong>{{ office.name }}</strong>
        <address v-if="office.address" class="not-italic">{{ office.address }}</address>
        <p v-if="office.description">{{ office.description }}</p>
        <p v-if="office.opening_hours">{{ office.opening_hours }}</p>
        <UiAction v-if="office.map" icon="map-pin" data-variant="secondary" class="justify-self-start" :href="office.map">
          {{ employer.map_label }}
        </UiAction>
      </li>
    </ul>
  </UiSection>
  <UiSection v-for="(group, index) in employer.catalog ?? []" :key="index" :title="group.heading">
    <ul class="flex flex-wrap gap-3">
      <li v-for="(item, itemIndex) in group.items" :key="itemIndex">{{ item }}</li>
    </ul>
  </UiSection>
  <UiSection v-if="count(employer.documents ?? [])" :title="employer.documents_title">
    <ul class="space-y-2">
      <li v-for="document in employer.documents" :key="document.url">
        <UiAction icon="download" data-variant="secondary" :href="document.url">{{ document.title }}</UiAction>
      </li>
    </ul>
  </UiSection>
  <UiSection v-if="employer.address || count(employer.links ?? {})" :title="employer.title">
    <address v-if="employer.address" class="not-italic">{{ employer.address }}</address>
    <ul class="flex flex-wrap gap-2">
      <li v-for="(label, href) in employer.links" :key="href">
        <UiContentLink v-if="startsWith(href, 'mailto:') || startsWith(href, 'tel:')" purpose="text" class="wrap-anywhere" :href="href">
          {{ label }}
        </UiContentLink>
        <UiAction v-else icon="external-link" data-variant="secondary" :href="href">{{ label }}</UiAction>
      </li>
    </ul>
  </UiSection>
</template>
