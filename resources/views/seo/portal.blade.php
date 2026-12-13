<main id="portal-page-content" class="ui-container space-y-5 py-8" data-size="page" data-padded="true" @if ($portalPage['day']) lang="lt" @endif>
    <h1 class="text-page-title">{{ $portalPage['title'] }}</h1>
    @if ($portalPage['intro'])
        <p>{{ $portalPage['intro'] }}</p>
    @endif
    @if ($portalPage['day'])
        <time datetime="{{ $portalPage['day']['date'] }}">{{ $portalPage['day']['date'] }}</time>
        @foreach ($portalPage['day']['sections'] as $section => $changes)
            <section class="ui-section-flow">
                <h2 class="text-section-heading">{{ $historyLabels['sections'][$section] }}</h2>
                <ul class="space-y-2">
                    @foreach ($changes as $change)
                        <li>{{ $change['text'] }}</li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    @elseif (in_array($portalPage['path'], ['help', 'report-content'], true))
        <div class="grid gap-3">
            <x-action class="justify-self-start" icon="help-circle" :href="route('web.public.faq', $portalLang, false)">{{ $portalLabels['navigation.footer.help'] }}</x-action>
            <p>{{ $portalLabels['public.faq.description'] }}</p>
            <x-action class="justify-self-start" icon="mail" :href="route('web.public.contact', $portalLang, false)">{{ $portalLabels['navigation.public.contact'] }}</x-action>
            <p>{{ $portalLabels['public.contact.description'] }}</p>
            @if ($portalPage['path'] === 'help')
                <x-action class="justify-self-start" icon="send" :href="route('web.info', ['info' => 'report-content', ...$portalLang], false)">{{ $portalLabels['navigation.footer.reportContent'] }}</x-action>
                <p>{{ $portalLabels['public.support.reportDescription'] }}</p>
            @endif
        </div>
    @else
        <div class="flex flex-wrap gap-3">
            @if ($portalPage['path'] === 'register')
                @foreach (['candidate' => ['briefcase', 'auth.findJob'], 'employer' => ['building', 'auth.hire']] as $role => [$icon, $label])
                    <x-action :icon="$icon" :href="route('web.workspace', ['cabinet' => 'register', 'path' => $role, ...$portalLang], false)">{{ $portalLabels[$label] }}</x-action>
                @endforeach
            @else
                <x-action icon="lock" data-variant="secondary" :href="route('web.workspace', ['cabinet' => 'forgot-password', ...$portalLang], false)">{{ $portalLabels['auth.forgotPassword'] }}</x-action>
                <x-action icon="briefcase" :href="route('web.workspace', ['cabinet' => 'register', ...$portalLang], false)">{{ $portalLabels['auth.createAnAccount'] }}</x-action>
            @endif
        </div>
    @endif
</main>
