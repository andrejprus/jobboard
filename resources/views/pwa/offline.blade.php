@php($title = __($snapshot ? 'pwa.snapshot_title' : 'pwa.offline_title'))
<x-layouts.recovery :locale="app()->getLocale()" robots="noindex, nofollow" :title="$title.' · '.config('app.name')" :retry="true">
    <x-recovery.offline :title="$title" :snapshot="$snapshot" :generated-at="$generatedAt" :jobs="$jobs" />
</x-layouts.recovery>
