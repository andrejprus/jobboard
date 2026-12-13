@props(['lang', 'candidate', 'employer'])

<x-action icon="briefcase" :href="route('web.workspace', ['cabinet' => 'register', 'path' => 'candidate', ...$lang], false)">{{ $candidate }}</x-action>
<x-action icon="building" :href="route('web.workspace', ['cabinet' => 'register', 'path' => 'employer', ...$lang], false)">{{ $employer }}</x-action>
