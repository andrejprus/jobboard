<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_form_details', function (Blueprint $table): void {
            $table->double('preference_latitude')->nullable()->index();
            $table->double('preference_longitude')->nullable();
        });
        $forms = new class extends Model
        {
            protected $table = 'job_form_details';

            protected $primaryKey = 'job_id';

            public $incrementing = false;

            public $timestamps = false;

            protected function casts(): array
            {
                return ['data' => 'array'];
            }
        };
        foreach ($forms->newQuery()->select(['job_id', 'data'])->lazyById(500) as $form) {
            $location = $form->getAttribute('data')['location'] ?? [];
            $latitude = $location['latitude'] ?? null;
            $longitude = $location['longitude'] ?? null;
            if (is_numeric($latitude) && is_numeric($longitude) && abs((float) $latitude) <= 90 && abs((float) $longitude) <= 180) {
                $form->forceFill(['preference_latitude' => (float) $latitude, 'preference_longitude' => (float) $longitude])->save();
            }
        }
    }

    public function down(): void
    {
        Schema::table('job_form_details', function (Blueprint $table): void {
            $table->dropIndex(['preference_latitude']);
            $table->dropColumn(['preference_latitude', 'preference_longitude']);
        });
    }
};
