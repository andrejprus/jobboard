<script setup>
defineProps({
    title: { type: String, required: true },
    rows: { type: Array, required: true },
});
</script>

<template>
  <section class="rounded-xl border border-subtle bg-surface p-4">
    <h2 class="mb-3 text-sm font-semibold text-strong">{{ title }}</h2>
    <dl v-if="rows.length" class="divide-y divide-slate-100">
      <div v-for="row in rows" :key="row.label" class="flex items-center justify-between gap-6 py-2 text-sm">
        <dt class="text-secondary">{{ row.label }}</dt>
        <dd class="font-medium tabular-nums text-strong">{{ Number(row.value).toLocaleString() }}</dd>
      </div>
    </dl>
    <p v-else class="py-2 text-sm text-muted">No recorded data.</p>
  </section>
</template>
