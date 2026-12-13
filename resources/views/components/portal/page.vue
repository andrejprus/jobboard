<script setup>
defineProps(['page', 'labels', 'lang', 'history']);
</script>

<template>
  <main id="portal-page-content" class="ui-container space-y-5 py-8" data-size="page" data-padded="true" :lang="page.day ? 'lt' : null">
    <h1 v-if="page.day" class="changelog-line gap-3 text-page-title">
      <LucideIcon name="history" size="32" class="text-primary" /><span>{{ page.title }}</span>
    </h1>
    <h1 v-else class="text-page-title">{{ page.title }}</h1>
    <p v-if="page.intro">{{ page.intro }}</p>
    <template v-if="page.day">
      <div class="changelog-line gap-2">
        <LucideIcon name="calendar" class="text-primary" /><time :datetime="page.day.date">{{ page.day.date }}</time>
      </div>
      <UiSection v-for="(changes, section) in page.day.sections" :key="section" :title="history.sections[section]">
        <ul class="grid gap-4 text-secondary">
          <li v-for="change in changes" :key="change.id" class="changelog-line gap-3">
            <LucideIcon :name="change.icon" size="16" /><span class="min-w-0">{{ interpolate(change.text, { '{appName}': appName() }) }}</span>
          </li>
        </ul>
      </UiSection>
    </template>
    <template v-else>
      <div class="flex flex-wrap gap-3">
        <UiAction v-if="page.path === 'forgot-password'" icon="login" data-variant="secondary" :href="route('web.workspace', { cabinet: 'login', ...lang })">{{ labels['navigation.login'] }}</UiAction>
        <template v-else>
          <UiAction icon="lock" data-variant="secondary" :href="route('web.workspace', { cabinet: 'forgot-password', ...lang })">{{ labels['auth.forgotPassword'] }}</UiAction>
          <UiAction icon="briefcase" :href="route('web.workspace', { cabinet: 'register', ...lang })">{{ labels['auth.createAnAccount'] }}</UiAction>
        </template>
      </div>
      <UiAction v-if="page.path === 'register/candidate' || page.path === 'register/employer'" icon="help-circle"
        data-variant="secondary" :href="route('web.public.faq', lang)">{{ labels['public.faq.all'] }}</UiAction>
    </template>
  </main>
</template>
