<script setup>
defineProps(['navigation', 'labels', 'lang', 'locale', 'languages', 'filters']);
</script>

<template>
  <header class="border-b border-subtle bg-surface">
    <nav class="ui-container public-navigation relative" data-size="page" data-padded="true" :aria-label="labels['navigation.ui.global']">
      <div class="public-navigation-bar flex min-w-0 items-center gap-2 py-2 sm:gap-4 sm:py-3">
        <UiContentLink purpose="brand" data-variant="plain" :href="route('web.public.home', lang)"
          class="inline-flex min-h-11 min-w-0 max-w-48 items-center gap-2 text-card-title lg:shrink-0">
          <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-primary text-on-primary">
            <LucideIcon :name="navigation.brand" :size="24" />
          </span>
          <span class="min-w-0 font-bold text-strong wrap-anywhere">{{ appName() }}</span>
        </UiContentLink>
        <div class="ms-auto flex min-w-0 shrink-0 items-center gap-1 sm:shrink sm:gap-2">
          <template v-if="guest()">
            <div class="hidden min-w-0 items-center gap-2 sm:flex">
              <PortalGuestActions :lang="lang" :labels="labels" />
            </div>
            <div class="sm:hidden">
              <UiAction :icon="navigation.links.jobs.icon" class="ui-icon-button" data-variant="ghost"
                :aria-label="labels['navigation.public.jobs']" :href="route('web.public.jobs', lang)" />
            </div>
          </template>
          <details name="portal-navigation" class="sm:hidden">
            <summary class="ui-button ui-icon-button" data-variant="secondary" :aria-label="labels['navigation.menu.title']">
              <LucideIcon name="menu" />
            </summary>
            <div class="absolute inset-x-0 top-full layer-menu grid gap-2 border-y border-subtle bg-surface p-3">
              <UiAction v-for="item in navigation.links" :key="item.route" :icon="item.icon" data-variant="ghost"
                :href="route(item.route, lang)">{{ labels[item.labelKey] }}</UiAction>
              <PortalGuestActions v-if="guest()" :lang="lang" :labels="labels" :mobile="true" />
            </div>
          </details>
          <details v-if="count(languages) > 1 && languageMenu()" name="portal-navigation">
            <summary class="ui-button" data-variant="secondary" :aria-label="labels['navigation.language.label'] + ' · ' + languageName(languages, locale)">
              <LucideIcon name="languages" />{{ languageName(languages, locale) }}
            </summary>
            <div class="absolute inset-x-0 top-full layer-menu flex flex-wrap gap-2 border-y border-subtle bg-surface p-3">
              <UiAction v-for="option in languages" :key="option.code" icon="languages" :lang="option.code" data-variant="secondary"
                :href="languageUrl(filters, option.code)">{{ option.native_name ?? option.name }}</UiAction>
            </div>
          </details>
        </div>
      </div>
      <div class="hidden sm:block">
        <ul class="public-navigation-tabs" role="list">
          <li v-for="item in navigation.links" :key="item.route" class="min-w-0">
            <UiAction :icon="item.icon" class="public-navigation-link h-full w-full" data-variant="ghost"
              :aria-current="routeIs(item.route) ? 'page' : null" :href="route(item.route, lang)">
              <span class="min-w-0 text-secondary wrap-anywhere">{{ labels[item.labelKey] }}</span>
            </UiAction>
          </li>
        </ul>
      </div>
    </nav>
  </header>
</template>
