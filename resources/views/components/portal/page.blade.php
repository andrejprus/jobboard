@props(['page', 'labels', 'lang', 'history'])

<main id="portal-page-content" class="ui-container space-y-5 py-8" data-size="page" data-padded="true" @if ($page['day']) lang="lt" @endif>
    <h1 class="text-page-title">{{ $page['title'] }}</h1>
    @if ($page['intro'])
        <p>{{ $page['intro'] }}</p>
    @endif
    @if ($page['day'])
        <time datetime="{{ $page['day']['date'] }}">{{ $page['day']['date'] }}</time>
        @foreach ($page['day']['sections'] as $section => $changes)
            <x-section :title="$history['sections'][$section]">
                <ul class="space-y-2">
                    @foreach ($changes as $change)
                        <li>{{ $change['text'] }}</li>
                    @endforeach
                </ul>
            </x-section>
        @endforeach
    @elseif (in_array($page['path'], ['help', 'report-content'], true))
        <div class="grid gap-3">
            <x-action class="justify-self-start" icon="help-circle" :href="route('web.public.faq', $lang, false)">{{ $labels['navigation.footer.help'] }}</x-action>
            <p>{{ $labels['public.faq.description'] }}</p>
            <x-action class="justify-self-start" icon="mail" :href="route('web.public.contact', $lang, false)">{{ $labels['navigation.public.contact'] }}</x-action>
            <p>{{ $labels['public.contact.description'] }}</p>
            @if ($page['path'] === 'help')
                <x-action class="justify-self-start" icon="send" :href="route('web.info', ['info' => 'report-content', ...$lang], false)">{{ $labels['navigation.footer.reportContent'] }}</x-action>
                <p>{{ $labels['public.support.reportDescription'] }}</p>
            @endif
        </div>
    @else
        <div class="flex flex-wrap gap-3">
            @if ($page['path'] === 'forgot-password')
                <x-action icon="login" data-variant="secondary" :href="route('web.workspace', ['cabinet' => 'login', ...$lang], false)">{{ $labels['navigation.login'] }}</x-action>
            @elseif ($page['path'] === 'register')
                <x-portal.registration-actions :lang="$lang" :candidate="$labels['auth.findJob']" :employer="$labels['auth.hire']" />
            @else
                <x-action icon="lock" data-variant="secondary" :href="route('web.workspace', ['cabinet' => 'forgot-password', ...$lang], false)">{{ $labels['auth.forgotPassword'] }}</x-action>
                <x-action icon="briefcase" :href="route('web.workspace', ['cabinet' => 'register', ...$lang], false)">{{ $labels['auth.createAnAccount'] }}</x-action>
            @endif
        </div>
        @if (in_array($page['path'], ['register/candidate', 'register/employer'], true))
            <x-action icon="help-circle" data-variant="secondary" :href="route('web.public.faq', $lang, false)">{{ $labels['public.faq.all'] }}</x-action>
        @endif
    @endif
</main>
