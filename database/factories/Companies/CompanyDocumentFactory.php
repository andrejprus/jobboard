<?php

namespace Database\Factories\Companies;

use App\Enums\Companies\CompanyDocumentType;
use App\Enums\Companies\CompanyDocumentVisibility;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyDocument;
use Database\Seeders\Support\DemoMediaFiles;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** @extends Factory<CompanyDocument> */
final class CompanyDocumentFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'company_id' => Company::factory(),
            'uploaded_by' => fn (array $attributes) => Company::query()->findOrFail($attributes['company_id'])->user_id,
            'type' => CompanyDocumentType::Presentation,
            'visibility' => CompanyDocumentVisibility::Private,
            'title' => 'DEMO · Company presentation',
            'filename' => 'demo-presentation.pdf',
            'path' => fn (array $attributes) => 'company-documents/'.$attributes['company_id'].'/'.Str::uuid().'.pdf',
            'mime' => 'application/pdf',
            'size_bytes' => 0,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (CompanyDocument $document): void {
            $bytes = DemoMediaFiles::pdf($document->title, (string) config('app.name'), 'Illustrative document for the employer workspace.');
            if (! Storage::disk('local')->put($document->path, $bytes)) {
                throw new RuntimeException('Unable to write the test company document.');
            }
            $document->update(['size_bytes' => strlen($bytes)]);
        });
    }

    public function published(): self
    {
        return $this->state(fn () => ['visibility' => CompanyDocumentVisibility::Public]);
    }
}
