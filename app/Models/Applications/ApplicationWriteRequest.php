<?php

namespace App\Models\Applications;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class ApplicationWriteRequest extends Model
{
    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'application_id';

    protected $guarded = [];

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }
}
