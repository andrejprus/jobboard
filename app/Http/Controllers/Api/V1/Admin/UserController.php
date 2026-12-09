<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Requests\Admin\AdminFilters;
use App\Http\Requests\Admin\ResolvePrivacyRequest;
use App\Http\Requests\Admin\SensitiveAccessRequest;
use App\Http\Requests\Admin\UserAdminAction;
use App\Http\Resources\Admin\UserAdminResource;
use App\Models\User;
use App\Support\Admin\AdminHistory;
use App\Support\Admin\AdminUsers;
use App\Support\Audit\AuditLogger;
use App\Support\Security\SecurityEventRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class UserController
{
    public function index(AdminFilters $request, AdminUsers $users): AnonymousResourceCollection
    {
        return UserAdminResource::collection($users->catalog($request->validated())->paginate($request->pageSize())->withQueryString());
    }

    public function show(Request $request, User $user, AdminUsers $users): JsonResponse
    {
        return response()->json(['data' => [
            ...(new UserAdminResource($users->catalog([])->whereKey($user->id)->firstOrFail()))->resolve($request),
            'history' => AdminHistory::for($user, ['user', 'candidate']),
            'companies' => $users->linkedCompanies($user),
            'active_sessions' => $users->sessionSummary($user),
            'privacy_requests' => DB::table('candidate_privacy_requests')->where('user_id', $user->id)
                ->latest('id')->limit(30)->get(['id', 'kind', 'status', 'resolution_note', 'created_at', 'updated_at']),
        ]]);
    }

    public function update(UserAdminAction $request, User $user, AdminUsers $users, AuditLogger $audit, SecurityEventRecorder $security): JsonResponse
    {
        $users->change($request->user(), $user, $request->validated(), $audit, $security);

        return $this->show($request, $user, $users);
    }

    public function export(SensitiveAccessRequest $request, AuditLogger $audit): StreamedResponse
    {
        $data = $request->validated();
        $audit->recordSensitive('user.catalog_exported', null, $data['justification']);

        return response()->streamDownload(function () {
            $stream = fopen('php://output', 'w');
            fputcsv($stream, ['ID', 'Name', 'Email', 'Role', 'Status', 'Registration'], escape: '');
            foreach (User::query()->lazyById(500) as $user) {
                fputcsv($stream, [
                    $user->id, $this->spreadsheetSafe($user->name), $this->spreadsheetSafe($user->email), $user->cabinet(),
                    $user->isBlocked() ? 'blocked' : 'active', $user->created_at?->toISOString(),
                ], escape: '');
            }
            fclose($stream);
        }, 'jobboard-users.csv', ['Content-Type' => 'text/csv', 'Cache-Control' => 'no-store']);
    }

    public function resolvePrivacy(ResolvePrivacyRequest $request, int $privacyRequest, AuditLogger $audit): JsonResponse
    {
        $data = $request->validated();

        $entry = DB::transaction(function () use ($request, $privacyRequest, $data, $audit) {
            $entry = DB::table('candidate_privacy_requests')->where('id', $privacyRequest)->first();
            abort_if($entry === null, 404);

            $changed = DB::table('candidate_privacy_requests')->where('id', $privacyRequest)->where('status', 'pending')->update([
                'status' => $data['status'], 'resolved_by' => $request->user()->id,
                'resolution_note' => $data['note'], 'updated_at' => now(),
            ]);
            abort_unless($changed === 1, 409, __('admin_validation.privacy_request_already_resolved'));

            $audit->record('user.privacy_request_resolved', User::find($entry->user_id), [
                'request_id' => $privacyRequest, 'kind' => $entry->kind, 'status' => $data['status'],
            ]);

            return DB::table('candidate_privacy_requests')->where('id', $privacyRequest)->first(['id', 'kind', 'status', 'resolution_note']);
        }, 3);

        return response()->json(['data' => $entry]);
    }

    private function spreadsheetSafe(string $value): string
    {
        return preg_match('/^[\x00-\x20]*[=+\-@]/', $value) === 1 ? "'".$value : $value;
    }
}
