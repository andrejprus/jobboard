<?php

namespace App\Notifications\ContentManagement;

use App\Enums\ContentManagement\ContactMessageCategory;
use App\Models\ContentManagement\ContactMessage;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class ContactMail extends Mailable
{
    private array $labels;

    public function __construct(private readonly ContactMessage $contact)
    {
        $locale = $contact->mail_locale ?? app()->getLocale();
        $this->locale($locale);
        $translator = app(ManagedLanguage::class)->translatorFor($locale);
        $category = ($contact->category ?? ContactMessageCategory::General)->value;
        $this->labels = [
            'title' => $translator->get('notifications.contact.title'),
            'category' => $translator->get('enums.contact_message_category.'.$category.'.label'),
            'name' => $translator->get('notifications.application.name'),
            'email' => $translator->get('notifications.application.email'),
            'message' => $translator->get('notifications.contact.message'),
            'copyright' => $translator->get('runtime.mail.copyright', ['year' => now()->year, 'application' => config('app.name')]),
        ];
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->contact->email)],
            subject: $this->labels['title'].' #'.$this->contact->id.' · '.$this->labels['category'],
        );
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.contact-message', with: [
            'contact' => $this->contact, 'labels' => $this->labels,
        ]);
    }
}
