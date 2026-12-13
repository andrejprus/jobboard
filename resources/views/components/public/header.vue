<script setup>
defineProps(['content', 'lang', 'androidRelease']);
</script>

<template>
  <Breadcrumbs :items="content.breadcrumbs ?? []" />
  <header class="ui-section-flow wrap-anywhere">
    <h1 class="text-page-title" :lang="content.language">{{ content.title }}</h1>
    <UiContentLink v-if="content.company" purpose="record" class="justify-self-start" :href="linkTo(content.company.url, lang)">
      {{ content.company.name }}
    </UiContentLink>
    <p v-else-if="content.intro">{{ content.intro }}</p>
    <template v-if="content.android">
      <template v-if="androidRelease">
        <UiAction icon="download" class="justify-self-start" :href="androidRelease.url" :download="androidRelease.filename">
          {{ content.android.download }}
        </UiAction>
        <p class="text-sm text-secondary">
          {{ interpolate(content.android.format, { '{version}': androidRelease.version, '{size}': formatNumber(androidRelease.bytes / 1048576, 2) }) }}
        </p>
        <p class="text-xs text-secondary wrap-anywhere" dir="ltr">{{ content.android.digest }} · {{ androidRelease.sha256 }}</p>
      </template>
      <p v-else>{{ content.android.pending }}</p>
    </template>
  </header>
</template>
