<?php

use App\Models\JobCategories\ReferenceEntry;
use App\Models\Jobs\UztVacancy;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create((new UztVacancy)->getTable(), function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->id();
            $table->string('number', 48)->unique();
            $table->foreignIdFor(ReferenceEntry::class, 'profession_id')->nullable()->constrained((new ReferenceEntry)->getTable())->nullOnDelete();
            $table->string('lpk', 6)->nullable()->index();
            $table->string('title', 512);
            $table->string('employer', 512);
            $table->string('municipality');
            $table->text('summary');
            $table->decimal('pay', 14, 2)->nullable();
            $table->string('pay_basis', 16)->nullable();
            $table->string('currency', 3)->nullable();
            $table->date('published_on');
            $table->date('expires_on');
            $table->boolean('listed');
            $table->timestamps();
            $table->index(['listed', 'expires_on']);
            $table->index(['listed', 'published_on', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists((new UztVacancy)->getTable());
    }
};
