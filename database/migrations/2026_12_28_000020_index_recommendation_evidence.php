<?php

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_skill', static function (Blueprint $table): void {
            $table->boolean('required')->default(false);
            $table->index(['skill_id', 'required', 'job_listing_id']);
        });
        $details = new class extends Model {
            protected $table = 'job_form_details';
            protected $primaryKey = 'job_id';
            protected $casts = ['data' => 'array'];
        };
        $skills = new class extends Model {
            protected $table = 'job_skill';
            public $timestamps = false;
        };

        $details->newQuery()->select(['job_id', 'data'])->whereJsonLength('data->required_skill_ids', '>', 0)
            ->chunkById(100, static function (Collection $forms) use ($skills): void {
                $requested = [];
                foreach ($forms as $form) {
                    $requested[$form->getKey()] = array_fill_keys(array_map('intval', $form->getAttribute('data')['required_skill_ids']), true);
                }
                $ids = $skills->newQuery()->whereIn('job_listing_id', array_keys($requested))
                    ->get(['id', 'job_listing_id', 'skill_id'])
                    ->filter(static fn (Model $row) => isset($requested[$row->getAttribute('job_listing_id')][$row->getAttribute('skill_id')]))
                    ->pluck('id');
                foreach ($ids->chunk(500) as $batch) {
                    $skills->newQuery()->whereKey($batch)->update(['required' => true]);
                }
            });
        $weights = $this->weights();
        $policy = $weights->newQuery()->where('signal', 'candidate_recommendations')->sole();
        $rows = [];
        foreach ($this->signals() as $name => $weight) {
            $rows[] = ['policy_id' => $policy->getKey(), 'signal' => $name, 'weight' => $weight];
        }
        $weights->newQuery()->insertOrIgnore($rows);
    }

    public function down(): void
    {
        $weights = $this->weights();
        $policy = $weights->newQuery()->where('signal', 'candidate_recommendations')->value('id');
        if ($policy !== null) {
            foreach ($this->signals() as $name => $weight) {
                $weights->newQuery()->where('signal', $name)->where('policy_id', $policy)->where('weight', $weight)->delete();
            }
        }
        Schema::table('job_skill', static function (Blueprint $table): void {
            $table->dropIndex(['skill_id', 'required', 'job_listing_id']);
            $table->dropColumn('required');
        });
    }

    /** @return array<string,int> */
    private function signals(): array
    {
        return json_decode(file_get_contents(database_path('data/occupations/recommendation-signals.v1.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    private function weights(): Model
    {
        return new class extends Model {
            protected $table = 'job_preference_weights';
            public $timestamps = false;
        };
    }
};
