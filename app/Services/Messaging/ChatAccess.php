<?php

namespace App\Services\Messaging;

use App\Models\Companies\Company;
use App\Models\Messaging\Conversation;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Support\Facades\Gate;

final class ChatAccess
{
    public const RELATIONS = [
        'employer:id,name,role,is_admin,blocked_at,preferred_locale,is_demo,avatar_asset_id',
        'seeker:id,name,role,is_admin,blocked_at,preferred_locale',
        'jobListing:id,title,slug,company_id,status,moderation_status,is_draft,archived_at,paused_at,expires_at',
        'jobListing.company:id,user_id,name,logo,verified_at',
        'company:id,user_id,name,logo,verified_at',
    ];

    public static function selectedCompany(User $user, ?int $companyId): ?Company
    {
        if (! $user->isEmployer() || $companyId === null) {
            return null;
        }
        $company = CompanyAccess::resolve($user, $companyId);
        abort_unless($company !== null, 403, __('jobboard_messages.company_access_forbidden'));

        return $company;
    }

    public static function permits(User $actor, Conversation $conversation, ?Company $company = null): bool
    {
        if (! Gate::forUser($actor)->allows('view', $conversation)) {
            return false;
        }
        if ($company === null || ! $actor->isEmployer()) {
            return true;
        }

        $bound = $conversation->jobListing->company_id ?? $conversation->company_id;

        return $bound === null
            ? ! $conversation->company_bound && CompanyAccess::isOwner($actor, $company)
            : (int) $bound === (int) $company->id;
    }

    public static function contact(User $actor, Conversation $conversation): User
    {
        return $actor->isEmployer() ? $conversation->seeker : $conversation->employer;
    }

    public static function sendingAllowed(User $actor, Conversation $conversation, ?array $blocks = null): bool
    {
        $contact = self::contact($actor, $conversation);
        $blocks ??= ChatBlocks::state($actor->id, $contact->id);

        return ! $blocks['blocked_by_me'] && ! $blocks['blocked_by_contact']
            && self::permits($actor, $conversation) && self::permits($contact, $conversation);
    }
}
