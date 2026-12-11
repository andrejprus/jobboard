<?php

namespace App\Actions\CandidateProfiles;

use App\Data\CandidateProfiles\ProfileEntryChanges;
use App\Filters\BooleanSearch;
use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\Users\User;
use App\Rules\CandidateProfiles\ProfileSchema;
use App\Rules\CandidateProfiles\ProfileTaxonomy;
use App\Rules\CandidateProfiles\ValidEmploymentPeriod;
use App\Services\Certifications\CertificationEntry;
use App\Services\Integrations\CareerFileStorage;
use App\Services\Skills\ProfileSkills;
use App\Support\CandidateProfiles\ProfileEvidence;
use App\Support\CandidateProfiles\ProfileInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ProfileEntryWriter
{
    public function create(User $user, string $type, ProfileEntryChanges $changes): ProfileEntry
    {
        $entry = new ProfileEntry(['type' => $type, 'user_id' => $user->id]);
        $this->save($user, $entry, $changes);

        return $entry;
    }

    public function save(User $user, ProfileEntry $entry, ProfileEntryChanges $changes): void
    {
        $type = $entry->type;
        $createdPaths = [];

        try {
            $obsolete = DB::transaction(function () use ($user, $entry, $type, $changes, &$createdPaths) {
                if ($entry->exists) {
                    $entry->refresh();
                }
                $stored = $entry->data ?? [];
                $data = $changes->applyTo($stored);
                $errors = ProfileTaxonomy::catalogErrors($data, ProfileSchema::ENTRY_CATALOGS);
                if ($errors !== []) {
                    throw ValidationException::withMessages($errors);
                }
                $data = ProfileTaxonomy::withLocation($data, $changes->fields, $stored, inferRegion: in_array($type, ['work', 'education'], true));
                $data = ValidEmploymentPeriod::normalize($type, $data);
                self::validateLinks($user, $type, $data);
                self::validateIdentity($entry, $data, $stored);

                $obsolete = [];
                if ($type === 'certificate') {
                    CertificationEntry::mergeDocument($data, $stored, $createdPaths, $obsolete);
                } elseif ($type === 'portfolio') {
                    self::portfolio($data, $stored, $createdPaths, $obsolete);
                }
                $entry->data = $data;
                $entry->save();

                if ($type === 'skill') {
                    $user->skills()->syncWithoutDetaching([$data['skill_id']]);
                    $previous = $stored['skill_id'] ?? null;
                    if ($previous && (int) $previous !== (int) $data['skill_id']) {
                        ProfileSkills::detachUnused($user, (int) $previous);
                    }
                }

                return $obsolete;
            });
        } catch (Throwable $exception) {
            foreach ($createdPaths as $path) {
                CareerFileStorage::remove($path);
            }
            if ($exception instanceof ValidationException) {
                throw ProfileInput::entryErrors($type, $exception->errors());
            }
            if ($exception instanceof UniqueConstraintViolationException && in_array($type, ['skill', 'language'], true)) {
                throw ValidationException::withMessages([$type === 'skill' ? 'skill_id' : 'language_code' => __('career_validation.duplicate_entry')]);
            }
            throw $exception;
        }

        foreach ($obsolete as $path) {
            CareerFileStorage::remove($path);
        }
    }

    public function destroy(User $user, ProfileEntry $entry): void
    {
        $paths = DB::transaction(function () use ($user, $entry) {
            $entry->refresh();
            $data = $entry->data;
            $entry->delete();

            if ($entry->type === 'skill' && isset($data['skill_id'])) {
                ProfileSkills::detachUnused($user, (int) $data['skill_id']);
            }
            foreach (ProfileEvidence::GROUPS as $field => [$legacy, $type]) {
                if ($entry->type === $type) {
                    self::unlinkEvidence($entry, $field, $legacy);
                }
            }

            return [
                $data['document_path'] ?? null, ...array_column($data['attachment_files'] ?? [], 'path'),
            ];
        }, attempts: 3);

        foreach ($paths as $path) {
            CareerFileStorage::remove($path);
        }
    }

    private static function validateLinks(User $user, string $type, array &$data): void
    {
        if ($type === 'skill') {
            foreach (ProfileEvidence::GROUPS as $field => [$legacy]) {
                $data[$field] = ProfileEvidence::ids($data, $field, $legacy);
                $data[$legacy] = $data[$field][0] ?? null;
            }
        }
        $links = ProfileEvidence::links($type, $data);
        if ($links === []) {
            return;
        }

        $entries = ProfileEntry::query()->where('user_id', $user->id)
            ->whereKey(array_values(array_unique(array_column($links, 0))))->pluck('type', 'id');
        $errors = [];
        foreach ($links as $field => [$id, $target]) {
            if ($entries->get($id) !== $target) {
                $errors[$field] = __('career_validation.profile_link');
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private static function unlinkEvidence(ProfileEntry $entry, string $field, string $legacy): void
    {
        $id = (int) $entry->id;
        $entries = ProfileEntry::query()->where('user_id', $entry->user_id)
            ->where(static fn (Builder $linked) => $linked->whereNotNull('data->'.$legacy)
                ->orWhere(static fn (Builder $skills) => $skills->where('type', 'skill')->whereNotNull('data->'.$field)));

        $entries->select(['id', 'type', 'user_id', 'data'])->chunkById(100, static function (Collection $batch) use ($field, $id, $legacy): void {
            $updates = [];
            foreach ($batch as $linked) {
                $data = $linked->data;
                $evidence = $linked->type === 'skill' ? ($data[$field] ?? []) : [];
                if (in_array($id, array_map('intval', (array) $evidence), true)) {
                    $data[$field] = array_values(array_filter((array) $evidence,
                        static fn (mixed $value): bool => $value !== null && (int) $value !== $id));
                    $data[$legacy] = $data[$field][0] ?? null;
                }
                if ((int) ($data[$legacy] ?? 0) === $id) {
                    $data[$legacy] = null;
                }
                if ($data !== $linked->data) {
                    $linked->data = $data;
                    $updates[] = $linked->getAttributes();
                }
            }

            ProfileEntry::query()->upsert($updates, ['id'], ['data']);
        });
    }

    private static function validateIdentity(ProfileEntry $entry, array &$data, array $stored): void
    {
        if ($entry->type === 'skill') {
            ProfileSkills::setIdentity($entry, $data);

            return;
        }
        if ($entry->type !== 'language') {
            return;
        }

        $sameType = ProfileEntry::query()->where('user_id', $entry->user_id)->where('type', 'language')
            ->when($entry->exists, fn ($query) => $query->whereKeyNot($entry->id));

        $code = $data['language_code'] ?? null;
        if ($code !== null) {
            $language = ProfileTaxonomy::reference('languages', $code);
            if (! $language && $code !== ($stored['language_code'] ?? null)) {
                throw ValidationException::withMessages(['language_code' => __('career_validation.inactive_language')]);
            }
            $data['language'] = $language->name ?? $stored['language'] ?? $code;
        }
        $language = mb_strtolower($data['language']);
        $entry->unique_key = $code ?? $language;
        if ($sameType->where(function (Builder $query) use ($code, $language): void {
            BooleanSearch::whereCaseInsensitiveEquals($query, 'data->language', $language);
            if ($code !== null) {
                BooleanSearch::whereCaseInsensitiveEquals($query, 'data->language', $code, 'or');
                BooleanSearch::whereCaseInsensitiveEquals($query, 'data->language_code', $code, 'or');
            }
        })->exists()) {
            throw ValidationException::withMessages(['language_code' => __('career_validation.duplicate_language')]);
        }
    }

    private static function portfolio(array &$data, array $stored, array &$created, array &$obsolete): void
    {
        $remove = Arr::pull($data, 'remove_asset_ids', []) ?? [];
        $removeImage = Arr::pull($data, 'remove_image', false);
        $image = Arr::pull($data, 'image');
        $files = Arr::pull($data, 'attachments', []) ?? [];
        $assets = [];

        foreach ($stored['attachment_files'] ?? [] as $asset) {
            if (in_array($asset['id'], $remove, true) || (($image || $removeImage) && $asset['kind'] === 'image')) {
                $obsolete[] = $asset['path'];
            } else {
                $assets[] = $asset;
            }
        }
        $existing = count(array_filter($assets, fn (array $asset) => $asset['kind'] === 'attachment'));
        if ($existing + count($files) > 8) {
            throw ValidationException::withMessages(['attachments' => __('career_validation.attachment_limit', ['max' => 8])]);
        }
        if ($image) {
            $asset = CareerFileStorage::store($image, 'career-portfolio', 'image');
            $created[] = $asset['path'];
            $assets[] = $asset;
        }
        foreach ($files as $file) {
            $asset = CareerFileStorage::store($file, 'career-portfolio', 'attachment');
            $created[] = $asset['path'];
            $assets[] = $asset;
        }
        $data['attachment_files'] = $assets;
    }
}
