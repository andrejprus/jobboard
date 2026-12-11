<?php

use App\Models\Companies\Company;
use App\Models\Users\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('company_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignIdFor(Company::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(User::class, 'uploaded_by')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 40);
            $table->string('visibility', 40);
            $table->string('title', 200);
            $table->string('filename', 200);
            $table->string('path')->unique();
            $table->string('mime', 120);
            $table->unsignedInteger('size_bytes');
            $table->json('translations')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'visibility', 'type', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('company_documents');
    }
};
