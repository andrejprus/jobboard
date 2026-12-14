<script setup>
defineProps(['url', 'label', 'kind', 'icon']);
</script>

<template>
  <template v-if="mailText()">{{ label }}{{ label === url ? '' : ': ' + url }}{{ '\n' }}</template>
  <table v-else-if="kind === 'button'" class="action" align="center" width="100%" cellpadding="0" cellspacing="0" role="presentation">
    <tbody>
      <tr>
        <td align="center"><a :href="url" class="button button-primary" target="_blank" rel="noopener"><LucideIcon :name="icon ?? 'mail'" :size="18" /> {{ label }}</a></td>
      </tr>
    </tbody>
  </table>
  <a v-else :class="kind === 'brand' ? null : 'break-all'" :href="url">{{ label }}</a>
</template>
