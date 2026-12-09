<x-mail::message>
# New Job Application Received

Hello {{ $application->job->company->user->name }},

You have received a new application for the position of **{{ $application->job->title }}**.

**Applicant Details:**

- **Name:** {{ $application->user->name }}
@if ($candidateEmail)
- **Email:** {{ $candidateEmail }}
@endif

**Cover Letter:**

{{ $application->cover_letter ?? 'No cover letter provided.' }}

You can view the full application and resume in your dashboard.

<x-mail::button :url="$dashboardUrl">
View Application
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}
</x-mail::message>
