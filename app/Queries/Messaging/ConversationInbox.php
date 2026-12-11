<?php

namespace App\Queries\Messaging;

use App\Filters\BooleanSearch;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Messaging\Conversation;
use App\Models\Messaging\Message;
use App\Models\Users\User;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Messaging\ChatAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\CursorPaginator;

final class ConversationInbox
{
    private const RELATIONS = [
        'employer:id,name,role,is_admin,is_demo,avatar_asset_id',
        'seeker:id,name',
        'jobListing:id,title,slug,company_id',
        'jobListing.company:id,name,logo,verified_at',
        'company:id,name,logo,verified_at',
    ];

    public function prepareSummary(Conversation $conversation): void
    {
        $conversation->loadMissing(['employer:id,name,role,is_admin,is_demo,avatar_asset_id', 'seeker:id,name', 'jobListing:id,title,slug']);
    }

    /** @return CursorPaginator<int, Conversation> */
    public function paginate(User $user, ?int $companyId, ?string $search, int $limit, ?string $cursor): CursorPaginator
    {
        $search = trim($search ?? '');
        $counterpart = $user->isEmployer() ? 'seeker' : 'employer';

        return $this->visibleTo($user, $companyId)
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->whereHas($counterpart, fn (Builder $person) => BooleanSearch::whereContains($person, 'name', $search))
                ->orWhereHas('jobListing', fn (Builder $job) => BooleanSearch::whereContains($job, 'title', $search))
                ->orWhereHas('company', fn (Builder $company) => BooleanSearch::whereContains($company, 'name', $search))
                ->orWhereHas('jobListing.company', fn (Builder $company) => BooleanSearch::whereContains($company, 'name', $search))
                ->orWhereHas('messages', fn (Builder $message) => BooleanSearch::whereContains($message, 'content', $search))))
            ->select(['id', 'employer_id', 'seeker_id', 'company_id', 'job_listing_id', 'created_at', 'updated_at'])
            ->with(self::RELATIONS)
            ->with(['messages' => fn ($messages) => $messages
                ->select(['id', 'conversation_id', 'sender_id', 'content', 'created_at', 'updated_at', 'read_at'])
                ->with('attachments:id,message_id,name,mime,size_bytes,position')->latest('id')->limit(1)])
            ->withCount(['messages as unread_count' => fn ($q) => $q->where('sender_id', '!=', $user->id)->whereNull('read_at')])
            ->latest('updated_at')->orderByDesc('id')->cursorPaginate($limit, cursor: $cursor);
    }

    public function unread(User $user, ?int $companyId, bool $includeUnbound = true): int
    {
        return Message::query()->whereIn('conversation_id', $this->visibleTo($user, $companyId, $includeUnbound)->select('id'))
            ->where('sender_id', '!=', $user->id)->whereNull('read_at')->count();
    }

    /** @return Builder<Conversation> */
    private function visibleTo(User $user, ?int $companyId, bool $includeUnbound = true): Builder
    {
        $threads = Conversation::query();
        if ($user->isBlocked() || (! $user->isEmployer() && ! $user->isSeeker())) {
            return $threads->whereKey([]);
        }
        if ($user->isSeeker()) {
            return $threads->where('seeker_id', $user->id);
        }

        $company = ChatAccess::selectedCompany($user, $companyId);
        $companyKey = (new Company)->getQualifiedKeyName();
        $job = new JobListing;
        $threadCompany = $threads->getModel()->qualifyColumn('company_id');

        return $threads->where('employer_id', $user->id)->where(fn (Builder $owned) => $owned
            ->whereHas('jobListing', fn (Builder $listings) => $listings
                ->whereExists(CompanyAccess::permittedCompanyIds($user, CompanyAccess::JOBS_VIEW, $job->getQualifiedKeyName())
                    ->whereColumn($companyKey, $job->qualifyColumn('company_id')))
                ->when($company, fn (Builder $filtered) => $filtered->where('company_id', $company->id))
                ->where(fn (Builder $binding) => $binding->whereNull($threadCompany)
                    ->orWhereColumn($threadCompany, $job->qualifyColumn('company_id'))))
            ->orWhere(fn (Builder $withoutJob) => $withoutJob->whereDoesntHave('jobListing')
                ->where(fn (Builder $direct) => $direct
                    ->where(fn (Builder $bound) => $bound
                        ->whereExists(CompanyAccess::permittedCompanyIds($user, CompanyAccess::CANDIDATES_SEARCH)
                            ->whereColumn($companyKey, $threadCompany))
                        ->when($company, fn (Builder $filtered) => $filtered->where('company_id', $company->id)))
                    ->when($includeUnbound && ($company === null || CompanyAccess::isOwner($user, $company)), fn (Builder $legacy) => $legacy
                        ->orWhere(fn (Builder $unbound) => $unbound->whereNull('company_id')->where('company_bound', false))))));
    }
}
