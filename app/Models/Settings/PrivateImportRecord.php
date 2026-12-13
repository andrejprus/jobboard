<?php

namespace App\Models\Settings;

use Illuminate\Database\Eloquent\Model;

/** Quarantined migration differences. Never used to authenticate or publish. */
final class PrivateImportRecord extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'private_import_queue';

    protected $hidden = ['encrypted_record', 'fingerprint'];

    protected function casts(): array
    {
        return ['encrypted_record' => 'encrypted'];
    }
}
