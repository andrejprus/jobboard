<x-mail-message :copyright="$mailStrings['copyright']" :sign-off="$mailStrings['signOff']">
# {{ $mailStrings['title'] }}

{{ $mailStrings['greeting'] }}

<x-mail.position :message="$mailStrings['position']" :title="$application->job->title" />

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
</x-mail-message>
