<?php

namespace Tests\Feature\Content;

use App\Actions\ContentManagement\DeliverContactMail;
use App\Enums\ContentManagement\ContactMessageCategory;
use App\Models\ContentManagement\ContactMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

final class ContactMailTest extends TestCase
{
    use RefreshDatabase;

    private const PATH = '/api/v1/public/contact';

    private const CONTACT = ['name' => 'Fixture Sender', 'email' => 'sender@example.test',
        'message' => "A request\n<script>private</script>"];

    private ArrayTransport $outbox;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.contact_to' => 'team@example.test', 'mail.contact_mailer' => 'array']);
        $transport = Mail::mailer('array')->getSymfonyTransport();
        self::assertInstanceOf(ArrayTransport::class, $transport);
        $this->outbox = $transport;
    }

    public static function topics(): iterable
    {
        foreach (ContactMessageCategory::cases() as $category) {
            yield $category->value => [$category->value];
        }
    }

    #[DataProvider('topics')]
    public function test_both_contact_forms_deliver_only_to_the_team(string $topic): void
    {
        $this->postJson(self::PATH, self::CONTACT + [
            'category' => $topic, 'subject' => 'Help & advice', 'privacy_accepted' => true, 'form_version' => 2,
            'to' => 'other@example.test', 'bcc' => 'other@example.test',
        ], ['Accept-Language' => 'lt'])->assertCreated()->assertExactJson(['data' => ['received' => true]]);
        $contact = ContactMessage::query()->sole();
        self::assertSame(1, $contact->mail_attempts);
        self::assertNotNull($contact->mail_delivered_at);
        self::assertNull($contact->mail_next_attempt_at);
        self::assertNotSame(self::CONTACT['message'], $contact->getRawOriginal('message'));
        self::assertCount(1, $this->outbox->messages());
        $mail = $this->outbox->messages()->sole()->getOriginalMessage();
        self::assertInstanceOf(Email::class, $mail);
        self::assertCount(1, $mail->getTo());
        self::assertSame('team@example.test', $mail->getTo()[0]->getAddress());
        self::assertSame('sender@example.test', $mail->getReplyTo()[0]->getAddress());
        self::assertNotSame('sender@example.test', $mail->getFrom()[0]->getAddress());
        self::assertSame([], [...$mail->getCc(), ...$mail->getBcc()]);
        self::assertStringContainsString(__('enums.contact_message_category.'.$topic.'.label', [], $contact->mail_locale), (string) $mail->getSubject());
        self::assertStringContainsString('Help &amp; advice', (string) $mail->getHtmlBody());
        self::assertStringContainsString('&lt;script&gt;', (string) $mail->getHtmlBody());
        self::assertStringNotContainsString('<script>', (string) $mail->getHtmlBody());
        self::assertStringContainsString('Fixture Sender', (string) $mail->getTextBody());
        self::assertStringContainsString('A request', (string) $mail->getTextBody());
        app(DeliverContactMail::class)->handle($contact->id);
        self::assertCount(1, $this->outbox->messages());
    }

    public function test_retry_only_sends_due_new_messages_once_including_an_older_client_submission(): void
    {
        config(['mail.contact_to' => null]);
        $this->postJson(self::PATH, self::CONTACT)->assertCreated();
        $old = ContactMessage::query()->sole();
        config(['mail.contact_to' => 'team@example.test', 'mail.contact_mailer' => 'unavailable',
            'mail.mailers.unavailable' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 1]]);
        $this->postJson(self::PATH, self::CONTACT)->assertCreated();
        $pending = ContactMessage::query()->whereKeyNot($old->id)->sole();
        self::assertNull($pending->mail_delivered_at);
        self::assertTrue($pending->mail_next_attempt_at?->isFuture());
        config(['mail.contact_mailer' => 'array']);
        $this->artisan('jobboard:contact:retry')->assertSuccessful();
        self::assertCount(0, $this->outbox->messages());
        $this->travel(6)->minutes();
        $this->artisan('jobboard:contact:retry')->assertSuccessful();
        $this->artisan('jobboard:contact:retry')->assertSuccessful();
        self::assertCount(1, $this->outbox->messages());
        self::assertSame(2, $pending->refresh()->mail_attempts);
        self::assertNotNull($pending->mail_delivered_at);
        self::assertNull($old->refresh()->mail_delivered_at);
        self::assertSame(0, $old->mail_attempts);
    }

    public function test_invalid_forms_and_an_untrusted_recipient_cannot_send_mail(): void
    {
        $this->postJson(self::PATH, ['email' => "a@example.test\r\nBcc: other@example.test"] + self::CONTACT)->assertUnprocessable();
        $this->postJson(self::PATH, self::CONTACT + ['contact_website' => 'https://example.test'])->assertUnprocessable();
        $this->assertDatabaseCount(ContactMessage::class, 0);
        config(['mail.contact_to' => 'first@example.test,second@example.test']);
        $this->postJson(self::PATH, self::CONTACT)->assertCreated();
        self::assertNull(ContactMessage::query()->sole()->mail_delivered_at);
        self::assertCount(0, $this->outbox->messages());
    }
}
