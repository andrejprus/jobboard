<?php

namespace App\Notifications\Applications;

use App\Models\Applications\Application;
use App\Services\CandidateProfiles\CandidateVisibility;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class JobAppliedMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * Create a new message instance.
     */
    public function __construct(public Application $application)
    {
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'New Job Application: '.$this->application->job->title,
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
        $emailAllowed = ($candidate->settings?->data['show_contact_to_employers'] ?? false)
            && CandidateVisibility::allows($candidate, $company);

        return new Content(
            markdown: 'emails.job-applied',
            with: [
                'dashboardUrl' => rtrim((string) config('app.frontend_url'), '/').'/employer/applications/'.$application->id.'?company_id='.$company->id,
                'candidateEmail' => $emailAllowed ? $candidate->email : null,
            ],
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
