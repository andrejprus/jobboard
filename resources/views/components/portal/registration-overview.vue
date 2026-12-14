<script setup>
defineProps(['roles', 'labels', 'lang', 'target', 'breadcrumbs']);
</script>

<template>
  <LayoutsPage :breadcrumbs="breadcrumbs" id="portal-page-content" class="ui-container registration-overview py-8" data-size="page" data-padded="true">
    <header class="registration-intro">
      <div>
        <div class="flex items-center gap-3">
          <span class="auth-panel-icon"><LucideIcon name="register" :size="24" /></span>
          <h1 class="ui-heading min-w-0 text-balance" data-size="xl">{{ labels['auth.registerTitle'] }}</h1>
        </div>
        <p class="mt-2 text-secondary">{{ labels['auth.registration.intro'] }}</p>
      </div>
      <div class="registration-signin">
        <span>{{ labels['auth.alreadyRegistered'] }}</span>
        <UiAction icon="login" data-variant="secondary" :href="route('web.workspace', { cabinet: 'login', ...target })">{{ labels['auth.signIn'] }}</UiAction>
      </div>
    </header>
    <div class="registration-choices">
      <section v-for="role in roles" :key="role.id" class="registration-option" :data-role="role.id" :aria-labelledby="'choose-' + role.id">
        <div class="registration-pitch">
          <div class="min-w-0">
            <h2 class="ui-heading" :id="'choose-' + role.id">{{ labels[role.title] }}</h2>
            <p class="mt-2 text-secondary">{{ labels[role.detail] }}</p>
          </div>
          <div class="registration-art" aria-hidden="true">
            <span class="role-sheet"><LucideIcon :name="role.id === 'candidate' ? 'profile' : 'building'" /></span>
            <span class="role-emblem"><LucideIcon :name="role.id === 'candidate' ? 'search' : 'candidates'" /></span>
          </div>
        </div>
        <UiAction class="registration-start" icon="arrow-right" data-size="lg"
          :href="route('web.workspace', { cabinet: 'register', path: role.id, ...target })">
          <span class="min-w-0 font-semibold">{{ labels[role.action] }}</span>
        </UiAction>
      </section>
      <div v-for="role in roles" :key="role.id" class="registration-summary" :data-role="role.id">
        <h3 class="ui-heading role-label" data-size="sm">{{ labels[role.title] }}</h3>
        <ul role="list" :aria-labelledby="'choose-' + role.id">
          <li v-for="benefit in role.benefits" :key="benefit"><LucideIcon name="confirm" :size="18" /><span>{{ labels[benefit] }}</span></li>
        </ul>
        <div class="registration-requirements">
          <p class="font-semibold text-strong">{{ labels['auth.registration.requirements'] }}</p>
          <p class="mt-2 text-sm text-secondary">{{ labels[role.requirements] }}</p>
        </div>
      </div>
    </div>
    <div class="registration-help">
      <UiSection :title="labels['auth.registration.next']">
        <ol class="space-y-4" role="list">
          <li v-for="(detail,title) in { 'auth.verifyEmail': 'auth.registration.emailStep', 'auth.registration.workspaceTitle': 'auth.registration.workspaceStep' }" :key="title">
            <h3 class="ui-heading" data-size="sm">{{ labels[title] }}</h3>
            <p class="text-sm text-secondary">{{ labels[detail] }}</p>
          </li>
        </ol>
      </UiSection>
      <UiSection :title="labels['auth.registration.faqTitle']">
        <details v-for="topic in ['privacy', 'company', 'marketing']" :key="topic">
          <summary class="flex cursor-pointer items-center gap-2 py-2 font-semibold">
            <LucideIcon name="help-circle" class="shrink-0" />{{ labels['auth.registration.' + topic + 'Question'] }}
          </summary>
          <p class="text-sm text-secondary">{{ labels['auth.registration.' + topic + 'Answer'] }}</p>
        </details>
        <UiAction icon="help-circle" data-variant="secondary" :href="route('web.public.faq', lang)">{{ labels['public.faq.all'] }}</UiAction>
      </UiSection>
    </div>
  </LayoutsPage>
</template>
