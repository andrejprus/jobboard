<?php

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_certifications', static function (Blueprint $table): void {
            $table->foreignId('job_id')->constrained('job_form_details', 'job_id')->cascadeOnDelete();
            $table->foreignId('certification_id')->constrained('reference_entries')->cascadeOnDelete();
            $table->boolean('required');
            $table->primary(['job_id', 'certification_id']);
            $table->index(['certification_id', 'required', 'job_id']);
        });

        $details = new class extends Model {
            protected $table = 'job_form_details';
            protected $primaryKey = 'job_id';
            protected $casts = ['data' => 'array'];
        };
        $references = new class extends Model {
            protected $table = 'reference_entries';
        };
        $links = new class extends Model {
            protected $table = 'job_certifications';
        };

        $details->newQuery()->select(['job_id', 'data'])->where(static fn (Builder $form) => $form
            ->whereJsonLength('data->required_certification_ids', '>', 0)
            ->orWhereJsonLength('data->preferred_certification_ids', '>', 0))
            ->chunkById(100, static function (Collection $forms) use ($references, $links): void {
                $requested = [];
                foreach ($forms as $form) {
                    foreach (['preferred_certification_ids' => false, 'required_certification_ids' => true] as $key => $required) {
                        foreach ($form->data[$key] ?? [] as $id) {
                            if (is_int($id) || (is_string($id) && ctype_digit($id))) {
                                $requested[(int) $id][$form->getKey()] = $required;
                            }
                        }
                    }
                }
                foreach (array_chunk(array_keys($requested), 400) as $ids) {
                    $rows = [];
                    foreach ($references->newQuery()->where('kind', 'certifications')->whereKey($ids)->pluck('id') as $id) {
                        foreach ($requested[$id] as $job => $required) {
                            $rows[] = ['job_id' => $job, 'certification_id' => $id, 'required' => $required];
                        }
                    }
                    foreach (array_chunk($rows, 300) as $batch) {
                        $links->newQuery()->insert($batch);
                    }
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_certifications');
    }
};
