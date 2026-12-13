<script setup>
defineProps(['node', 'labels']);
</script>

<template>
  <span class="discovery-branch-copy">
    <span class="location-name">{{ node.name }}</span>
    <span class="discovery-branch-count" :data-active="node.jobs_count > 0 ? 'true' : 'false'">
      {{ interpolate(labels['jobs.search.total'], { '{count}': localizedCount(node.jobs_count ?? 0) }) }}
    </span>
  </span>
</template>
