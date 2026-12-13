@props(['roles', 'labels', 'lang'])

<main id="portal-page-content" class="ui-container registration-overview py-8" data-size="page" data-padded="true">
  <header class="registration-intro">
    <div>
      <div class="flex items-center gap-3">
        <span class="auth-panel-icon"><x-lucide-icon name="register" :size="24" /></span>
        <h1 class="ui-heading min-w-0 text-balance" data-size="xl">{{ $labels['auth.registerTitle'] }}</h1>
      </div>
      <p class="mt-2 text-secondary">{{ $labels['auth.registration.intro'] }}</p>
    </div>
    <div class="registration-signin">
      <span>{{ $labels['auth.alreadyRegistered'] }}</span>
      <x-action icon="login" data-variant="secondary" :href="route('web.workspace', ['cabinet' => 'login', ...$lang], false)">{{ $labels['auth.signIn'] }}</x-action>
    </div>
  </header>
  <div class="registration-choices">
    @foreach ($roles as $role)
      <section class="registration-option" data-role="{{ $role['id'] }}" aria-labelledby="choose-{{ $role['id'] }}">
        <div class="registration-pitch">
          <div class="min-w-0">
            <h2 class="ui-heading" id="choose-{{ $role['id'] }}">{{ $labels[$role['title']] }}</h2>
            <p class="mt-2 text-secondary">{{ $labels[$role['detail']] }}</p>
          </div>
          <div class="registration-art" aria-hidden="true">
            <span class="role-sheet"><x-lucide-icon :name="$role['id'] === 'candidate' ? 'profile' : 'building'" /></span>
            <span class="role-emblem"><x-lucide-icon :name="$role['id'] === 'candidate' ? 'search' : 'candidates'" /></span>
          </div>
        </div>
        <x-action class="registration-start" icon="arrow-right" data-size="lg"
            :href="route('web.workspace', ['cabinet' => 'register', 'path' => $role['id'], ...$lang], false)">
          <span class="min-w-0 font-semibold">{{ $labels[$role['action']] }}</span>
        </x-action>
      </section>
    @endforeach
    @foreach ($roles as $role)
      <div class="registration-summary" data-role="{{ $role['id'] }}">
        <h3 class="ui-heading role-label" data-size="sm">{{ $labels[$role['title']] }}</h3>
        <ul role="list" aria-labelledby="choose-{{ $role['id'] }}">
          @foreach ($role['benefits'] as $benefit)
            <li><x-lucide-icon name="confirm" :size="18" /><span>{{ $labels[$benefit] }}</span></li>
          @endforeach
        </ul>
        <div class="registration-requirements">
          <p class="font-semibold text-strong">{{ $labels['auth.registration.requirements'] }}</p>
          <p>{{ $labels[$role['requirements']] }}</p>
        </div>
      </div>
    @endforeach
  </div>
  <div class="registration-help">
    <x-section :title="$labels['auth.registration.next']">
      <ol class="space-y-4" role="list">
        @foreach (['auth.verifyEmail' => 'auth.registration.emailStep', 'auth.registration.workspaceTitle' => 'auth.registration.workspaceStep'] as $title => $detail)
          <li>
            <h3 class="ui-heading" data-size="sm">{{ $labels[$title] }}</h3>
            <p class="text-sm text-secondary">{{ $labels[$detail] }}</p>
          </li>
        @endforeach
      </ol>
    </x-section>
    <x-section :title="$labels['auth.registration.faqTitle']">
      @foreach (['privacy', 'company', 'marketing'] as $topic)
        <details>
          <summary class="flex cursor-pointer items-center gap-2 py-2 font-semibold">
            <x-lucide-icon name="help-circle" class="shrink-0" />{{ $labels['auth.registration.'.$topic.'Question'] }}
          </summary>
          <p class="text-sm text-secondary">{{ $labels['auth.registration.'.$topic.'Answer'] }}</p>
        </details>
      @endforeach
      <x-action icon="help-circle" data-variant="secondary" :href="route('web.public.faq', array_diff_key($lang, ['redirect' => true]), false)">{{ $labels['public.faq.all'] }}</x-action>
    </x-section>
  </div>
</main>
