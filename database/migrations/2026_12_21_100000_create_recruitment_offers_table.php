<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recruitment_offers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('application_id')->constrained()->cascadeOnDelete();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->unsignedInteger('revision')->default(1);
            $table->string('status', 20);
            $table->string('title', 150);
            $table->text('terms');
            $table->date('expires_on');
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();

            $table->unique(['application_id', 'version']);
        });

        DB::statement("CREATE UNIQUE INDEX recruitment_offers_current ON recruitment_offers (application_id) WHERE status IN ('draft', 'pending', 'approved', 'sent', 'accepted')");
    }

    public function down(): void
    {
        Schema::dropIfExists('recruitment_offers');
    }
};
