<?php

namespace Tests\Feature\Localization;

use App\Enums\Identity\AdminLevel;
use App\Models\Audit\AuditLog;
use App\Models\Localization\TranslationVersion;
use App\Models\TranslationManagement\TranslationRevision;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use ZipArchive;

final class TranslationExchangeTest extends TestCase
{
    use RefreshDatabase;

    private const API = '/api/v1/admin/translation-workspace/exchange';

    private const KEY = 'navigation.public.jobs';

    public function test_csv_import_previews_and_creates_drafts_without_publishing(): void
    {
        $this->getJson(self::API.'/export?locale=lt&format=csv')->assertUnauthorized();
        $this->actingAs($this->admin(AdminLevel::Translator))
            ->getJson(self::API.'/export?locale=lt&format=csv')->assertForbidden();
        $this->actingAs($this->admin());
        $csv = "\xEF\xBB\xBFkey,text\r\n".self::KEY.",\"Darbai, prie kurių verta prisijungti\"\r\n";

        $this->upload('csv', $csv)->assertOk()
            ->assertJsonPath('data.valid', 1)->assertJsonPath('data.imported', 0);
        $this->assertDatabaseCount(TranslationRevision::class, 0);
        $this->upload('csv', $csv, dryRun: false)->assertOk()->assertJsonPath('data.imported', 1);
        $this->assertDatabaseHas(TranslationRevision::class, [
            'locale' => 'lt', 'key' => self::KEY, 'status' => 'draft', 'text' => 'Darbai, prie kurių verta prisijungti',
        ]);
        $this->assertDatabaseCount(TranslationVersion::class, 0);

        $this->upload('csv', "key,text\n".self::KEY.",Pirmas\n".self::KEY.",Antras\n", dryRun: false)
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->upload('csv', "key,text\n".self::KEY.',"Neužbaigtas įrašas')->assertUnprocessable()
            ->assertJsonValidationErrors('file');
        $this->assertDatabaseCount(TranslationRevision::class, 1);
    }

    public function test_csv_export_escapes_spreadsheet_prefixes_and_pages_explicitly(): void
    {
        $this->actingAs($this->admin());
        $this->putJson('/api/v1/admin/translations/lt', ['entries' => [self::KEY => '=1+2']])->assertOk();
        $export = $this->get(self::API.'/export?locale=lt&format=csv&group=navigation&page=1')
            ->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->assertHeader('X-Translation-Page', '1');
        $this->assertStringContainsString(self::KEY.",'=1+2", $export->getContent());
        $this->assertStringNotContainsString('jobs.actions.save,', $export->getContent());
        $this->getJson(self::API.'/export?locale=lt&format=invalid')->assertUnprocessable();
    }

    public function test_csv_custom_columns_use_exact_headers_and_preserve_draft_workflow(): void
    {
        $this->actingAs($this->admin());
        $mapping = ['key_column' => 'Message key', 'text_column' => 'Lithuanian text'];
        $file = "English,Lithuanian text,Message key\r\n\"Find jobs\",\"Nauji darbo pasiūlymai\",".self::KEY."\r\n";
        $this->upload('csv', $file)->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->upload('csv', $file, mapping: $mapping)->assertOk()
            ->assertJsonPath('data.valid', 1)->assertJsonPath('data.imported', 0);
        $this->assertDatabaseCount(TranslationRevision::class, 0);
        $this->upload('csv', $file, dryRun: false, mapping: $mapping)->assertOk()->assertJsonPath('data.imported', 1);
        $this->assertDatabaseHas(TranslationRevision::class, ['key' => self::KEY, 'text' => 'Nauji darbo pasiūlymai', 'status' => 'draft']);
        $this->assertDatabaseCount(TranslationVersion::class, 0);

        $this->upload('csv', $file, mapping: ['key_column' => 'Message key'])
            ->assertUnprocessable()->assertJsonValidationErrors('text_column');
        $this->upload('csv', $file, mapping: ['key_column' => 'Missing column', 'text_column' => 'Lithuanian text'])
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->upload('csv', str_replace('English,', 'Message key,', $file), mapping: $mapping)
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->upload('csv', $file.'"Other title","Kiti pasiūlymai",'.self::KEY."\r\n", mapping: $mapping)
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->upload('csv', str_replace('"Find jobs",', '', $file), mapping: $mapping)
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $extra = implode(',', array_map(static fn (int $number): string => 'Extra '.$number, range(1, 40)));
        $this->upload('csv', $extra.','.$file, mapping: $mapping)
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->upload('xliff', $this->xliff('lt', 'Translation'), mapping: $mapping)
            ->assertUnprocessable()->assertJsonValidationErrors(['key_column', 'text_column']);
    }

    public function test_console_exchange_checks_actor_previews_by_default_and_writes_attributed_drafts(): void
    {
        $folder = sys_get_temp_dir().'/jobboard-translation-'.Str::uuid();
        $this->assertTrue(mkdir($folder, 0700));
        $input = $folder.'/fixture.csv';
        $output = $folder.'/translations.json';
        $duplicate = $folder.'/duplicates.json';
        try {
            file_put_contents($input, "Original,Target,Key\nFind jobs,Naujausi pasiūlymai,".self::KEY."\n");
            file_put_contents($duplicate, '{"navigation.public.jobs":"Pirmas","navigation.public.jobs":"Antras"}');
            $actor = $this->admin();
            $translator = $this->admin(AdminLevel::Translator);
            $import = [
                'locale' => 'lt', 'file' => $input, '--as-user' => $actor->id,
                '--key-column' => 'Key', '--text-column' => 'Target',
            ];
            $this->artisan('translations:import', [...$import, '--as-user' => $translator->id])->assertFailed();
            $this->artisan('translations:import', $import)->expectsOutputToContain('"dry_run":true')->assertSuccessful();
            $this->assertDatabaseCount(TranslationRevision::class, 0);
            $this->artisan('translations:import', [
                'locale' => 'lt', 'file' => $duplicate, '--as-user' => $actor->id,
            ])->assertFailed();
            $this->artisan('translations:import', [...$import, '--apply' => true])->assertSuccessful();
            $this->assertDatabaseHas(TranslationRevision::class, [
                'key' => self::KEY, 'text' => 'Naujausi pasiūlymai', 'status' => 'draft', 'actor_id' => $actor->id,
            ]);
            $this->assertDatabaseHas(AuditLog::class, ['action' => 'translation.draft', 'actor_id' => $actor->id]);
            $this->assertDatabaseCount(TranslationVersion::class, 0);

            $export = ['locale' => 'lt', 'file' => $output, '--as-user' => $actor->id, '--group' => 'navigation'];
            $this->artisan('translations:export', [...$export, '--as-user' => $translator->id])->assertFailed();
            $this->assertFileDoesNotExist($output);
            $this->artisan('translations:export', $export)->assertSuccessful();
            $contents = file_get_contents($output);
            $published = json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
            $this->assertArrayHasKey(self::KEY, $published);
            $this->assertNotSame('Naujausi pasiūlymai', $published[self::KEY]);
            $this->artisan('translations:export', $export)->assertFailed();
            $this->assertSame($contents, file_get_contents($output));
        } finally {
            foreach ([$input, $output, $duplicate] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
            rmdir($folder);
        }
    }

    public function test_xliff_preserves_text_entities_and_rejects_doctypes_or_locale_mismatches(): void
    {
        $this->actingAs($this->admin());
        $xml = $this->xliff('lt', 'Darbai &amp; galimybės');
        $this->upload('xliff', $xml, dryRun: false)->assertOk()->assertJsonPath('data.imported', 1);
        $this->assertDatabaseHas(TranslationRevision::class, ['key' => self::KEY, 'text' => 'Darbai & galimybės']);
        $this->upload('xliff', $this->xliff('en', 'Jobs'))->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->upload('xliff', '<!DOCTYPE xliff>'.$xml)->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->upload('xliff', $this->xliff('lt', '<ph id="x"/>'))->assertUnprocessable()->assertJsonValidationErrors('file');
        $export = $this->get(self::API.'/export?locale=lt&format=xliff&group=navigation')->assertOk();
        $this->assertStringContainsString('trgLang="lt"', $export->getContent());
        $this->assertStringContainsString('id="'.self::KEY.'"', $export->getContent());
    }

    public function test_zip_uses_locale_named_json_and_rejects_other_members(): void
    {
        $this->actingAs($this->admin());
        $payload = json_encode([self::KEY => 'Darbo galimybės'], JSON_THROW_ON_ERROR);
        $this->upload('zip', $this->zip(['lt.json' => $payload]))->assertOk()->assertJsonPath('data.valid', 1);
        $this->upload('zip', $this->zip(['../lt.json' => $payload]))->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->upload('zip', $this->zip(['lt.json' => $payload, 'en.json' => $payload]))->assertUnprocessable();
        $this->upload('zip', $this->zip(['lt.json' => str_repeat(' ', 2_097_153)]))->assertUnprocessable();
        $this->upload('zip', $this->zip(['lt.json' => '{"navigation.public.jobs":"Viena","navigation.public.jobs":"Kita"}']))->assertUnprocessable();
        $result = $this->get(self::API.'/export?locale=lt&format=zip&group=navigation')->assertOk()
            ->assertHeader('Content-Type', 'application/zip');
        $this->upload('zip', $result->getContent())->assertOk()->assertJsonPath('data.invalid', 0);
        $this->assertDatabaseCount(TranslationRevision::class, 0);
    }

    public function test_xlsx_round_trips_workbook_strings_and_rejects_formulas(): void
    {
        $this->actingAs($this->admin());
        $archive = $this->spreadsheet('<c r="B2" t="s"><v>3</v></c>');
        $this->upload('xlsx', $archive)->assertOk()->assertJsonPath('data.valid', 1);
        $export = $this->get(self::API.'/export?locale=lt&format=xlsx&group=navigation')->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->upload('xlsx', $export->getContent())->assertOk()->assertJsonPath('data.invalid', 0);
        $this->upload('xlsx', $this->spreadsheet('<c r="B2"><f>1+2</f><v>3</v></c>'))
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->upload('xlsx', $this->spreadsheet('<c r="B3" t="s"><v>3</v></c>'))
            ->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertDatabaseCount(TranslationRevision::class, 0);

        $this->upload('xlsx', $archive, dryRun: false)->assertOk()->assertJsonPath('data.imported', 1);
        $this->assertDatabaseHas(TranslationRevision::class, ['key' => self::KEY, 'text' => 'Nauji darbo pasiūlymai', 'status' => 'draft']);
    }

    private function spreadsheet(string $cell): string
    {
        $namespace = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $relationships = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $package = 'http://schemas.openxmlformats.org/package/2006/relationships';

        return $this->zip([
            '[Content_Types].xml' => '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>',
            '_rels/.rels' => '<Relationships xmlns="'.$package.'"><Relationship Id="root" Type="'
                .$relationships.'/officeDocument" Target="xl/workbook.xml"/></Relationships>',
            'xl/workbook.xml' => '<workbook xmlns="'.$namespace.'" xmlns:r="'.$relationships.'"><sheets>'
                .'<sheet name="Translations" sheetId="1" r:id="sheet1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<Relationships xmlns="'.$package.'"><Relationship Id="sheet1" Type="'
                .$relationships.'/worksheet" Target="worksheets/sheet1.xml"/></Relationships>',
            'xl/sharedStrings.xml' => '<sst xmlns="'.$namespace.'"><si><t>key</t></si><si><t>text</t></si>'
                .'<si><t>'.self::KEY.'</t></si><si><r><t>Nauji </t></r><r><t>darbo pasiūlymai</t></r></si></sst>',
            'xl/worksheets/sheet1.xml' => '<worksheet xmlns="'.$namespace.'"><sheetData><row r="1">'
                .'<c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c></row>'
                .'<row r="2"><c r="A2" t="s"><v>2</v></c>'.$cell.'</row></sheetData></worksheet>',
        ]);
    }

    /** @param array<string, string> $mapping */
    private function upload(string $format, string $contents, bool $dryRun = true, array $mapping = []): TestResponse
    {
        return $this->post(self::API.'/import', [
            'locale' => 'lt', 'format' => $format, 'dry_run' => $dryRun ? '1' : '0',
            'file' => UploadedFile::fake()->createWithContent('translations.'.$format, $contents),
            ...$mapping,
        ], ['Accept' => 'application/json']);
    }

    private function xliff(string $locale, string $target): string
    {
        return '<xliff xmlns="urn:oasis:names:tc:xliff:document:2.0" version="2.0" srcLang="en" trgLang="'.$locale.'">'
            .'<file id="jobboard"><unit id="'.self::KEY.'"><segment><source>Find Jobs</source><target>'
            .$target.'</target></segment></unit></file></xliff>';
    }

    /** @param array<string, string> $files */
    private function zip(array $files): string
    {
        $temporary = tmpfile();
        $this->assertIsResource($temporary);
        $archive = new ZipArchive;
        $path = stream_get_meta_data($temporary)['uri'];
        $this->assertTrue($archive->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        foreach ($files as $name => $contents) {
            $archive->addFromString($name, $contents);
        }
        $this->assertTrue($archive->close());
        $contents = file_get_contents($path);
        fclose($temporary);
        $this->assertIsString($contents);

        return $contents;
    }
}
