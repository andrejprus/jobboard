<?php

use App\Models\Jobs\PartnerVacancy;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create((new PartnerVacancy)->getTable(), function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->id();
            $table->string('feed', 2);
            $table->string('number', 48);
            $table->string('original_id', 32);
            $table->string('title', 512);
            $table->string('location', 512)->nullable();
            $table->string('employer', 512)->nullable();
            $table->string('category', 512)->nullable();
            $table->decimal('pay_min', 14, 2)->nullable();
            $table->decimal('pay_max', 14, 2)->nullable();
            $table->date('published_on');
            $table->date('expires_on');
            $table->boolean('listed');
            $table->uuid('generation');
            $table->timestamps();
            $table->unique(['feed', 'number']);
            $table->index(['feed', 'listed', 'published_on', 'id']);
            $table->index(['feed', 'listed', 'expires_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists((new PartnerVacancy)->getTable());
    }
};
