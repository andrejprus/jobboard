<?php

namespace App\Services\Messaging;

use App\Models\Applications\Application;
use App\Models\Messaging\Conversation;
use App\Models\Interviews\RecruitmentInterview;
use App\Models\Users\User;
use App\Services\Applications\Applications;
use App\Services\CandidateProfiles\CandidateVisibility;
use App\Services\CandidateProfiles\ProfileAssets;
use App\Services\CompanyTeams\CompanyAccess;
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
            'job' => $job?->only(['id', 'title', 'slug']),
            'application' => self::application($actor, $conversation),
        ];
    }

    public static function contact(User $actor, Conversation $conversation): array
    {
        $contact = ChatAccess::contact($actor, $conversation);
        $company = $conversation->jobListing?->company ?? $conversation->company;
        $avatar = null;
        if ($actor->isEmployer() && $company && CompanyAccess::allows($actor, $company, CompanyAccess::CANDIDATES_SEARCH)
            && CandidateVisibility::allows($contact, $company)) {
            $value = ProfileAssets::avatarUrl($contact->careerProfile?->data ?? [], $contact->id, 'employer', $company->id);
            $avatar = str_starts_with($value ?? '', '/api/v1/employer/') ? $value : self::safeUrl($value);
        } elseif ($actor->isSeeker()) {
            $avatar = self::safeUrl($company?->logo);
        }

        return [...$contact->only(['id', 'name']), 'avatar_url' => $avatar];
    }

    /**
     * Resolve permitted avatars once per company in the visible inbox.
     *
     * @param  SupportCollection<int, Conversation>  $conversations
     * @return array<int, array>
     */
    public static function inboxContacts(User $actor, SupportCollection $conversations): array
    {
        if ($actor->isSeeker()) {
            return $conversations->mapWithKeys(fn (Conversation $thread) => [$thread->id => self::contact($actor, $thread)])->all();
        }

        $companyFor = fn (Conversation $thread) => $thread->jobListing?->company ?? $thread->company;
        $contacts = [];
        foreach ($conversations->groupBy(fn (Conversation $thread) => $companyFor($thread)?->id) as $threads) {
            $company = $companyFor($threads->first());
            $visible = collect();
            if ($company && CompanyAccess::allows($actor, $company, CompanyAccess::CANDIDATES_SEARCH)) {
                $visible = CandidateVisibility::query($company)->whereKey($threads->pluck('seeker_id')->unique()->all())
                    ->with('careerProfile')->get(['users.id'])->keyBy('id');
            }
            foreach ($threads as $thread) {
                $contact = $thread->seeker;
                $profile = $visible->get($contact->id)?->careerProfile;
                $avatar = $profile ? ProfileAssets::avatarUrl($profile->data, $contact->id, 'employer', $company->id) : null;
                $contacts[$thread->id] = [
                    ...$contact->only(['id', 'name']),
                    'avatar_url' => str_starts_with($avatar ?? '', '/api/v1/employer/') ? $avatar : self::safeUrl($avatar),
                ];
            }
        }

        return $contacts;
    }

    private static function application(User $actor, Conversation $conversation): ?array
    {
        $job = $conversation->jobListing;
        if ($job === null || ($actor->isEmployer() && ! CompanyAccess::allows($actor, $job->company, CompanyAccess::APPLICATIONS_VIEW, $job->id))) {
            return null;
        }

        $record = Application::query()->where('job_id', $job->id)->where('user_id', $conversation->seeker_id)->first();
        if ($record === null) {
            return null;
        }
        $record->setRelation('job', $job);
        Applications::attachHistory(new Collection([$record]));
        $interviews = RecruitmentInterview::query()->where('company_id', $job->company_id)->where('application_id', $record->id)
            ->orderByDesc('starts_at')->limit(15)->get()->map(fn (RecruitmentInterview $item) => [
                ...$item->only(['id', 'timezone', 'format', 'status']),
                'starts_at' => $item->starts_at->toIso8601String(),
                'ends_at' => $item->ends_at->toIso8601String(),
            ])->all();

        return [
            'id' => $record->id, 'status' => Applications::publicStatus($record),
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
