<?php

use App\Support\Jobs\ApplicationDeadline;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'job_form_details';

    public function up(): void
    {
        Schema::table(self::TABLE, fn (Blueprint $table) => $table->bigInteger('application_deadline_micros')->nullable());

        $details = new class extends Model
        {
            public $timestamps = false;

            public $incrementing = false;

            protected $primaryKey = 'job_id';

            protected function casts(): array
            {
                return ['data' => 'array'];
            }
        };
        $details->setTable(self::TABLE);
        foreach ($details->newQuery()->whereNotNull('data->conditions->application_deadline')
            ->select(['job_id', 'data'])->lazyById(500, column: 'job_id') as $form) {
            $deadline = $form->getAttribute('data')['conditions']['application_deadline'] ?? null;
            $form->setAttribute('application_deadline_micros', ApplicationDeadline::filterTimestamp($deadline))->save();
        }
    }

    public function down(): void
    {
        Schema::table(self::TABLE, fn (Blueprint $table) => $table->dropColumn('application_deadline_micros'));
    }
};
