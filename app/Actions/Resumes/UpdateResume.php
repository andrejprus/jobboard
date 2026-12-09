<?php

namespace App\Actions\Resumes;

use App\Models\Resumes\Resume;
use App\Models\Users\User;
use Illuminate\Support\Facades\DB;

final class UpdateResume
{
    public function __invoke(Resume $resume, array $data): Resume
    {
        if (array_key_exists('is_default', $data)) {
            $data['is_primary'] = $data['is_default'];
            unset($data['is_default']);
        }
        if (isset($data['visibility'])) {
            $data['visibility'] = Resume::canonicalVisibility($data['visibility']);
        }

        return DB::transaction(function () use ($resume, $data) {
            User::query()->lockForUpdate()->findOrFail($resume->user_id);
            $current = Resume::query()->where('user_id', $resume->user_id)->lockForUpdate()->findOrFail($resume->id);
            if (! empty($data['is_primary'])) {
                Resume::query()->where('user_id', $resume->user_id)->whereKeyNot($resume->id)->where('is_primary', true)->update(['is_primary' => false]);
            }
            if (isset($data['visibility']) && ! in_array($data['visibility'], Resume::DISCOVERABLE, true)) {
                $current->grants()->delete();
            }
            $current->update($data);

            return $current;
        }, attempts: 3);
    }
}
