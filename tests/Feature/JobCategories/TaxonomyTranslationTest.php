<?php

namespace Tests\Feature\JobCategories;

use App\Models\JobCategories\ReferenceEntry;
use App\Services\JobCategories\EditorialTaxonomyNotes;
use App\Services\JobCategories\ReferenceCatalog;
use Database\Seeders\TaxonomyDescriptionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

final class TaxonomyTranslationTest extends TestCase
{
    use RefreshDatabase;

    private const FIRST = 'Teams reconcile customer accounts and match payments to invoices.';

    public function test_descriptions_update_only_unmodified_fields_and_restore_neither_removed_nor_edited_text(): void
    {
        $catalog = app(ReferenceCatalog::class);
        $category = $catalog->write('categories', null, ['name' => 'Receivables', 'code' => 'receivables',
            'description_labels' => ['de' => 'Eigene Beschreibung der Debitorenbuchhaltung.']]);
        $entry = ReferenceEntry::query()->findOrFail($category->registry_id);
        $seeder = app(TaxonomyDescriptionsSeeder::class);
        $package = $this->package(['en' => self::FIRST, 'de' => 'Zahlungseingänge werden den offenen Rechnungen zugeordnet.']);
        $seeder->synchronize($package);
        $seeded = $entry->refresh()->description_labels;
        $this->assertSame(self::FIRST, ReferenceCatalog::description($entry, 'en'));
        $this->assertSame('Eigene Beschreibung der Debitorenbuchhaltung.', ReferenceCatalog::description($entry, 'de'));
        $this->assertSame('editorial', $entry->descriptionOrigin('en'));
        $this->assertSame('editor', $entry->descriptionOrigin('de'));
        Sanctum::actingAs($this->admin());
        $url = '/api/v1/admin/taxonomy/entries/'.$entry->getKey();
        $this->getJson($url, ['Accept-Language' => 'en'])->assertOk()->assertJsonPath('data.description_origin', 'editorial');
        $this->getJson($url, ['Accept-Language' => 'de'])->assertOk()->assertJsonPath('data.description_origin', 'editor');
        $seeder->synchronize($package);
        $this->assertSame($seeded, $entry->refresh()->description_labels);

        $changed = 'Staff match invoices to receipts and investigate outstanding balances.';
        $next = $this->package(['en' => $changed, 'lt' => 'Gauti mokėjimai priskiriami išrašytoms sąskaitoms.']);
        $seeder->synchronize($next, 'en');
        $this->assertSame($changed, ReferenceCatalog::description($entry->refresh(), 'en'));
        $this->assertNull($entry->descriptionOrigin('lt'));
        $seeder->synchronize($next);
        $this->assertSame('editorial', $entry->refresh()->descriptionOrigin('lt'));
        $catalog->write('categories', $category->id, ['name' => 'Receivables', 'description_labels' => [
            'en' => 'Accounts staff check and allocate every payment.', 'lt' => null,
        ]]);
        $seeder->synchronize($next);
        $this->assertSame('Accounts staff check and allocate every payment.', ReferenceCatalog::description($entry->refresh(), 'en'));
        $this->assertSame('editor', $entry->descriptionOrigin('en'));
        $this->assertNull(json_decode($entry->description_labels, true, flags: JSON_THROW_ON_ERROR)['lt']);
        $this->assertNull($entry->descriptionOrigin('lt'));
    }

    public function test_damaged_local_package_is_rejected_before_writing(): void
    {
        $this->package(['en' => self::FIRST]);
        $disk = Storage::disk('notes');
        $disk->put('en/directions-1.tsv', 'modified');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid taxonomy notes file');
        EditorialTaxonomyNotes::open($disk->path(''));
    }

    private function package(array $texts): EditorialTaxonomyNotes
    {
        $disk = Storage::fake('notes');
        $files = [];
        foreach ($texts as $lang => $text) {
            $name = $lang.'/directions-1.tsv';
            $line = "categories:receivables\t{$text}\n";
            $files[$name] = ['rows' => 1, 'language' => $lang, 'status' => 'editorial', 'sha256' => hash('sha256', $line)];
            $disk->put($name, $line);
        }
        $disk->put('manifest.json', json_encode(['schema' => 1, 'source' => 'JobBoard', 'files' => $files], JSON_THROW_ON_ERROR));

        return EditorialTaxonomyNotes::open($disk->path(''));
    }
}
