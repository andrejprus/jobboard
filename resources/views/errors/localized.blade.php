<x-layouts.recovery :locale="$locale" :robots="$robots" :title="$title" :retry="$retry" :status="$status">
    <x-recovery.error :details="compact('status', 'locale', 'title', 'message', 'retry', 'signIn')" />
</x-layouts.recovery>
