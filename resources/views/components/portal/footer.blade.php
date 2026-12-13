@props(['labels', 'lang', 'historyTitle'])

<footer class="ui-container flex flex-wrap gap-2 py-4 text-sm" data-size="page" data-padded="true">
  <x-action icon="help-circle" data-variant="secondary" :href="route('web.info', ['info' => 'help', ...$lang], false)">{{ $labels['navigation.footer.helpCenter'] }}</x-action>
  <x-action icon="download" data-variant="secondary" :href="route('web.public.mobile-app', $lang, false)">{{ $labels['navigation.footer.mobile'] }}</x-action>
  <x-action icon="history" lang="lt" data-variant="secondary" :href="route('web.info', ['info' => 'changelog', ...$lang], false)">{{ $historyTitle }}</x-action>
</footer>
