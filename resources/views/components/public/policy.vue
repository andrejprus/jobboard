<script setup>
defineProps(['content', 'lang']);
</script>

<template>
  <LayoutsPage :breadcrumbs="content.breadcrumbs" id="public-page-content" class="ui-container policy-page py-8" data-size="page" data-padded="true" aria-labelledby="legal-document-title">
    <header class="policy-banner">
      <div class="policy-title">
        <span class="policy-mark"><LucideIcon :name="content.policy.icon" class="size-8" /></span>
        <h1 class="ui-heading" id="legal-document-title" data-size="xl" :lang="content.language">{{ content.title }}</h1>
      </div>
      <UiAction icon="mail" data-variant="secondary" :href="route('web.public.contact', { category: content.policy.category, ...lang })">
        {{ content.policy.contact }}
      </UiAction>
    </header>
    <div class="policy-layout">
      <div class="policy-reader">
        <p v-if="content.policy.notice" class="mb-4">{{ content.policy.notice }}</p>
        <PublicBody :content="content" />
      </div>
      <nav class="policy-directory" aria-labelledby="policy-collection">
        <h2 class="ui-heading policy-caption" id="policy-collection" data-size="sm">
          <LucideIcon name="document" class="recovery-icon" />{{ content.policy.collection }}
        </h2>
        <UiAction
          v-for="(item, slug) in content.policy.directory"
          :key="slug"
          :icon="item.icon"
          data-variant="ghost"
          :aria-current="slug === content.policy.slug ? 'page' : null"
          :href="route('web.public.policy', { policy: slug, ...lang })"
        >
          <span>{{ item.title }}</span>
        </UiAction>
      </nav>
    </div>
  </LayoutsPage>
</template>
