<?php

namespace App\Http\Controllers\Api\V1\Candidate;

use App\Http\Requests\Candidate\StorePrivacyRequest;
use App\Http\Resources\Candidate\ApplicationResource;
use App\Http\Resources\Candidate\ProfileEntryResource;
use App\Http\Resources\Candidate\RecruitmentOfferResource;
use App\Http\Resources\Candidate\ResumeResource;
use App\Http\Resources\Candidate\SavedSearchResource;
use App\Models\Candidate\Profile;
use App\Models\Candidate\ProfileEntry;
use App\Models\Candidate\Resume;
use App\Models\Candidate\SavedSearch;
use App\Models\Recruitment\RecruitmentOffer;
use App\Support\Candidates\CandidatePrivacy;
use App\Support\Candidates\ProfileInput;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountDataController
{
    private const REQUEST_FIELDS = ['id', 'kind', 'status', 'resolution_note', 'created_at', 'updated_at'];

    public function requests(Request $request): JsonResponse
    {
        $requests = DB::table('candidate_privacy_requests')->where('user_id', $request->user()->id)
            ->orderByDesc('id')->paginate(15, self::REQUEST_FIELDS)->toArray();

        return response()->json(['data' => $requests['data'], 'meta' => [
            'current_page' => $requests['current_page'], 'last_page' => $requests['last_page'], 'total' => $requests['total'],
        ]]);
    }

    public function create(StorePrivacyRequest $request): JsonResponse
    {
        $data = $request->validated();
        $userId = $request->user()->id;
        $query = fn () => DB::table('candidate_privacy_requests')->where([
            'user_id' => $userId, 'kind' => $data['kind'], 'status' => 'pending',
        ]);

        [$entry, $created] = DB::transaction(function () use ($query, $userId, $data) {
            $created = DB::table('candidate_privacy_requests')->insertOrIgnore([
                'user_id' => $userId, 'kind' => $data['kind'], 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
            ]);

            return [$query()->first(self::REQUEST_FIELDS), $created];
        }, attempts: 3);

        return response()->json(['data' => $entry], $created ? 201 : 200);
    }

    public function export(Request $request, int $id): StreamedResponse
    {
        $user = $request->user();
        $approved = DB::table('candidate_privacy_requests')->where([
            'id' => $id, 'user_id' => $user->id, 'kind' => 'export', 'status' => 'approved',
        ])->exists();
        abort_unless($approved, 404);

        $applications = $user->applications()->with('job.company')->get();
        ApplicationController::prepare($applications);
        $offers = RecruitmentOffer::query()
            ->whereIn('application_id', $user->applications()->select('applications.id'))
            ->whereNotNull('sent_at')->orderBy('id')->get();
        $data = [
            'account' => $user->only(['id', 'name', 'email', 'created_at', 'email_verified_at']),
            'profile' => ProfileInput::profileProjection(Profile::query()->where('user_id', $user->id)->value('data') ?? []),
            'skills' => $user->skills()->pluck('skills.name'),
            'profile_entries' => ProfileEntryResource::collection(ProfileEntry::query()->where('user_id', $user->id)->get())->resolve($request),
            'resumes' => ResumeResource::collection(Resume::query()->where('user_id', $user->id)->with(['versions', 'grants.company:id,name'])->get())->resolve($request),
            'applications' => ApplicationResource::collection($applications)->resolve($request),
            'job_offers' => $offers->map(fn (RecruitmentOffer $offer) => [
                'application_id' => $offer->application_id,
                ...(new RecruitmentOfferResource($offer))->resolve($request),
            ]),
            'favorite_job_ids' => DB::table('candidate_favorites')->where('user_id', $user->id)->pluck('job_id'),
            'saved_searches' => SavedSearchResource::collection(SavedSearch::query()->where('user_id', $user->id)->get())->resolve($request),
            'privacy' => CandidatePrivacy::read($user),
            'notifications' => DB::table('cabinet_notifications')->where('user_id', $user->id)
                ->oldest('id')->get(['title', 'message', 'read_at', 'created_at']),
            'messages_sent' => DB::table('messages')->join('conversations', 'conversations.id', '=', 'messages.conversation_id')
                ->where('conversations.seeker_id', $user->id)->where('messages.sender_id', $user->id)
                ->oldest('messages.id')->get(['messages.conversation_id', 'messages.content', 'messages.created_at']),
            'recorded_activity' => DB::table('candidate_activity_events')->where('user_id', $user->id)
                ->oldest('id')->get(['company_id', 'kind', 'subject_id', 'created_at']),
        ];

        return response()->streamDownload(
            fn () => print (json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)),
            'jobboard-account.json',
            ['Content-Type' => 'application/json', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff'],
        );
    }
}
