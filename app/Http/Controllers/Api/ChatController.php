<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\JobListing;
use App\Models\User;
use App\Support\Cabinets\CandidateVisibility;
use App\Support\Companies\CompanyAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ChatController extends Controller
{
    private const RELATIONS = ['employer:id,name', 'seeker:id,name', 'jobListing:id,title,company_id', 'jobListing.company', 'company'];

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->isEmployer() && ! $user->isSeeker()) {
            return response()->json([]);
        }
        $params = $request->validate(['company_id' => 'nullable|integer|min:1']);
        if ($user->isEmployer() && isset($params['company_id'])) {
            $company = CompanyAccess::resolve($user, $params['company_id']);
            abort_unless($company, 403);
        }
        $conversations = Conversation::query()
            ->where($user->isEmployer() ? 'employer_id' : 'seeker_id', $user->id)
            ->when(isset($company), fn ($q) => $q->where(fn ($scope) => $scope
                ->where('company_id', $company->id)->orWhereHas('jobListing', fn ($job) => $job->where('company_id', $company->id))
                ->when(CompanyAccess::isOwner($user, $company), fn ($legacy) => $legacy->orWhere(fn ($row) => $row->whereNull('company_id')->whereNull('job_listing_id')))))
            ->with(self::RELATIONS)
            ->with(['messages' => fn ($q) => $q->latest()->latest('id')->limit(1)])
            ->withCount(['messages as unread_count' => fn ($q) => $q->where('sender_id', '!=', $user->id)->whereNull('read_at')])
            ->latest('updated_at')->latest('id')->get()
            ->filter(fn (Conversation $conversation) => Gate::allows('view', $conversation))
            ->values()
            ->map(fn (Conversation $conversation) => $conversation->unsetRelation('company')->setRelation(
                'jobListing',
                $conversation->jobListing?->unsetRelation('company'),
            ));

        return response()->json($conversations);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'seeker_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', 'seeker')->where('is_admin', false)->whereNull('blocked_at')],
            'job_listing_id' => 'nullable|integer|exists:job_listings,id',
            'company_id' => 'nullable|integer|min:1',
            'message' => 'required|string|max:5000',
        ], [
            'seeker_id.exists' => 'The selected user is not a job seeker.',
            'job_listing_id.exists' => 'The selected job does not belong to your company.',
        ]);

        $seeker = User::findOrFail($validated['seeker_id']);
        $job = isset($validated['job_listing_id']) ? JobListing::with('company')->findOrFail($validated['job_listing_id']) : null;
        $company = $job?->company ?? CompanyAccess::resolve($user, $validated['company_id'] ?? null);
        abort_if(isset($validated['company_id']) && (int) $validated['company_id'] !== (int) $company?->id, 403);

        if ($job && ! CompanyAccess::allows($user, $job->company, CompanyAccess::JOBS_VIEW, $job->id)) {
            throw ValidationException::withMessages(['job_listing_id' => 'The selected job does not belong to your company.']);
        }

        $applicant = $job && CompanyAccess::allows($user, $company, CompanyAccess::APPLICATIONS_MANAGE, $job->id)
            && $job->applications()->where('user_id', $seeker->id)->whereNull('withdrawn_at')->exists();
        $discoverable = $company && CompanyAccess::allows($user, $company, CompanyAccess::CANDIDATES_SEARCH)
            && CandidateVisibility::allows($seeker, $company);
        abort_unless($applicant || $discoverable, 403, 'This candidate cannot be contacted by this company.');

        [$conversation, $message] = DB::transaction(function () use ($user, $seeker, $company, $job, $validated): array {
            $conversation = Conversation::query()->where([
                'employer_id' => $user->id,
                'seeker_id' => $seeker->id,
                'job_listing_id' => $job?->id,
            ])->where(fn ($query) => $query->where('company_id', $company->id)
                ->when($job !== null || CompanyAccess::isOwner($user, $company), fn ($legacy) => $legacy->orWhereNull('company_id')))
                ->first();

            $conversation ??= Conversation::create([
                'employer_id' => $user->id, 'seeker_id' => $seeker->id,
                'job_listing_id' => $job?->id, 'company_id' => $company->id,
            ]);
            $message = $conversation->messages()->create(['sender_id' => $user->id, 'content' => $validated['message']]);

            return [$conversation, $message];
        });

        return response()->json([
            'conversation' => $conversation->load(['employer:id,name', 'seeker:id,name', 'jobListing:id,title']),
            'message' => $message->load('sender:id,name'),
        ], 201);
    }

    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        if (Gate::denies('view', $conversation)) {
            return response()->json(['message' => 'You are not part of this conversation.'], 403);
        }

        $conversation->messages()->where('sender_id', '!=', $request->user()->id)
            ->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json($conversation->messages()->with('sender:id,name')->oldest()->oldest('id')->get());
    }

    public function sendMessage(Request $request, Conversation $conversation): JsonResponse
    {
        if (Gate::denies('view', $conversation)) {
            return response()->json(['message' => 'You are not part of this conversation.'], 403);
        }

        $validated = $request->validate(['content' => 'required|string|max:5000']);
        $message = $conversation->messages()->create([
            'sender_id' => $request->user()->id,
            'content' => $validated['content'],
        ]);

        return response()->json($message->load('sender:id,name'), 201);
    }
}
