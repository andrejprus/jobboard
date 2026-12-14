<?php

namespace App\Http\Controllers\Users\Admin;

use App\Actions\Users\AccessManagedContacts;
use App\Actions\Users\BlockUser;
use App\Actions\Users\ChangeUserRole;
use App\Actions\Users\CreateManagedUser;
use App\Actions\Users\DeleteCandidateAccount;
use App\Actions\Users\ExportUserCatalog;
use App\Actions\Users\NotifyUser;
use App\Actions\Users\ReviewPrivacyRequest;
use App\Actions\Users\RevokeUserSessions;
use App\Actions\Users\UnblockUser;
use App\Actions\Users\UpdateManagedUser;
use App\Enums\Identity\AdminLevel;
use App\Enums\Identity\Cabinet;
use App\Enums\Notifications\NotificationCategory;
use App\Enums\Users\PrivacyRequestStatus;
use App\Enums\Users\UserAdminOperation;
use App\Http\Requests\Administration\SensitiveAccessRequest;
use App\Http\Requests\Users\AdminUserCatalogRequest;
use App\Http\Requests\Users\DestroyManagedUserRequest;
use App\Http\Requests\Users\ExportUserCatalogRequest;
use App\Http\Requests\Users\ManagedUserRequest;
use App\Http\Requests\Users\ResolvePrivacyRequest;
use App\Http\Requests\Users\StoreManagedUserRequest;
use App\Http\Requests\Users\UserAdminAction;
use App\Http\Resources\Users\Admin\ManagedContactsResource;
use App\Http\Resources\Users\Admin\UserAdminDetailResource;
use App\Http\Resources\Users\Admin\UserAdminResource;
use App\Http\Resources\Users\Admin\UserCatalogCsv;
use App\Http\Resources\Users\DeletionReceiptResource;
use App\Http\Resources\Users\PrivacyRequestResource;
use App\Models\Users\User;
use App\Queries\Users\AdminUserDetails;
use App\Services\Users\AdminUsers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class UserController
{
    public function index(AdminUserCatalogRequest $request, AdminUsers $users): AnonymousResourceCollection
    {
        $catalog = $users->paginate($request->validated(), $request->pageSize(), $request->pageNumber());

        return UserAdminResource::collection($catalog['records']->withQueryString())
            ->additional(['meta' => ['role_counts' => $catalog['role_counts']]]);
    }

    public function show(User $user, AdminUserDetails $details): UserAdminDetailResource
    {
        return new UserAdminDetailResource($details($user));
    }

    public function profile(SensitiveAccessRequest $request, User $user, AccessManagedContacts $access): JsonResponse
    {
        $contacts = $access->handle($request->user(), $user, $request->validated('justification'));

        return (new ManagedContactsResource($contacts))->response()->header('Cache-Control', 'no-store');
    }

    public function store(StoreManagedUserRequest $request, CreateManagedUser $create, AdminUserDetails $details): JsonResponse
    {
        $account = $create->handle($request->user(), $request->fields(), Cabinet::from($request->validated('role')));

        return $this->show($account, $details)->response()->setStatusCode(Response::HTTP_CREATED)->header('Cache-Control', 'no-store');
    }

    public function replace(ManagedUserRequest $request, User $user, UpdateManagedUser $update, AdminUserDetails $details): JsonResponse
    {
        $update->handle($request->user(), $user, $request->fields());

        return $this->show($user, $details)->response()->header('Cache-Control', 'no-store');
    }

    public function destroy(DestroyManagedUserRequest $request, User $user, DeleteCandidateAccount $delete): JsonResponse
    {
        $receipt = $delete->handle($request->user(), (int) $request->validated('privacy_request_id'), $request->validated('justification'), $user);

        return (new DeletionReceiptResource($receipt))->response()->header('Cache-Control', 'no-store');
    }

    public function update(
        UserAdminAction $request,
        User $user,
        AdminUserDetails $details,
        BlockUser $block,
        UnblockUser $unblock,
        ChangeUserRole $role,
        RevokeUserSessions $revoke,
        NotifyUser $notify,
    ): UserAdminDetailResource {
        $actor = $request->user();
        $data = $request->operationData();
        match (UserAdminOperation::from($data['action'])) {
            UserAdminOperation::Block => $block->handle($actor, $user, $data['reason']),
            UserAdminOperation::Unblock => $unblock->handle($actor, $user),
            UserAdminOperation::ChangeRole => $role->handle($actor, $user, Cabinet::from($data['role']),
                isset($data['admin_level']) ? AdminLevel::from($data['admin_level']) : null),
            UserAdminOperation::RevokeSessions => $revoke->handle($actor, $user),
            UserAdminOperation::Notify => $notify->handle(
                $actor, $user, $data['title'], $data['message'], $data['notification_key'] ?? null, $data['message_document'] ?? null,
                isset($data['category']) ? NotificationCategory::from($data['category']) : NotificationCategory::System,
            ),
        };

        return new UserAdminDetailResource($details($user));
    }

    public function export(ExportUserCatalogRequest $request, ExportUserCatalog $users, UserCatalogCsv $csv): StreamedResponse
    {
        $catalog = $users->handle($request->user(), $request->validated('justification'), $request->validated('ids'));

        return response()->streamDownload(
            $csv->stream($catalog),
            'jobboard-users.csv',
            ['Content-Type' => 'text/csv', 'Cache-Control' => 'no-store'],
        );
    }

    public function resolvePrivacy(ResolvePrivacyRequest $request, int $privacyRequest, ReviewPrivacyRequest $privacy): PrivacyRequestResource
    {
        $data = $request->validated();
        $entry = $privacy->handle($request->user(), $privacyRequest, PrivacyRequestStatus::from($data['status']), $data['note']);

        return new PrivacyRequestResource($entry);
    }

    public function executeDeletion(SensitiveAccessRequest $request, int $privacyRequest, DeleteCandidateAccount $delete): JsonResponse
    {
        $receipt = $delete->handle($request->user(), $privacyRequest, $request->validated('justification'));

        return (new DeletionReceiptResource($receipt))->response()->header('Cache-Control', 'no-store');
    }
}
