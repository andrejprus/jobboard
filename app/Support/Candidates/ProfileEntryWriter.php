<?php

namespace App\Support\Candidates;

use App\Models\Candidate\ProfileEntry;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ProfileEntryWriter
{
    public static function save(User $user, ProfileEntry $entry, array $input): void
    {
        $type = $entry->type;
        $changes = ProfileInput::entry($type, $input);
        $createdPaths = [];

        try {
            $obsolete = DB::transaction(function () use ($user, $entry, $type, $changes, &$createdPaths) {
                if ($entry->exists) {
                    $entry->refresh();
                }
                $stored = $entry->data ?? [];
                $rules = ProfileSchema::entryRules($type);
                if ($type === 'work' && $entry->exists && empty($stored['starts_at']) && ! array_key_exists('starts_at', $changes)) {
                    $rules['starts_at'] = 'nullable|date_format:Y-m-d';
                }
                if ($type === 'skill' && $entry->exists && (int) ($stored['skill_id'] ?? 0) === (int) ($changes['skill_id'] ?? $stored['skill_id'] ?? 0)) {
                    $rules['skill_id'] = 'required|integer|exists:skills,id';
                }
                $data = Validator::make(array_replace($stored, $changes), $rules)->validate();
                $data = ProfileTaxonomy::withLocation($data, $changes, $stored);
                self::validateDates($type, $data);
                self::validateLinks($user, $data);
                self::validateIdentity($entry, $data, $stored);

                $obsolete = [];
                if ($type === 'certificate') {
                    self::certificate($data, $stored, $createdPaths, $obsolete);
                } elseif ($type === 'portfolio') {
                    self::portfolio($data, $stored, $createdPaths, $obsolete);
                }
                $entry->data = $data;
                $entry->save();

                if ($type === 'skill') {
                    $user->skills()->syncWithoutDetaching([$data['skill_id']]);
                    $previous = $stored['skill_id'] ?? null;
                    if ($previous && (int) $previous !== (int) $data['skill_id']) {
                        self::detachUnusedSkill($user, (int) $previous);
                    }
                }

                return $obsolete;
            });
        } catch (Throwable $exception) {
            foreach ($createdPaths as $path) {
                ProfileAssets::remove($path);
            }
            if ($exception instanceof ValidationException) {
                throw ProfileInput::entryErrors($type, $exception->errors());
            }
            if ($exception instanceof UniqueConstraintViolationException && in_array($type, ['skill', 'language'], true)) {
                throw ValidationException::withMessages([$type === 'skill' ? 'skill_id' : 'language_code' => 'This entry is already on your profile.']);
            }
            throw $exception;
        }

        foreach ($obsolete as $path) {
            ProfileAssets::remove($path);
        }
    }

    public static function destroy(User $user, ProfileEntry $entry): void
    {
        $paths = DB::transaction(function () use ($user, $entry) {
            $entry->refresh();
            $data = $entry->data;
            $entry->delete();

            if ($entry->type === 'skill' && isset($data['skill_id'])) {
                self::detachUnusedSkill($user, (int) $data['skill_id']);
            }
            $field = match ($entry->type) {
                'certificate' => 'certificate_id',
                'portfolio' => 'portfolio_id',
                default => null,
            };
            if ($field !== null) {
                ProfileEntry::query()->where('user_id', $user->id)->where('data->'.$field, $entry->id)
                    ->update(['data->'.$field => null]);
            }

            return [
                $data['document_path'] ?? null, ...array_column($data['attachment_files'] ?? [], 'path'),
            ];
        }, attempts: 3);

        foreach ($paths as $path) {
            ProfileAssets::remove($path);
        }
    }

    private static function validateDates(string $type, array &$data): void
    {
        $dateFields = match ($type) {
            'work' => ['starts_at', 'ends_at', 'current'],
            'education' => ['starts_at', 'ends_at', 'ongoing'],
            'certificate' => ['issued_at', 'expires_at', 'does_not_expire'],
            default => null,
        };
        if ($dateFields === null) {
            return;
        }

        [$start, $end, $ongoing] = $dateFields;
        if ($data[$ongoing] ?? false) {
            $data[$end] = null;
        } elseif (! empty($data[$end]) && (empty($data[$start]) || $data[$end] < $data[$start])) {
            throw ValidationException::withMessages([$end => 'The end date must be on or after the start date.']);
        }
    }

    private static function validateLinks(User $user, array $data): void
    {
        foreach (['certificate_id' => 'certificate', 'portfolio_id' => 'portfolio'] as $field => $type) {
            if (isset($data[$field]) && ! ProfileEntry::query()->where('user_id', $user->id)->where('type', $type)->whereKey($data[$field])->exists()) {
                throw ValidationException::withMessages([$field => 'Choose an entry from your profile.']);
            }
        }
    }

    private static function validateIdentity(ProfileEntry $entry, array &$data, array $stored): void
    {
        if (! in_array($entry->type, ['language', 'skill'], true)) {
            return;
        }

        $sameType = ProfileEntry::query()->where('user_id', $entry->user_id)->where('type', $entry->type)
            ->when($entry->exists, fn ($query) => $query->whereKeyNot($entry->id));

        if ($entry->type === 'skill') {
            $id = (int) $data['skill_id'];
            $data['skill_id'] = $id;
            $entry->unique_key = (string) $id;
            if ($sameType->whereRaw("CAST(json_extract(data, '$.skill_id') AS INTEGER) = ?", [$id])->exists()) {
                throw ValidationException::withMessages(['skill_id' => 'This skill is already on your profile.']);
            }

            return;
        }

        $code = $data['language_code'] ?? null;
        if ($code !== null) {
            $language = ProfileTaxonomy::reference('languages', $code);
            if (! $language && $code !== ($stored['language_code'] ?? null)) {
                throw ValidationException::withMessages(['language_code' => 'Choose an active language.']);
            }
            $data['language'] = $language?->name ?? $stored['language'] ?? $code;
        }
        $language = mb_strtolower($data['language']);
        $entry->unique_key = $code ?? $language;
        if ($sameType->where(function ($query) use ($code, $language) {
            $query->whereRaw("LOWER(json_extract(data, '$.language')) IN (?, ?)", [$language, $code ?? $language]);
            if ($code !== null) {
                $query->orWhereRaw("LOWER(json_extract(data, '$.language_code')) = ?", [$code]);
            }
        })->exists()) {
            throw ValidationException::withMessages(['language_code' => 'This language is already on your profile.']);
        }
    }

    private static function certificate(array &$data, array $stored, array &$created, array &$obsolete): void
    {
        $previous = $stored['document_path'] ?? null;
        $file = Arr::pull($data, 'document');
        $remove = Arr::pull($data, 'remove_document', false);
        if ($file) {
            $asset = ProfileAssets::store($file, 'career-certificates', 'attachment');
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
            throw ValidationException::withMessages(['attachments' => 'Keep up to eight attachments per project.']);
        }
        if ($image) {
            $asset = ProfileAssets::store($image, 'career-portfolio', 'image');
            $created[] = $asset['path'];
            $assets[] = $asset;
        }
        foreach ($files as $file) {
            $asset = ProfileAssets::store($file, 'career-portfolio', 'attachment');
            $created[] = $asset['path'];
            $assets[] = $asset;
        }
        $data['attachment_files'] = $assets;
    }

    private static function detachUnusedSkill(User $user, int $skill): void
    {
        if (! ProfileEntry::query()->where('user_id', $user->id)->where('type', 'skill')
            ->whereRaw("CAST(json_extract(data, '$.skill_id') AS INTEGER) = ?", [$skill])->exists()) {
            $user->skills()->detach($skill);
        }
    }
}
