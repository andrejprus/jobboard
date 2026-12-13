<?php

namespace Tests\Feature;

use App\Data\Resumes\ResumeDocumentData;
use App\Models\Applications\Application;
use App\Models\Jobs\JobListing;
use App\Models\Localization\TranslationVersion;
use App\Notifications\Applications\JobAppliedMail;
use App\Notifications\Identity\ResetPasswordMail;
use App\Notifications\Identity\VerifyEmailMail;
use App\Services\Resumes\ResumeDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use ZipArchive;

final class LocalizationDocumentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_application_mail_uses_the_recipient_locale_and_keeps_user_text(): void
    {
        $employer = $this->employer(['name' => 'Erica Employer', 'preferred_locale' => 'lt']);
        $candidate = $this->seeker(['name' => 'Софія Іваненко']);
        $job = JobListing::factory()->for($employer->company)->create(['title' => 'Platform Engineer']);
        $application = Application::factory()->for($job, 'job')->for($candidate)->create([
            'cover_letter' => 'Привіт з України!',
        ]);
        $mail = new JobAppliedMail($application);

        self::assertSame('lt', $mail->locale);
        $mail->assertHasSubject('Nauja paraiška į darbo vietą: Platform Engineer');
        $html = $mail->render();
        self::assertStringContainsString('Gauta nauja paraiška į darbo vietą', $html);
        self::assertStringContainsString('Софія Іваненко', $html);
        self::assertStringContainsString('Привіт з України!', $html);
        self::assertSame('en', app()->getLocale());
    }

    public function test_account_notification_templates_use_the_active_catalog(): void
    {
        $user = $this->seeker();
        $this->app->setLocale('lt');

        $verification = (new VerifyEmailMail)->toMail($user);
        $reset = (new ResetPasswordMail(str_repeat('a', 64)))->toMail($user);

        self::assertSame('Patvirtinkite savo el. pašto adresą', $verification->subject);
        self::assertSame('Atkurkite slaptažodį', $reset->subject);
        self::assertStringContainsString('/email/verify/'.$user->id.'/', $verification->actionUrl);
        self::assertStringContainsString('/reset-password/'.str_repeat('a', 64), $reset->actionUrl);
        self::assertStringContainsString('Sveiki!', (string) $verification->render());
    }

    public function test_notifications_use_imported_overrides_without_changing_request_locale(): void
    {
        TranslationVersion::query()->insert([
            'locale' => 'lt',
            'version' => 1,
            'entries' => json_encode([
                'notifications.verify_email.subject' => 'Patvirtinimo laiškas',
                'notifications.account.greeting' => 'Sveiki atvykę!',
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
        $user = $this->seeker(['preferred_locale' => 'lt']);
        $verification = (new VerifyEmailMail)->locale($user->preferred_locale)->toMail($user);

        self::assertSame('Patvirtinimo laiškas', $verification->subject);
        self::assertStringContainsString('Sveiki atvykę!', (string) $verification->render());
        self::assertSame('en', app()->getLocale());
    }

    public function test_report_downloads_localize_headers_and_keep_vacancy_names_and_numeric_cells(): void
    {
        $owner = $this->employer();
        $job = JobListing::factory()->for($owner->company)->create(['title' => 'Інженер платформи']);
        Application::factory()->for($job, 'job')->create();
        Sanctum::actingAs($owner);

        $path = '/api/v1/employer/reports?group=job&metrics[]=applications&format=';
        $headers = ['Accept-Language' => 'lt'];

        $this->getJson('/api/v1/employer/analytics', $headers)
            ->assertJsonPath('data.labels.applications', 'Paraiškos')
            ->assertJsonPath('data.jobs.0.label', 'Інженер платформи');
        $csv = $this->get($path.'csv', $headers)->assertDownload('recruitment-report.csv')->streamedContent();
        self::assertStringContainsString("Grupė,Paraiškos\n\"Інженер платформи\",1\n", $csv);
        $pdf = $this->get($path.'pdf', $headers)->assertDownload('recruitment-report.pdf')->getContent();
        self::assertStringStartsWith('%PDF-', $pdf);
        self::assertStringContainsString('/ToUnicode', $pdf);
        $xlsx = $this->get($path.'xlsx', $headers)->assertDownload('recruitment-report.xlsx')->streamedContent();
        $fixture = tempnam(sys_get_temp_dir(), 'translated-report-');
        self::assertNotFalse($fixture);
        try {
            file_put_contents($fixture, $xlsx);
            $archive = new ZipArchive;
            self::assertTrue($archive->open($fixture));
            self::assertStringContainsString('Atrankos ataskaita', $archive->getFromName('xl/workbook.xml'));
            $sheet = $archive->getFromName('xl/worksheets/sheet1.xml');
            self::assertStringContainsString('Paraiškos', $sheet);
            self::assertStringContainsString('Інженер платформи', $sheet);
            self::assertStringContainsString('<v>1</v>', $sheet);
            $archive->close();
        } finally {
            unlink($fixture);
        }
    }

    public function test_generated_resume_translates_headings_but_not_candidate_content(): void
    {
        Storage::fake('local');
        $this->app->setLocale('uk');
        $document = ResumeDocument::persist(ResumeDocumentData::fromValidated([
            'template' => 'modern',
            'content' => ['name' => 'Jane Candidate', 'summary' => 'Frontend engineering experience'],
        ]));
        $html = Storage::disk('local')->get($document['path']);

        self::assertStringContainsString('<html lang="uk" dir="ltr">', $html);
        self::assertStringContainsString('<title>Jane Candidate — Резюме</title>', $html);
        self::assertStringContainsString('<h2>Профіль</h2>', $html);
        self::assertStringContainsString('Frontend engineering experience', $html);
    }

    public function test_document_styles_are_self_contained_and_user_text_cannot_change_them(): void
    {
        $this->withoutVite();
        Storage::fake('local');
        $text = 'A&B </style><test> "';
        $locale = 'ar_SA';
        $document = ResumeDocument::persist(ResumeDocumentData::fromValidated([
            'template' => 'compact',
            'content' => ['name' => $text, 'summary' => $text],
        ]), $locale);
        $resume = Storage::disk('local')->get($document['path']);
        $data = ['locale' => $locale, 'title' => $text];
        $docx = view('components.documents.docx-preview', $data + ['paragraphs' => [$text]])->render();
        $report = view('components.documents.report', $data + ['rows' => [[$text, 0]]])->render();

        foreach ([$resume, $docx, $report] as $html) {
            self::assertStringContainsString('lang="ar-SA" dir="rtl"', $html);
            self::assertStringContainsString(e($text), $html);
            self::assertStringNotContainsString('<test>', $html);
            self::assertSame(1, substr_count($html, '</style>'));
            self::assertDoesNotMatchRegularExpression('/<link|@import|url\(/i', $html);
            self::assertMatchesRegularExpression('/direction:\s*rtl/', $html);
        }

        self::assertStringContainsString('@media print', $resume);
        self::assertStringContainsString('@page', $resume);
        self::assertStringContainsString('class="compact"', $resume);
        self::assertMatchesRegularExpression('/max-width:\s*620px/', $resume);
        self::assertMatchesRegularExpression('/font-size:\s*1rem/', $docx);
        self::assertMatchesRegularExpression('/line-height:\s*1\.6\b/', $docx);
        self::assertMatchesRegularExpression('/white-space:\s*pre-wrap/', $docx);
        self::assertMatchesRegularExpression('/table-layout:\s*fixed/', $report);
        self::assertStringContainsString('<td>0</td>', $report);
    }

    public function test_document_catalogs_keep_matching_keys_and_placeholders(): void
    {
        $placeholders = static function (string $message): array {
            preg_match_all('/:[a-z_]+/', $message, $matches);

            return array_values(array_unique($matches[0]));
        };
        $locales = ['lt', 'ru', 'pl', 'lv', 'et', 'uk', 'de', 'fr', 'es', 'it', 'pt'];

        foreach (['notifications', 'reports', 'resumes', 'seo'] as $group) {
            $reference = Arr::dot(require lang_path('en/'.$group.'.php'));
            foreach ($locales as $locale) {
                $catalog = Arr::dot(require lang_path($locale.'/'.$group.'.php'));
                self::assertSame(array_keys($reference), array_keys($catalog), $locale.'/'.$group);
                foreach ($reference as $key => $message) {
                    self::assertEqualsCanonicalizing($placeholders($message), $placeholders($catalog[$key]), $locale.'/'.$group.'.'.$key);
                }
            }
        }
    }
}
