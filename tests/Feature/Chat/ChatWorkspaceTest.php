<?php

namespace Tests\Feature\Chat;

use App\Enums\Identity\DeviceTokenAbility;
use App\Models\Applications\Application;
use App\Models\CompanyTeams\CompanyMember;
use App\Models\Jobs\JobListing;
use App\Models\Messaging\Conversation;
use App\Models\Messaging\Message;
use App\Models\Messaging\MessageAttachment;
use App\Models\Moderation\Report;
use App\Services\Reports\ReportFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use ZipArchive;

class ChatWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private const CANDIDATE = '/api/v1/candidate/messages';

    private const EMPLOYER = '/api/v1/employer/messages';

    public function test_history_and_polling_return_ordered_snapshots_with_real_unread_counts(): void
    {
        $conversation = Conversation::factory()->create();
        $messages = Message::factory()->for($conversation)->createMany([
            ['sender_id' => $conversation->employer_id, 'content' => 'First'],
            ['sender_id' => $conversation->seeker_id, 'content' => 'Second'],
            ['sender_id' => $conversation->employer_id, 'content' => 'Third'],
        ]);
        Sanctum::actingAs($conversation->seeker);

        $this->getJson(self::CANDIDATE.'?search='.urlencode($conversation->employer->name))
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.unread_count', 2)
            ->assertJsonPath('0.messages.0.content', 'Third');
        $this->getJson(self::CANDIDATE.'?search=not-a-matching-conversation')->assertExactJson([]);
        $url = self::CANDIDATE.'/'.$conversation->id.'/history';

        $this->getJson($url.'?limit=2')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.content', 'Second')->assertJsonPath('data.1.content', 'Third')
            ->assertJsonPath('meta.older_before', $messages[1]->id)
            ->assertJsonPath('meta.first_unread_id', $messages[2]->id)
            ->assertJsonPath('context.contact.id', $conversation->employer_id);
        $this->getJson(self::CANDIDATE)->assertJsonPath('0.unread_count', 0);
        $this->getJson($url.'?before='.$messages[1]->id)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.content', 'First')->assertJsonPath('meta.older_before', null)
            ->assertJsonPath('meta.first_unread_id', null);
        $this->getJson($url.'?before='.$messages[1]->id.'&after='.$messages[0]->id)->assertUnprocessable();
        $this->assertNull($messages[1]->fresh()->read_at);

        $new = Message::factory()->for($conversation)->create(['sender_id' => $conversation->employer_id, 'content' => 'New incoming message']);
        $this->getJson(self::CANDIDATE)->assertJsonPath('0.unread_count', 1);
        $this->getJson($url.'?after='.$messages[2]->id)->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $new->id)->assertJsonPath('meta.older_before', null)
            ->assertJsonPath('meta.first_unread_id', $new->id);
        $this->getJson($url.'?after='.$new->id)->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.has_more_after', false);
        $this->getJson(self::CANDIDATE)->assertJsonPath('0.unread_count', 0);
    }

    public function test_attachment_only_messages_can_be_retried_without_duplication_and_are_private(): void
    {
        Storage::fake('local');
        $conversation = Conversation::factory()->create();
        Sanctum::actingAs($conversation->seeker);
        $url = self::CANDIDATE.'/'.$conversation->id;
        $file = UploadedFile::fake()->image('Diagram.png', 10, 10);
        $payload = ['client_nonce' => 'shipment-unique-01', 'attachments' => [$file]];
        $first = $this->post($url, $payload, ['Accept' => 'application/json'])->assertCreated();
        $messageId = $first->json('id');
        $download = $first->json('attachments.0.download_url');
        $preview = $first->json('attachments.0.preview_url');
        $first->assertJsonPath('content', '')->assertJsonPath('attachments.0.mime', 'image/png')
            ->assertJsonMissingPath('attachments.0.storage_path')->assertJsonMissingPath('client_nonce');

        $this->post($url, $payload, ['Accept' => 'application/json'])->assertOk()->assertJsonPath('id', $messageId);
        $this->postJson($url, ['body' => 'Changed payload', 'client_nonce' => 'shipment-unique-01'])->assertConflict();
        $this->assertDatabaseCount(Message::class, 1);
        $this->assertDatabaseCount(MessageAttachment::class, 1);
        $this->assertCount(1, Storage::disk('local')->allFiles('chat-attachments'));
        $this->get($download)->assertDownload('Diagram.png')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get($preview)->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        Sanctum::actingAs($this->seeker());
        $this->get($download)->assertForbidden();
        $this->get($preview)->assertForbidden();
        $this->getJson($url.'/history')->assertForbidden();
    }

    public function test_attachment_navigation_also_accepts_a_scoped_device_token(): void
    {
        Storage::fake('local');
        $conversation = Conversation::factory()->create();
        $message = Message::factory()->for($conversation)->create(['sender_id' => $conversation->employer_id]);
        $file = MessageAttachment::factory()->for($message)->create(['mime' => 'image/png']);
        Storage::disk('local')->put($file->storage_path, UploadedFile::fake()->image('test.png')->getContent());
        $path = self::CANDIDATE."/{$conversation->id}/attachments/{$file->id}/preview";

        $user = $conversation->seeker;
        $token = $user->createToken('test-device', [DeviceTokenAbility::CandidateRead->value])->plainTextToken;
        $this->withToken($token)->get($path)->assertOk()
            ->assertHeader('Content-Type', 'image/png')->assertHeader('Cross-Origin-Resource-Policy', 'same-origin');
    }

    public function test_company_search_and_candidate_context_respect_conversation_access_and_profile_visibility(): void
    {
        $owner = $this->employer();
        $seeker = $this->seeker();
        $other = $this->seeker();
        $owner->company->update(['name' => 'Northwind Talent']);
        $conversation = Conversation::factory()->create([
            'employer_id' => $owner->id, 'company_id' => $owner->company->id, 'seeker_id' => $seeker->id,
        ]);
        Conversation::factory()->create([
            'employer_id' => $owner->id, 'company_id' => $owner->company->id, 'seeker_id' => $other->id,
        ]);
        Sanctum::actingAs($seeker);
        $this->getJson(self::CANDIDATE.'?search=Northwind')->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.id', $conversation->id);
        $this->getJson(self::CANDIDATE.'/'.$conversation->id.'/history')->assertOk()
            ->assertJsonPath('context.candidate', null);

        Sanctum::actingAs($owner);
        $url = self::EMPLOYER.'/'.$conversation->id.'/history';
        $this->getJson($url)->assertOk()
            ->assertJsonPath('context.candidate.id', $seeker->id)
            ->assertJsonMissingPath('context.candidate.email')
            ->assertJsonMissingPath('context.candidate.phone');

        $seeker->settings()->updateOrCreate([], ['data' => ['profile_visibility' => false]]);
        $this->getJson($url)->assertOk()->assertJsonPath('context.candidate', null)
            ->assertJsonPath('context.contact.id', $seeker->id);
    }

    public function test_message_length_counts_unicode_characters_instead_of_bytes(): void
    {
        $conversation = Conversation::factory()->create();
        Sanctum::actingAs($conversation->seeker);
        $url = self::CANDIDATE.'/'.$conversation->id;
        $body = str_repeat('🙂', 10000);

        $this->postJson($url, ['body' => $body])->assertCreated()->assertJsonPath('content', $body);
        $this->postJson($url, ['body' => $body.'🙂'])->assertUnprocessable()->assertJsonValidationErrors('body');
    }

    public function test_true_bytes_are_checked_and_failed_uploads_leave_no_files_or_messages(): void
    {
        Storage::fake('local');
        $conversation = Conversation::factory()->create();
        Sanctum::actingAs($conversation->seeker);
        $url = self::CANDIDATE.'/'.$conversation->id;
        $png = UploadedFile::fake()->image('sample.png', 4, 4);
        $malformed = UploadedFile::fake()->createWithContent('appended.png', file_get_contents($png->path()).'trailing-data');

        $this->post($url, ['attachments' => [$malformed]], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('attachments.0');
        $this->post($url, ['attachments' => [UploadedFile::fake()->createWithContent('unsafe.pdf', "%PDF-1.7\nFake PDF")]], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('attachments.0');
        $this->post($url, ['attachments' => [$png, $png, $png, $png, $png, $png]], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('attachments');
        $this->post($url, ['attachments' => [UploadedFile::fake()->createWithContent('program.exe', 'Unsupported file')]], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('attachments.0');
        $this->post($url, ['attachments' => [$png->size(10241)]], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors('attachments.0');
        $this->postJson($url, ['body' => str_repeat('a', 10001)])->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->postJson($url, ['body' => '   '])->assertUnprocessable()->assertJsonValidationErrors('body');
        $this->assertDatabaseCount(Message::class, 0);
        $this->assertDatabaseCount(MessageAttachment::class, 0);
        $this->assertSame([], Storage::disk('local')->allFiles('chat-attachments'));
    }

    public function test_all_five_real_file_formats_are_stored_with_canonical_types(): void
    {
        Storage::fake('local');
        $conversation = Conversation::factory()->create();
        Sanctum::actingAs($conversation->seeker);
        $url = self::CANDIDATE.'/'.$conversation->id;
        $docx = tempnam(sys_get_temp_dir(), 'jobboard-chat-docx-');
        try {
            $archive = new ZipArchive;
            $this->assertTrue($archive->open($docx, ZipArchive::OVERWRITE));
            $archive->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
            $archive->addFromString('word/document.xml', '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Agenda</w:t></w:r></w:p></w:body></w:document>');
            $archive->close();

            $response = $this->post($url, ['body' => 'Interview notes', 'attachments' => [
                UploadedFile::fake()->createWithContent('Agenda.pdf', ReportFile::pdf([['First item']])),
                UploadedFile::fake()->createWithContent('Agenda.docx', file_get_contents($docx)),
                UploadedFile::fake()->image('Diagram.jpeg'),
                UploadedFile::fake()->image('Chart.png'),
                UploadedFile::fake()->image('Snapshot.webp'),
            ]], ['Accept' => 'application/json'])->assertCreated()->assertJsonCount(5, 'attachments');
            $this->assertSame([
                'application/pdf', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'image/jpeg', 'image/png', 'image/webp',
            ], array_column($response->json('attachments'), 'mime'));
            $this->assertSame(['Agenda.pdf', 'Agenda.docx', 'Diagram.jpeg', 'Chart.png', 'Snapshot.webp'], array_column($response->json('attachments'), 'name'));
            $this->assertCount(5, Storage::disk('local')->allFiles('chat-attachments'));
        } finally {
            unlink($docx);
        }
    }

    public function test_revoked_vacancy_assignment_hides_the_thread_from_the_recruiter(): void
    {
        $owner = $this->employer();
        $staff = $this->employerWithoutCompany();
        $job = JobListing::factory()->for($owner->company)->create();
        $membership = CompanyMember::create([
            'company_id' => $owner->company->id, 'user_id' => $staff->id, 'role' => 'recruiter',
            'active' => true, 'joined_at' => now(), 'permissions' => [],
        ]);
        $membership->jobs()->attach($job);
        $thread = Conversation::factory()->for($job, 'jobListing')->create([
            'employer_id' => $staff->id, 'company_id' => $owner->company->id, 'company_bound' => true,
        ]);
        Sanctum::actingAs($staff);
        $this->getJson(self::EMPLOYER.'?company_id='.$owner->company->id)->assertOk()->assertJsonCount(1);
        $this->getJson(self::EMPLOYER.'/'.$thread->id.'/history')->assertOk();
        $membership->jobs()->detach($job);

        $this->getJson(self::EMPLOYER.'?company_id='.$owner->company->id)->assertExactJson([]);
        $this->getJson(self::EMPLOYER.'/'.$thread->id.'/history')->assertForbidden();
        $this->postJson(self::EMPLOYER.'/'.$thread->id, ['body' => 'No access'])->assertForbidden();
    }

    public function test_blocking_prevents_existing_sends_and_starting_new_threads_with_the_same_contact(): void
    {
        $owner = $this->employer();
        $seeker = $this->seeker();
        $conversation = Conversation::factory()->create(['employer_id' => $owner->id, 'seeker_id' => $seeker->id, 'company_id' => $owner->company->id, 'company_bound' => true]);
        $job = JobListing::factory()->for($owner->company)->create();
        Sanctum::actingAs($seeker);
        $this->putJson(self::CANDIDATE.'/'.$conversation->id.'/block', ['blocked' => true])->assertOk()
            ->assertJsonPath('data.blocked_by_me', true)->assertJsonPath('data.sending_allowed', false);
        $this->postJson(self::CANDIDATE.'/'.$conversation->id, ['body' => 'Blocked'])->assertForbidden();

        Sanctum::actingAs($owner);
        $this->getJson(self::EMPLOYER.'/'.$conversation->id.'/history')->assertOk()
            ->assertJsonPath('context.blocked_by_me', false)->assertJsonPath('context.sending_allowed', false);
        $this->postJson(self::EMPLOYER.'/'.$conversation->id, ['body' => 'Blocked'])->assertForbidden();
        $this->postJson('/api/conversations/'.$conversation->id.'/messages', ['content' => 'Legacy retry'])->assertForbidden();
        $this->postJson(self::EMPLOYER, ['seeker_id' => $seeker->id, 'job_listing_id' => $job->id, 'message' => 'Different thread'])->assertForbidden();
        $this->assertDatabaseCount(Message::class, 0);

        Sanctum::actingAs($seeker);
        $this->putJson(self::CANDIDATE.'/'.$conversation->id.'/block', ['blocked' => false])->assertOk()->assertJsonPath('data.sending_allowed', true);
        $this->postJson(self::CANDIDATE.'/'.$conversation->id, ['body' => 'Open again', 'client_nonce' => 'open-again'])->assertCreated();
    }

    public function test_context_and_complaints_are_scoped_to_the_conversation_both_accounts_actually_share(): void
    {
        $owner = $this->employer();
        $other = $this->employer();
        $seeker = $this->seeker();
        $job = JobListing::factory()->published()->for($owner->company)->create();
        $application = Application::factory()->for($job, 'job')->for($seeker)->create();
        $conversation = Conversation::factory()->for($job, 'jobListing')->create(['employer_id' => $owner->id, 'company_id' => $owner->company->id, 'company_bound' => true, 'seeker_id' => $seeker->id]);
        $message = Message::factory()->for($conversation)->create(['sender_id' => $owner->id, 'content' => 'Test report text']);
        $otherMessage = Message::factory()->create();

        Sanctum::actingAs($owner);
        $url = self::EMPLOYER.'/'.$conversation->id.'/history';
        $this->getJson($url)->assertOk()->assertJsonPath('context.job.id', $job->id)
            ->assertJsonPath('context.job.is_public', true)
            ->assertJsonPath('context.application.id', $application->id)
            ->assertJsonMissingPath('context.application.resume_path');
        $this->getJson($url.'?company_id='.$other->company->id)->assertForbidden();
        $job->forceFill(['archived_at' => now()])->save();
        $this->getJson($url)->assertOk()->assertJsonPath('context.job.is_public', false);

        Sanctum::actingAs($seeker);
        $reportUrl = self::CANDIDATE.'/'.$conversation->id.'/reports';
        $this->postJson($reportUrl, ['message_id' => $otherMessage->id, 'reason' => 'spam'])->assertNotFound();
        $this->postJson($reportUrl, ['message_id' => $message->id, 'reason' => 'spam'])->assertCreated();
        $this->assertDatabaseHas(Report::class, ['reportable_type' => (new Message)->getMorphClass(), 'reportable_id' => $message->id, 'reporter_id' => $seeker->id]);

        Conversation::query()->where('id', $conversation->id)->update(['company_id' => null, 'job_listing_id' => null]);
        Sanctum::actingAs($owner);
        $this->getJson($url)->assertForbidden();
        Sanctum::actingAs($seeker);
        $this->getJson(self::CANDIDATE.'/'.$conversation->id.'/history')->assertOk()
            ->assertJsonPath('context.sending_allowed', false)->assertJsonPath('context.application', null);
    }
}
