<?php

use App\Enums\Companies\CompanyLocationType;
use App\Enums\Companies\CompanyProfileVisibility;
use App\Enums\Companies\CompanyStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array NARRATIVES = [
        'vision', 'values', 'team_description', 'management_style_description', 'employee_development_description',
        'work_life_balance_description', 'inclusion_description', 'communication_description',
        'career_development_description', 'compensation_description',
    ];

    private const array LEGAL_TEXT = [
        'tax_number', 'registration_authority', 'authorized_representative', 'registered_office', 'company_group_name',
        'business_license_number', 'legal_postal_code',
    ];

    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->string('company_status', 20)->default(CompanyStatus::Active->value)->index();
            $table->unsignedInteger('profile_revision')->default(0);
        });

        Schema::table('company_profiles', function (Blueprint $table): void {
            $table->string('short_name', 120)->nullable();
            $table->string('tagline', 150)->nullable();
            $table->string('company_type', 40)->nullable()->index();
            $table->foreignId('ownership_type_id')->nullable()->constrained('reference_entries')->nullOnDelete();
            $table->string('profile_visibility', 24)->default(CompanyProfileVisibility::Public->value)->index();
            $table->index('employee_count');
            $table->index('founded_year');
            foreach (['translations', 'privacy', 'work_modes', 'employment_types', 'workplace', 'career', 'compensation', 'settings'] as $field) {
                $table->json($field)->nullable();
            }
            foreach (self::NARRATIVES as $field) {
                $table->text($field)->nullable();
            }
            foreach (self::LEGAL_TEXT as $field) {
                $table->string($field)->nullable();
            }
            $table->foreignId('registration_country_id')->nullable()->constrained('countries')->nullOnDelete();
            $table->foreignId('legal_form_id')->nullable()->constrained('reference_entries')->nullOnDelete();
            $table->foreignId('parent_company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->date('registration_date')->nullable();
            $table->date('license_expiration_date')->nullable();
        });

        Schema::create('company_offices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 180);
            $table->string('location_type', 24)->default(CompanyLocationType::Other->value);
            foreach (['country', 'region', 'city'] as $geography) {
                $table->foreignId($geography.'_id')->nullable()->constrained()->nullOnDelete();
            }
            foreach (['street' => 180, 'building_number' => 30, 'office_number' => 30, 'postal_code' => 20, 'timezone' => 64, 'phone' => 100, 'email' => 255, 'opening_hours' => 255] as $field => $length) {
                $table->string($field, $length)->nullable();
            }
            $table->double('latitude')->nullable();
            $table->double('longitude')->nullable();
            $table->text('description')->nullable();
            $table->text('accessibility_description')->nullable();
            $table->json('facility_ids')->nullable();
            $table->unsignedInteger('employees_count')->nullable();
            $table->boolean('is_headquarters')->default(false);
            $table->boolean('is_public')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['company_id', 'is_active', 'is_public', 'country_id', 'region_id', 'city_id'], 'company_offices_discovery');
        });

        Schema::table('job_form_departments', function (Blueprint $table): void {
            // SQLite preserves the existing team-department triggers when these columns are added in place.
            // Company-scoped writes check the three relationships and clear references on removal.
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->unsignedBigInteger('manager_id')->nullable();
            $table->unsignedBigInteger('location_id')->nullable();
            $table->text('description')->nullable();
            $table->unsignedInteger('employees_count')->nullable();
            $table->string('icon', 100)->nullable();
            $table->boolean('is_public')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
        });

        Schema::create('company_contacts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 30);
            $table->string('value');
            $table->string('contact_person', 180)->nullable();
            $table->string('contact_position', 180)->nullable();
            $table->string('preferred_contact_method', 30)->nullable();
            $table->string('contact_hours')->nullable();
            $table->boolean('is_public')->default(false);
            $table->timestamps();
            $table->index(['company_id', 'is_public']);
        });

        Schema::create('company_social_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('platform_id')->constrained('reference_entries')->restrictOnDelete();
            $table->string('url', 2048);
            $table->string('label', 100)->nullable();
            $table->boolean('is_public')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['company_id', 'is_public', 'sort_order']);
        });

        Schema::create('company_catalog_selections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('reference_id')->constrained('reference_entries')->restrictOnDelete();
            $table->string('kind', 40);
            $table->boolean('is_public')->default(false);
            $table->json('details')->nullable();
            $table->timestamps();
            $table->unique(['company_id', 'reference_id']);
            $table->index(['reference_id', 'kind', 'is_public']);
            $table->index(['company_id', 'kind', 'is_public']);
        });

        Schema::create('company_hiring_stages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('company_hiring_stages')->nullOnDelete();
            $table->foreignId('stage_type_id')->nullable()->constrained('reference_entries')->nullOnDelete();
            $table->string('name', 180);
            $table->text('description')->nullable();
            $table->json('translations')->nullable();
            $table->string('interview_type', 20)->nullable();
            $table->string('interview_format', 20)->nullable();
            $table->unsignedSmallInteger('estimated_duration')->nullable();
            $table->string('duration_unit', 10)->nullable();
            $table->boolean('is_optional')->default(false);
            $table->boolean('is_public')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->index(['company_id', 'is_public', 'sort_order']);
        });
    }

    public function down(): void
    {
        foreach (['company_hiring_stages', 'company_catalog_selections', 'company_social_links', 'company_contacts'] as $name) {
            Schema::dropIfExists($name);
        }
        Schema::table('job_form_departments', function (Blueprint $table): void {
            $table->dropColumn(['parent_id', 'manager_id', 'location_id', 'description', 'employees_count', 'icon', 'is_public', 'is_active', 'sort_order']);
        });
        Schema::dropIfExists('company_offices');
        Schema::table('company_profiles', function (Blueprint $table): void {
            foreach (['registration_country_id', 'legal_form_id', 'parent_company_id', 'ownership_type_id'] as $field) {
                $table->dropConstrainedForeignId($field);
            }
            foreach (['company_type', 'profile_visibility', 'employee_count', 'founded_year'] as $field) {
                $table->dropIndex([$field]);
            }
            $table->dropColumn([
                'short_name', 'tagline', 'company_type', 'profile_visibility', 'translations', 'privacy', 'work_modes', 'employment_types',
                'workplace', 'career', 'compensation', 'settings', 'registration_date', 'license_expiration_date',
                ...self::NARRATIVES, ...self::LEGAL_TEXT,
            ]);
        });
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropIndex(['company_status']);
            $table->dropColumn(['company_status', 'profile_revision']);
        });
    }
};
