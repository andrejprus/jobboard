<?php

namespace App\Support\Chat;

use App\Models\Company;
use App\Models\Conversation;
use App\Models\User;
use App\Support\Companies\CompanyAccess;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class ChatAccess
{
    public const RELATIONS = [
        'employer:id,name,role,is_admin,blocked_at',
        'seeker:id,name,role,is_admin,blocked_at',
        'jobListing:id,title,slug,company_id,status',
        'jobListing.company:id,user_id,name,logo,verified_at',
        'company:id,user_id,name,logo,verified_at',
    ];

    public static function selectedCompany(Request $request): ?Company
    {
        $filter = $request->validate(['company_id' => ['nullable', 'integer', 'min:1']]);
        if (! $request->user()->isEmployer() || ! isset($filter['company_id'])) {
            return null;
        }
        $company = CompanyAccess::resolve($request->user(), (int) $filter['company_id']);
        abort_unless($company, 403, 'You do not have access to this company.');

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

        $bound = $conversation->jobListing?->company_id ?? $conversation->company_id;

        return $bound === null
            ? ! $conversation->company_bound && CompanyAccess::isOwner($actor, $company)
            : (int) $bound === (int) $company->id;
    }

    public static function require(Request $request, Conversation $conversation): void
    {
        $conversation->loadMissing(self::RELATIONS);
        if (! self::permits($request->user(), $conversation, self::selectedCompany($request))) {
            throw new HttpResponseException(response()->json(['message' => 'You are not part of this conversation.'], 403));
        }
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
