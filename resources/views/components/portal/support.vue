<script setup>
defineProps(['page', 'lang', 'labels']);
</script>

<template>
  <LayoutsPage :breadcrumbs="page.breadcrumbs" :id="page.path === 'contact' ? 'public-page-content' : 'portal-page-content'" class="ui-container policy-page support-page py-8" data-size="page" data-padded="true">
    <header class="policy-banner support-banner">
      <div class="policy-title">
        <span class="policy-mark"><LucideIcon :name="page.path === 'help' ? 'headset' : (page.path === 'contact' ? 'mail' : 'flag')" :size="32" /></span>
        <h1 class="ui-heading" data-size="xl">{{ page.title }}</h1>
      </div>
      <p>{{ page.intro }}</p>
      <UiAction v-if="page.path !== 'help'" icon="headset" data-variant="secondary" :href="route('web.info', { info: 'help', ...lang })">{{ labels['navigation.footer.helpCenter'] }}</UiAction>
    </header>
    <ul class="support-topics" role="list">
      <template v-for="item in [
        { page: 'faq', route: 'web.public.faq', icon: 'help-circle', label: 'navigation.footer.help', description: 'public.faq.description' },
        { page: 'contact', route: 'web.public.contact', icon: 'mail', label: 'navigation.public.contact', description: 'public.contact.description' },
        { page: 'report-content', route: 'web.info', icon: 'flag', label: 'navigation.footer.reportContent', description: 'public.support.reportDescription' },
        { page: 'accessibility', route: 'web.public.policy', icon: 'accessibility', label: 'navigation.footer.accessibilityStatement', description: 'public.support.accessibilityDescription' }
      ]" :key="item.page">
        <li v-if="item.page !== page.path" class="support-topic">
          <h2 class="ui-heading" data-size="sm">
            <UiAction :icon="item.icon" data-variant="ghost"
              :href="route(item.route, item.page === 'report-content' ? { info: item.page, ...lang } : (item.page === 'accessibility' ? { policy: item.page, ...lang } : lang))">
              <span>{{ labels[item.label] }}</span><LucideIcon name="arrow-right" />
            </UiAction>
          </h2>
          <p>{{ labels[item.description] }}</p>
        </li>
      </template>
    </ul>
    <nav class="support-documents" aria-labelledby="support-documents-title">
      <h2 id="support-documents-title" class="ui-heading support-heading" data-size="sm"><LucideIcon name="document" />{{ labels['public.documents.title'] }}</h2>
      <UiAction icon="privacy" data-variant="ghost" :href="route('web.public.policy', { policy: 'privacy', ...lang })">{{ labels['navigation.public.privacy'] }}</UiAction>
      <UiAction icon="document" data-variant="ghost" :href="route('web.public.policy', { policy: 'terms', ...lang })">{{ labels['navigation.public.terms'] }}</UiAction>
      <UiAction icon="cookies" data-variant="ghost" :href="route('web.public.policy', { policy: 'cookies', ...lang })">{{ labels['navigation.footer.cookieSettings'] }}</UiAction>
    </nav>
  </LayoutsPage>
</template>
