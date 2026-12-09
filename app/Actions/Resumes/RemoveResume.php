<?php

namespace App\Actions\Resumes;

use App\Models\Resumes\Resume;
use App\Models\Users\User;
use Illuminate\Support\Facades\DB;

final class RemoveResume
{
    public function __invoke(Resume $resume): void
    {
        DB::transaction(function () use ($resume) {
            User::query()->lockForUpdate()->findOrFail($resume->user_id);
            $current = Resume::query()->where('user_id', $resume->user_id)->lockForUpdate()->findOrFail($resume->id);
            $current->grants()->delete();
            $current->delete();
            if ($current->is_primary) {
                Resume::query()->where('user_id', $current->user_id)->latest('updated_at')->orderByDesc('id')
                    ->first()?->update(['is_primary' => true]);
            }
        }, attempts: 3);
    }
}
