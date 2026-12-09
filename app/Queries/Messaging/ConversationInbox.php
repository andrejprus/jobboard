<?php

namespace App\Queries\Messaging;

use App\Filters\BooleanSearch;
use App\Models\Messaging\Conversation;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Messaging\ChatAccess;
use App\Services\Messaging\ChatContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class ConversationInbox
{
    /** @return array{Collection<int, Conversation>, array<int, array>} */
    public function for(User $user, ?int $companyId, ?string $search): array
    {
        if (! $user->isEmployer() && ! $user->isSeeker()) {
            return [new Collection, []];
        }

        $search = trim($search ?? '');
        $company = ChatAccess::selectedCompany($user, $companyId);
        $counterpart = $user->isEmployer() ? 'seeker' : 'employer';
        $conversations = Conversation::query()
            ->where($user->isEmployer() ? 'employer_id' : 'seeker_id', $user->id)
            ->when($company !== null, fn (Builder $query) => $query->where(fn (Builder $scope) => $scope
                ->where('company_id', $company->id)->orWhereHas('jobListing', fn (Builder $job) => $job->where('company_id', $company->id))
                ->when(CompanyAccess::isOwner($user, $company), fn (Builder $legacy) => $legacy->orWhere([
                    'company_id' => null, 'job_listing_id' => null, 'company_bound' => false,
                ]))))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->whereHas($counterpart, fn (Builder $person) => BooleanSearch::whereContains($person, 'name', $search))
                ->orWhereHas('jobListing', fn (Builder $job) => BooleanSearch::whereContains($job, 'title', $search))
                ->orWhereHas('messages', fn (Builder $message) => BooleanSearch::whereContains($message, 'content', $search))))
            ->with(ChatAccess::RELATIONS)
            ->with(['messages' => fn ($q) => $q->with('attachments')->latest('id')->limit(1)])
            ->withCount(['messages as unread_count' => fn ($q) => $q->where('sender_id', '!=', $user->id)->whereNull('read_at')])
            ->latest('updated_at')->latest('id')->get()
            ->filter(fn (Conversation $thread) => ChatAccess::permits($user, $thread, $company))
            ->values();
        $contacts = ChatContext::inboxContacts($user, $conversations);

        return [$conversations, $contacts];
    }
}
