<?php

namespace App\Services\Certifications;

use App\Rules\CareerFiles;
use App\Rules\Fields;
use App\Services\Integrations\CareerFileStorage;
use Illuminate\Support\Arr;
use SanderMuller\FluentValidation\FluentRule;

final class CertificationEntry
{
    public static function rules(): array
    {
        return [
            'name' => Fields::text(150)->required(),
            'issuer' => Fields::text(150)->required(),
            'certification_id' => Fields::id()->nullable(),
            'issued_at' => FluentRule::date()->nullable()->format('Y-m-d'),
            'expires_at' => FluentRule::date()->nullable()->format('Y-m-d'),
            'does_not_expire' => FluentRule::boolean()->nullable(),
            'credential_id' => Fields::text(150)->nullable(),
            'verification_url' => Fields::safeUrl(2000)->nullable(),
            'document' => CareerFiles::attachment()->nullable(),
            'remove_document' => FluentRule::boolean()->sometimes(),
        ];
    }

    public static function mergeDocument(array &$data, array $stored, array &$created, array &$obsolete): void
    {
        $previous = $stored['document_path'] ?? null;
        $file = Arr::pull($data, 'document');
        $remove = Arr::pull($data, 'remove_document', false);
        if ($file) {
            $asset = CareerFileStorage::store($file, 'career-certificates', 'attachment');
            $created[] = $asset['path'];
            $data['document_path'] = $asset['path'];
            $data['document_name'] = $asset['name'];
        } elseif ($previous && ! $remove) {
            $data['document_path'] = $previous;
            $data['document_name'] = $stored['document_name'];
        }
        if ($previous && ($remove || $file)) {
            $obsolete[] = $previous;
        }
    }
}
