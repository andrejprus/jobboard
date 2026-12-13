@props(['navigation', 'labels', 'lang', 'locale', 'languages', 'filters'])

<header class="border-b border-subtle bg-surface">
  <nav class="ui-container public-navigation relative" data-size="page" data-padded="true" aria-label="{{ $labels['navigation.ui.global'] }}">
    <div class="public-navigation-bar flex min-w-0 items-center gap-2 py-2 sm:gap-4 sm:py-3">
      <x-content-link purpose="brand" data-variant="plain" :href="route('web.public.home', $lang, false)"
          class="inline-flex min-h-11 min-w-0 max-w-48 items-center gap-2 text-card-title lg:shrink-0">
        <span class="grid size-9 shrink-0 place-items-center rounded-lg bg-primary text-on-primary">
          <x-lucide-icon :name="$navigation['brand']" :size="24" />
        </span>
        <span class="min-w-0 font-bold text-strong wrap-anywhere">{{ config('app.name') }}</span>
      </x-content-link>
      <div class="ms-auto flex min-w-0 shrink-0 items-center gap-1 sm:shrink sm:gap-2">
        @guest
          <div class="hidden min-w-0 items-center gap-2 sm:flex">
            <x-action icon="login" class="guest-header-action" data-variant="ghost" :href="route('web.workspace', ['cabinet' => 'login', ...$lang], false)">{{ $labels['navigation.login'] }}</x-action>
            <x-action icon="register" class="guest-header-action" :href="route('web.workspace', ['cabinet' => 'register', ...$lang], false)">{{ $labels['navigation.register'] }}</x-action>
          </div>
          <div class="sm:hidden">
            <x-action :icon="$navigation['links']['jobs']['icon']" class="ui-icon-button" data-variant="ghost"
                :aria-label="$labels['navigation.public.jobs']" :href="route('web.public.jobs', $lang, false)" />
          </div>
        @endguest
        <details name="portal-navigation" class="sm:hidden">
          <summary class="ui-button ui-icon-button" data-variant="secondary" aria-label="{{ $labels['navigation.menu.title'] }}">
            <x-lucide-icon name="menu" />
          </summary>
          <div class="absolute inset-x-0 top-full layer-menu grid gap-2 border-y border-subtle bg-surface p-3">
            @foreach ($navigation['links'] as $item)
              <x-action :icon="$item['icon']" data-variant="ghost" :href="route($item['route'], $lang, false)">{{ $labels[$item['labelKey']] }}</x-action>
            @endforeach
            @guest
              <x-action icon="login" data-variant="secondary" :href="route('web.workspace', ['cabinet' => 'login', ...$lang], false)">{{ $labels['navigation.login'] }}</x-action>
              <x-action icon="register" :href="route('web.workspace', ['cabinet' => 'register', ...$lang], false)">{{ $labels['navigation.register'] }}</x-action>
            @endguest
          </div>
        </details>
        @if (count($languages) > 1 && (request()->routeIs('web.discovery.*', 'web.public.*', 'web.jobs.*', 'web.info') || request()->is('login', 'register', 'register/candidate', 'register/employer', 'forgot-password')))
          @php($currentUrl = route(request()->route()->getName(), request()->route()->parameters(), false))
          @php($query = [...$filters, ...request()->only('page'), ...$lang])
          <details name="portal-navigation">
            <summary class="ui-button" data-variant="secondary" aria-label="{{ $labels['navigation.language.label'] }} · {{ strtoupper($locale) }}">
              <x-lucide-icon name="languages" />{{ strtoupper($locale) }}
            </summary>
            <div class="absolute inset-x-0 top-full layer-menu flex flex-wrap gap-2 border-y border-subtle bg-surface p-3">
              @foreach ($languages as $option)
                <x-action icon="languages" :lang="$option['code']" data-variant="secondary"
                    :href="url()->query($currentUrl, [...$query, 'lang' => $option['code']])">{{ $option['native_name'] ?? $option['name'] }}</x-action>
              @endforeach
            </div>
          </details>
        @endif
      </div>
    </div>
    <div class="hidden sm:block">
      <ul class="public-navigation-tabs" role="list">
        @foreach ($navigation['links'] as $item)
          <li class="min-w-0">
            <x-action :icon="$item['icon']" class="public-navigation-link h-full w-full" data-variant="ghost"
                :aria-current="request()->routeIs($item['route']) ? 'page' : null" :href="route($item['route'], $lang, false)">
              <span class="min-w-0 text-secondary wrap-anywhere">{{ $labels[$item['labelKey']] }}</span>
            </x-action>
          </li>
        @endforeach
      </ul>
    </div>
  </nav>
</header>
