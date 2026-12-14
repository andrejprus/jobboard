<?php

namespace App\Notifications\Applications;

use App\Models\Applications\Application;
use App\Services\Localization\ManagedLanguage;
use App\Services\Settings\CandidateVisibility;
use App\Support\PageAddress;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class JobAppliedMail extends Mailable
{
    use Queueable, SerializesModels;

    private array $localizedStrings = [];

    /**
     * Create a new message instance.
     */
    public function __construct(public Application $application)
    {
        $this->locale($application->job->company->user->preferred_locale ?? app()->getLocale());
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->localizedStrings()['subject'],
        );
    }

    /**
     * Link directly to the employer's authorized application detail.
     */
    public function content(): Content
    {
        $application = $this->application;
        $candidate = $application->user;
        $company = $application->job->company;
        $email = CandidateVisibility::allows($candidate, $company, 'email')
            ? (($candidate->careerProfile()->value('data') ?? [])['contact_email'] ?? $candidate->email)
            : null;
        $this->with('mailStrings', $this->localizedStrings());

        return new Content(
            markdown: 'emails.job-applied',
            with: [
                'dashboardUrl' => rtrim((string) config('app.frontend_url'), '/').PageAddress::encode(route('web.workspace', [
                    'cabinet' => 'employer', 'path' => 'applications/'.$application->id, 'company_id' => $company->id,
                ], absolute: false)),
                'candidateEmail' => $email,
            ],
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return [];
    }

    private function localizedStrings(): array
    {
        $locale = $this->locale ?? app()->getLocale();
        if (isset($this->localizedStrings[$locale])) {
            return $this->localizedStrings[$locale];
        }

        $translator = app(ManagedLanguage::class)->translatorFor($locale);

        return $this->localizedStrings[$locale] = [
            'subject' => $translator->get('notifications.application.subject', ['position' => $this->application->job->title]),
            'title' => $translator->get('notifications.application.title'),
            'greeting' => $translator->get('notifications.application.greeting', ['name' => $this->application->job->company->user->name]),
            'position' => $translator->get('notifications.application.position', ['position' => ':position']),
            'details' => $translator->get('notifications.application.details'),
            'name' => $translator->get('notifications.application.name'),
            'email' => $translator->get('notifications.application.email'),
            'coverLetter' => $translator->get('notifications.application.cover_letter'),
            'noCoverLetter' => $translator->get('notifications.application.no_cover_letter'),
            'openInDashboard' => $translator->get('notifications.application.open_in_dashboard'),
            'action' => $translator->get('notifications.application.action'),
            'signOff' => $translator->get('notifications.application.sign_off'),
            'copyright' => $translator->get('runtime.mail.copyright', ['year' => now()->year, 'application' => config('app.name')]),
        ];
    }
}
