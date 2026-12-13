<?php

namespace Tests\Feature;

use App\Models\Settings\PrivateImportRecord;
use App\Models\Users\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class PrivateImportRecordTest extends TestCase
{
    use RefreshDatabase;

    public function test_private_review_is_encrypted_and_never_activates_users(): void
    {
        $record = new PrivateImportRecord;
        $record->forceFill(['source' => 'fixture', 'entity' => 'users', 'fingerprint' => hash('sha256', 'fixture'),
            'encrypted_record' => '{"is_admin":true,"email":"review@example.invalid"}']);
        $record->save();
        $row = $record->fresh();
        $this->assertSame($record->encrypted_record, $row->encrypted_record);
        $this->assertStringNotContainsString('example.invalid', $row->getRawOriginal('encrypted_record'));
        $this->assertArrayNotHasKey('encrypted_record', $row->toArray());
        $this->assertArrayNotHasKey('fingerprint', $row->toArray());
        $this->assertFalse(User::query()->where('email', 'review@example.invalid')->exists());
        $migration = require database_path('migrations/2026_12_29_000001_create_private_import_queue.php');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Pending private imports');
        $migration->down();
    }
}
