<?php

namespace App\Services\Messaging;

use App\Models\Applications\Application;
use App\Models\Companies\Company;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\Messaging\Conversation;
use App\Models\Users\User;
use App\Services\Applications\Applications;
use App\Services\CandidateProfiles\ProfileAssets;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Settings\CandidateVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;

final class ChatContext
{
    public static function for(User $actor, Conversation $conversation): array
    {
        $contact = self::contact($actor, $conversation);
        $blocks = ChatBlocks::state($actor->id, $contact['id']);
        $job = $conversation->jobListing;
        $company = $job?->company ?? $conversation->company;

        return [
            'blocked_by_me' => $blocks['blocked_by_me'],
            'sending_allowed' => ChatAccess::sendingAllowed($actor, $conversation, $blocks),
            'contact' => $contact,
            'company' => $company ? [...$company->only(['id', 'name']), 'logo' => self::safeUrl($company->logo)] : null,
            'job' => $job ? [...$job->only(['id', 'title', 'slug']), 'is_public' => $job->isPubliclyVisible()] : null,
            'candidate' => self::candidate($actor, $company, $conversation->seeker_id),
            'application' => self::application($actor, $conversation),
        ];
    }

    /** @return array{id: int}|null */
    private static function candidate(User $actor, ?Company $company, int $candidateId): ?array
    {
        if (! $actor->isEmployer() || ! $company || ! CompanyAccess::allows($actor, $company, CompanyAccess::CANDIDATES_SEARCH)
            || ! CandidateVisibility::query($company, $actor)->whereKey($candidateId)->exists()) {
            return null;
        }

        return ['id' => $candidateId];
    }

    public static function contact(User $actor, Conversation $conversation): array
    {
        $contact = ChatAccess::contact($actor, $conversation);
        $company = $conversation->jobListing?->company ?? $conversation->company;
        $avatar = null;
        if ($actor->isEmployer() && $company && CompanyAccess::allows($actor, $company, CompanyAccess::CANDIDATES_SEARCH)) {
            $profile = self::visibleAvatars($company)->whereKey($contact->id)->toBase()->first();
            $avatar = self::avatar((array) $profile, $contact->id, $company->id);
        } elseif ($actor->isSeeker()) {
            $avatar = self::safeUrl($company?->logo);
        }

        return [...$contact->only(['id', 'name']), 'avatar_url' => $avatar];
    }

    /**
     * Resolve avatars in one batched statement for the visible inbox page.
     *
     * @param  SupportCollection<int, Conversation>  $conversations
     * @return array<int, array>
     */
    public static function inboxContacts(User $actor, SupportCollection $conversations): array
    {
        if ($actor->isSeeker()) {
            return $conversations->mapWithKeys(fn (Conversation $thread) => [$thread->id => self::contact($actor, $thread)])->all();
        }

        $companyFor = static fn (Conversation $thread) => $thread->jobListing?->company ?? $thread->company;
        $threadsByCompany = $conversations->groupBy(static fn (Conversation $thread) => $companyFor($thread)?->id);
        $avatars = self::inboxAvatars($actor, $threadsByCompany, $companyFor);
        $contacts = [];
        foreach ($threadsByCompany as $threads) {
            $company = $companyFor($threads->first());
            foreach ($threads as $thread) {
                $contact = $thread->seeker;
                $profile = $company ? $avatars->get($company->id)?->get($contact->id) : null;
                $contacts[$thread->id] = [
                    ...$contact->only(['id', 'name']),
                    'avatar_url' => $profile ? self::avatar((array) $profile, $contact->id, $company->id) : null,
                ];
            }
        }

        return $contacts;
    }

    private static function inboxAvatars(User $actor, SupportCollection $threadsByCompany, \Closure $companyFor): SupportCollection
    {
        $ids = $threadsByCompany->keys()->filter()->values()->all();
        if ($ids === []) {
            return collect();
        }

        $permitted = CompanyAccess::permittedCompanyIds($actor, CompanyAccess::CANDIDATES_SEARCH)
            ->whereIntegerInRaw('companies.id', $ids)->pluck('companies.id');
        $visible = null;
        foreach ($permitted as $id) {
            $threads = $threadsByCompany->get($id);
            $query = self::visibleAvatars($companyFor($threads->first()))
                ->whereIntegerInRaw('users.id', $threads->pluck('seeker_id')->unique()->all())
                ->selectRaw('? as company_id', [$id])->toBase();
            if ($visible === null) {
                $visible = $query;
            } else {
                $visible->unionAll($query);
            }
        }

        return $visible === null ? collect() : $visible->get()->groupBy('company_id')
            ->map(static fn (SupportCollection $profiles) => $profiles->keyBy('id'));
    }

    /** @return Builder<User> */
    private static function visibleAvatars(Company $company): Builder
    {
        return CandidateVisibility::whereField(CandidateVisibility::query($company), 'avatar', $company)
            ->join('candidate_profiles', 'candidate_profiles.user_id', '=', 'users.id')
            ->select('users.id', 'candidate_profiles.data->avatar as avatar', 'candidate_profiles.data->avatar_path as avatar_path');
    }

    private static function avatar(array $profile, int $contactId, int $companyId): ?string
    {
        $url = ProfileAssets::avatarUrl($profile, $contactId, 'employer', $companyId);

        return str_starts_with($url ?? '', '/api/v1/employer/') ? $url : self::safeUrl($url);
    }

    private static function application(User $actor, Conversation $conversation): ?array
    {
        $job = $conversation->jobListing;
        if ($job === null || ($actor->isEmployer() && ! CompanyAccess::allows($actor, $job->company, CompanyAccess::APPLICATIONS_VIEW, $job->id))) {
            return null;
        }

        $record = Application::query()->where('job_id', $job->id)->where('user_id', $conversation->seeker_id)
            ->first(['id', 'status', 'withdrawn_at', 'created_at', 'updated_at']);
        if ($record === null) {
            return null;
        }
        $record->setRelation('job', $job);
        Applications::attachHistory(new Collection([$record]));
        $interviews = RecruitmentInterview::query()->where('company_id', $job->company_id)->where('application_id', $record->id)
            ->orderByDesc('starts_at')->limit(15)->get(['id', 'timezone', 'format', 'status', 'starts_at', 'ends_at'])
            ->map(fn (RecruitmentInterview $item) => [
                ...$item->only(['id', 'timezone', 'format', 'status']),
                'starts_at' => $item->starts_at->toIso8601String(),
                'ends_at' => $item->ends_at->toIso8601String(),
            ])->all();

        return [
            'id' => $record->id, 'status' => Applications::publicStatus($record)->value,
            'created_at' => $record->created_at?->toIso8601String(),
            'history' => $record->getRelation('public_history')->values()->all(),
            'interviews' => $interviews,
        ];
    }

    private static function safeUrl(?string $url): ?string
    {
        return $url && filter_var($url, FILTER_VALIDATE_URL) && in_array(strtolower(parse_url($url, PHP_URL_SCHEME) ?? ''), ['http', 'https'], true)
            ? $url : null;
    }
}
