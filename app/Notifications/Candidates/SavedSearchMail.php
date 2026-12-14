<?php

namespace App\Notifications\Candidates;

use App\Support\PageAddress;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Only public labels and authenticated navigation may leave the portal. */
final class SavedSearchMail extends Mailable
{
    /** @param array{subject:string, body:string, action:string, settings:string} $labels */
    public function __construct(private readonly array $labels, private readonly ?int $companyId, string $locale)
    {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->labels['subject']);
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.saved-search', with: [
            'labels' => $this->labels,
            'matches' => $this->link($this->companyId ? 'saved-searches' : 'saved-searches/matches'),
            'preferences' => $this->link('settings').'#notification-settings',
        ]);
    }

    private function link(string $path): string
    {
        return rtrim((string) config('app.frontend_url'), '/').PageAddress::encode(route('web.workspace', [
            'cabinet' => $this->companyId ? 'employer' : 'candidate',
            'path' => $path,
            'company_id' => $this->companyId,
        ], absolute: false));
    }
}
