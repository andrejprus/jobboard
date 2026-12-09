<?php

namespace App\Support\Admin;

use App\Models\AuditLog;
use App\Models\Company;
use App\Models\JobListing;
use App\Models\Report;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\BooleanSearch;
use App\Support\Cabinets\SecurityEventType;
use App\Support\Security\SecurityEventRecorder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class AdminUsers
{
    public function catalog(array $filters): Builder
    {
        $query = User::query()->select('users.*')->withCount('applications')->addSelect([
            'reports_count' => Report::query()->selectRaw('count(*)')->where('reportable_type', User::class)->whereColumn('reportable_id', 'users.id'),
            'administrative_actions_count' => AuditLog::query()->selectRaw('count(*)')->where('subject_type', User::class)->whereColumn('subject_id', 'users.id'),
            'jobs_count' => JobListing::query()->selectRaw('count(*)')->join('companies', 'companies.id', '=', 'job_listings.company_id')->whereColumn('companies.user_id', 'users.id'),
        ]);

        if (Schema::hasTable('candidate_profiles')) {
            $query->leftJoin('candidate_profiles', 'candidate_profiles.user_id', '=', 'users.id')->addSelect('candidate_profiles.data as profile_data');
            foreach (['country', 'locale'] as $field) {
                if (isset($filters[$field])) {
                    $query->where("candidate_profiles.data->{$field}", $filters[$field]);
                }
            }
        }

        if ($search = $filters['search'] ?? null) {
            $query->where(function (Builder $q) use ($search) {
                BooleanSearch::whereContains($q, 'users.name', $search);
                BooleanSearch::whereContains($q, 'users.email', $search, 'or');
                if (ctype_digit($search)) {
                    $q->orWhere('users.id', (int) $search);
                }
            });
        }

        match ($filters['role'] ?? null) {
            'candidate' => $query->candidates(),
            'employer' => $query->employers(),
            'admin' => $query->where('is_admin', true),
            default => null,
        };

        match ($filters['status'] ?? null) {
            'active' => $query->whereNull('blocked_at'),
            'blocked' => $query->whereNotNull('blocked_at'),
            default => null,
        };

        $column = match ($filters['sort'] ?? 'created_at') {
            'id' => 'users.id',
            'name' => 'users.name',
            'email' => 'users.email',
            'status' => 'users.blocked_at',
            default => 'users.created_at',
        };

        return $query->orderBy($column, $filters['direction'] ?? 'desc')->latest('users.id');
    }

    public function change(User $actor, User $target, array $data, AuditLogger $audit, SecurityEventRecorder $security): void
    {
        $action = $data['action'];

        if ($action === 'role' || $target->isAdmin()) {
            Gate::forUser($actor)->authorize('admin.users.roles');
        }

        abort_if($actor->is($target) && in_array($action, ['role', 'block', 'revoke_sessions'], true), 403);

        DB::transaction(function () use ($actor, $target, $data, $audit, $security, $action) {
            $target->refresh();
            $meta = match ($action) {
                'block' => $this->block($target, $data['reason']),
                'unblock' => $this->updateBlock($target, null),
                'role' => $this->changeRole($target, $data),
                'revoke_sessions' => $this->revoke($target),
                'notify' => $this->notify($target, $data),
            };

            $audit->record("user.{$action}", $target, $meta);
            $event = match ($action) {
                'block' => SecurityEventType::AccountBlocked,
                'unblock' => SecurityEventType::AccountUnblocked,
                'revoke_sessions' => SecurityEventType::TokenRevoked,
                default => null,
            };
            if ($event) {
                $security->record($event, $target, meta: ['administrator_id' => $actor->id]);
            }
        }, 3);
    }

    public function sessionSummary(User $user): array
    {
        if (config('session.driver') !== 'database') {
            return ['available' => false, 'sessions' => []];
        }

        $sessions = DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
            ->where('user_id', $user->id)
            ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->timestamp)
            ->orderByDesc('last_activity')->limit(50)->get(['last_activity']);

        return [
            'available' => true,
            'sessions' => $sessions->map(fn ($row) => ['last_activity_at' => gmdate(DATE_ATOM, $row->last_activity)]),
        ];
    }

    public function linkedCompanies(User $user): array
    {
        $companies = Company::query()->where('user_id', $user->id);
        if (Schema::hasTable('company_members')) {
            $companies->orWhereIn('id', DB::table('company_members')->where('user_id', $user->id)->select('company_id'));
        }

        return $companies->orderBy('name')->limit(50)->get(['id', 'name'])->toArray();
    }

    private function block(User $target, string $reason): array
    {
        if ($target->isAdmin() && $target->admin_level?->value === 'owner') {
            $this->requireAnotherActiveOwner($target);
        }

        return [...$this->updateBlock($target, $reason), ...$this->revoke($target)];
    }

    private function updateBlock(User $target, ?string $reason): array
    {
        $before = $target->isBlocked();
        $target->forceFill(['blocked_at' => $reason === null ? null : now(), 'blocked_reason' => $reason])->save();

        return ['before_blocked' => $before, 'after_blocked' => $target->isBlocked(), 'reason' => $reason];
    }

    private function changeRole(User $target, array $data): array
    {
        if ($target->isAdmin() && $target->admin_level?->value === 'owner' && ($data['admin_level'] ?? null) !== 'owner') {
            $this->requireAnotherActiveOwner($target);
        }

        $before = ['role' => $target->cabinet(), 'level' => $target->admin_level?->value];
        $admin = $data['role'] === 'admin';
        if (! $admin && $data['role'] === 'candidate' && $this->linkedCompanies($target) !== []) {
            throw ValidationException::withMessages(['role' => ['Remove active company assignments before changing this account to a candidate.']]);
        }

        $target->forceFill([
            'is_admin' => $admin,
            'admin_level' => $admin ? $data['admin_level'] : null,
            'role' => $admin ? $target->role : ($data['role'] === 'candidate' ? 'seeker' : 'employer'),
        ])->save();

        return [
            'before' => $before,
            'after' => ['role' => $target->cabinet(), 'level' => $target->admin_level?->value],
            ...$this->revoke($target),
        ];
    }

    private function requireAnotherActiveOwner(User $target): void
    {
        $anotherOwner = User::query()->where('is_admin', true)->where('admin_level', 'owner')
            ->whereNull('blocked_at')->whereKeyNot($target->id)->exists();

        abort_unless($anotherOwner, 409, 'At least one active owner is required.');
    }

    private function revoke(User $target): array
    {
        $sessions = null;
        if (config('session.driver') === 'database') {
            $sessions = DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
                ->where('user_id', $target->id)->delete();
        }

        return ['credentials_revoked' => $target->tokens()->delete(), 'sessions_ended' => $sessions];
    }

    private function notify(User $target, array $data): array
    {
        $id = DB::table('cabinet_notifications')->insertGetId([
            'user_id' => $target->id, 'title' => $data['title'], 'message' => $data['message'],
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['notification_id' => $id];
    }
}
