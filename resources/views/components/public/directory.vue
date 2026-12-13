<script setup>
defineProps(['companies', 'categories', 'professions', 'nodes', 'lang', 'labels']);
</script>

<template>
  <UiSection v-if="count(companies)" :title="t('seo.pages.companies_title')">
    <ul class="space-y-2">
      <li v-for="company in companies" :key="company.slug">
        <UiContentLink purpose="record" :href="linkTo(route('web.public.company', { slug: company.slug }), lang)">
          {{ company.name }}
        </UiContentLink>
      </li>
    </ul>
  </UiSection>
  <UiSection v-if="count(categories)" :title="t('seo.discovery.categories')">
    <ul class="space-y-2">
      <li v-for="node in categories" :key="node.id">
        <UiAction icon="category" data-variant="secondary" :href="linkTo(route('web.discovery.taxonomy', { kind: 'categories', entry: node.id }), lang)">
          {{ node.name }}
        </UiAction>
      </li>
    </ul>
  </UiSection>
  <UiSection v-if="count(professions)" :title="t('seo.discovery.popular_professions')">
    <ul class="space-y-2">
      <li v-for="profession in professions" :key="profession.path">
        <UiAction icon="briefcase" data-variant="secondary" :href="linkTo(profession.path, lang)">{{ profession.title }}</UiAction>
      </li>
    </ul>
  </UiSection>
  <ul v-if="count(nodes)" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
    <li v-for="node in nodes" :key="node.url">
      <UiContentLink
        v-if="node.flag ?? null" purpose="record" :href="linkTo(node.url, lang)"
        class="discovery-branch discovery-branch-row ui-surface h-full rounded-lg p-4"
      >
        <img :src="node.flag" alt="" width="20" height="15" class="ui-country-flag" />
        <PublicLocationLabel :node="node" :labels="labels" />
        <LucideIcon name="chevron-right" />
      </UiContentLink>
      <UiAction v-else
        class="w-full justify-start whitespace-normal text-start wrap-anywhere"
        :icon="geographyKind(node.kind) ? 'map-pin' : 'category'"
        data-variant="secondary"
        :href="linkTo(node.url, lang)"
      >
        {{ node.name }}
      </UiAction>
      <p v-if="filled(node.description)">{{ plain(node.description) }}</p>
    </li>
  </ul>
</template>
