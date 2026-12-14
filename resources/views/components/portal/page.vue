<script setup>
defineProps(['page', 'labels', 'lang', 'history']);
</script>

<template>
  <LayoutsPage :breadcrumbs="page.breadcrumbs" id="portal-page-content" class="ui-container space-y-5 py-8" data-size="page" data-padded="true" :lang="page.tab ? 'lt' : null">
    <template v-if="page.tab">
      <header class="changelog-header">
        <h1 id="changelog-title" class="changelog-line gap-3 text-page-title">
          <LucideIcon name="history" size="32" class="text-primary" /><span>{{ page.title }}</span>
        </h1>
        <p>{{ page.intro }}</p>
      </header>
      <nav class="changelog-switch" aria-labelledby="changelog-title">
        <UiAction icon="website" :aria-current="page.tab === 'website' ? 'page' : null" :data-variant="page.tab === 'website' ? 'primary' : 'secondary'"
          :href="route('web.info', { info: 'changelog', ...lang })">{{ history.tabs.website }}</UiAction>
        <UiAction icon="smartphone" :aria-current="page.tab === 'mobile' ? 'page' : null" :data-variant="page.tab === 'mobile' ? 'primary' : 'secondary'"
          :href="route('web.info', { info: 'changelog', tab: 'mobile', ...lang })">{{ history.tabs.mobile }}</UiAction>
      </nav>
      <div v-if="page.day" class="changelog-date changelog-line gap-2">
        <LucideIcon name="calendar" class="text-primary" /><time :datetime="page.day.date">{{ page.day.date }}</time>
      </div>
      <p v-else>{{ history.results.none }}</p>
      <div v-for="(changes, section) in page.day?.sections" :key="section" class="changelog-topic">
        <h2 v-if="page.tab === 'website'" class="text-section-heading">{{ history.sections[section] }}</h2>
        <ul class="changelog-entries grid gap-4 text-secondary">
          <li v-for="change in changes" :key="change.id" class="changelog-line gap-3">
            <LucideIcon :name="change.icon" size="16" /><span class="min-w-0">{{ interpolate(change.text, { '{appName}': appName() }) }}</span>
          </li>
        </ul>
      </div>
    </template>
    <template v-else>
      <h1 class="text-page-title">{{ page.title }}</h1>
      <p v-if="page.intro">{{ page.intro }}</p>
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
  </LayoutsPage>
</template>
