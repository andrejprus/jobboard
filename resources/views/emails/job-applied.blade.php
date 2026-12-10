<x-mail-message :copyright="$mailStrings['copyright']">
# {{ $mailStrings['title'] }}

{{ $mailStrings['greeting'] }}

<p>{!! str_replace(':position', '<strong>'.e($application->job->title).'</strong>', e($mailStrings['position'])) !!}</p>

**{{ $mailStrings['details'] }}**

- **{{ $mailStrings['name'] }}** {{ $application->user->name }}
@if ($candidateEmail)
- **{{ $mailStrings['email'] }}** {{ $candidateEmail }}
@endif

**{{ $mailStrings['coverLetter'] }}**

{{ $application->cover_letter ?? $mailStrings['noCoverLetter'] }}

{{ $mailStrings['openInDashboard'] }}

<x-mail::button :url="$dashboardUrl">
{{ $mailStrings['action'] }}
</x-mail::button>

{{ $mailStrings['signOff'] }}<br>
{{ config('app.name') }}
</x-mail-message>
