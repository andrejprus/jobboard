<script setup>
defineProps(['nodes', 'searchPath', 'labels', 'lang']);
</script>

<template>
  <UiSection :title="labels['jobs.discovery.categories']">
    <ul class="location-categories grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
      <li v-for="node in nodes" :key="node.id">
        <UiContentLink
          purpose="record" :href="query(searchPath, { category_id: node.id, ...lang })"
          class="discovery-branch discovery-branch-row ui-surface h-full rounded-lg p-4"
        >
          <LucideIcon :name="categoryIcon(node.icon)" class="discovery-branch-icon text-primary" />
          <PublicLocationLabel :node="node" :labels="labels" />
          <LucideIcon name="chevron-right" />
        </UiContentLink>
      </li>
    </ul>
  </UiSection>
</template>
