<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Chat\SendChatMessage;
use App\Http\Resources\Chat\MessageResource;
use App\Models\Conversation;
use App\Models\JobListing;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\Report;
use App\Models\User;
use App\Support\BooleanSearch;
use App\Support\Cabinets\CandidateVisibility;
use App\Support\Cabinets\ReportReason;
use App\Support\Chat\ChatAccess;
use App\Support\Chat\ChatBlocks;
use App\Support\Chat\ChatContext;
use App\Support\Chat\ChatMessages;
use App\Support\Companies\CompanyAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ChatController extends Controller
{
    private const MESSAGE_RELATIONS = ['sender:id,name', 'attachments'];

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user->isEmployer() && ! $user->isSeeker()) {
            return $this->response([]);
        }

        $data = $request->validate(['search' => ['nullable', 'string', 'max:150']]);
        $search = trim($data['search'] ?? '');
        $company = ChatAccess::selectedCompany($request);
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
        $inbox = $conversations->map(fn (Conversation $thread) => [
                ...$this->summary($thread),
                'contact' => $contacts[$thread->id],
                'unread_count' => $thread->unread_count,
                'messages' => $thread->messages->map(fn (Message $item) => (new MessageResource($item))->resolve($request))->all(),
            ]);

        return $this->response($inbox->all());
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'seeker_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', 'seeker')->where('is_admin', false)->whereNull('blocked_at')],
            'job_listing_id' => ['nullable', 'integer', 'exists:job_listings,id'],
            'company_id' => ['nullable', 'integer', 'min:1'],
            'message' => ['required', 'string', 'max:10000'],
        ], [
            'seeker_id.exists' => 'The selected user is not a job seeker.',
            'job_listing_id.exists' => 'The selected job does not belong to your company.',
        ]);

        $seeker = User::findOrFail($validated['seeker_id']);
        $job = isset($validated['job_listing_id']) ? JobListing::with('company')->findOrFail($validated['job_listing_id']) : null;
        $company = $job?->company ?? CompanyAccess::resolve($user, isset($validated['company_id']) ? (int) $validated['company_id'] : null);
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
            $blocks = ChatBlocks::state($user->id, $seeker->id);
            abort_if($blocks['blocked_by_me'] || $blocks['blocked_by_contact'], 403, 'Messages are unavailable for this contact.');
            $conversation = Conversation::query()->where([
                'employer_id' => $user->id, 'seeker_id' => $seeker->id, 'job_listing_id' => $job?->id,
            ])->where(fn (Builder $query) => $query->where('company_id', $company->id)
                ->when($job !== null, fn (Builder $legacy) => $legacy->orWhereNull('company_id'))
                ->when($job === null && CompanyAccess::isOwner($user, $company), fn (Builder $legacy) => $legacy
                    ->orWhere(['company_id' => null, 'company_bound' => false])))
                ->oldest('id')->first();

            if ($conversation === null) {
                $conversation = Conversation::create([
                    'employer_id' => $user->id, 'seeker_id' => $seeker->id,
                    'job_listing_id' => $job?->id, 'company_id' => $company->id, 'company_bound' => true,
                ]);
            } elseif ($conversation->company_id === null) {
                $conversation->update(['company_id' => $company->id, 'company_bound' => true]);
            }
            $message = $conversation->messages()->create(['sender_id' => $user->id, 'content' => $validated['message']]);

            return [$conversation, $message];
        }, attempts: 5);

        return $this->response([
            'conversation' => $this->summary($conversation->load(ChatAccess::RELATIONS)),
            'message' => (new MessageResource($message->load(self::MESSAGE_RELATIONS)))->resolve($request),
        ], 201);
    }

    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        ChatAccess::require($request, $conversation);
        $messages = $conversation->messages()->with(self::MESSAGE_RELATIONS)->oldest()->oldest('id')->get();
        $this->markRead($request, $conversation, $messages);

        return $this->response($messages->map(fn (Message $message) => (new MessageResource($message))->resolve($request))->all());
    }

    public function history(Request $request, Conversation $conversation): JsonResponse
    {
        ChatAccess::require($request, $conversation);
        $filters = $request->validate([
            'before' => ['nullable', 'integer', 'min:1', 'prohibits:after'],
            'after' => ['nullable', 'integer', 'min:1', 'prohibits:before'],
            'limit' => ['nullable', 'integer', 'between:1,50'],
        ]);
        $limit = (int) ($filters['limit'] ?? 30);
        $after = isset($filters['after']) ? (int) $filters['after'] : null;
        $before = isset($filters['before']) ? (int) $filters['before'] : null;

        $messages = $conversation->messages()->with(self::MESSAGE_RELATIONS)
            ->when($before !== null, fn ($query) => $query->where('messages.id', '<', $before))
            ->when($after !== null, fn ($query) => $query->where('messages.id', '>', $after)->oldest('messages.id'), fn ($query) => $query->latest('messages.id'))
            ->limit($limit + 1)->get();
        $more = $messages->count() > $limit;
        $messages = $messages->take($limit);
        if ($after === null) {
            $messages = $messages->reverse();
        }

        $last = $messages->last()?->id;
        $this->markRead($request, $conversation, $messages);

        return $this->response([
            'data' => $messages->values()->map(fn (Message $message) => (new MessageResource($message, showOwnNonce: true))->resolve($request))->all(),
            'meta' => [
                'older_before' => $after === null && $more ? $messages->first()?->id : null,
                'has_more_after' => $after !== null && $more,
                'next_after' => $last ?? $after,
                'unread_count' => $conversation->messages()->where('sender_id', '!=', $request->user()->id)->whereNull('read_at')->count(),
            ],
            'context' => ChatContext::for($request->user(), $conversation),
        ]);
    }

    public function sendMessage(SendChatMessage $request, Conversation $conversation, ChatMessages $messages): JsonResponse
    {
        $data = $request->validated();
        [$message, $created] = $messages->send(
            $request->user(), $conversation, $data['body'] ?? $data['content'] ?? '', $data['attachments'] ?? [], $data['client_nonce'] ?? null,
        );

        return $this->response((new MessageResource($message->load(self::MESSAGE_RELATIONS)))->resolve($request), $created ? 201 : 200);
    }

    public function block(Request $request, Conversation $conversation): JsonResponse
    {
        ChatAccess::require($request, $conversation);
        $data = $request->validate(['blocked' => ['required', 'boolean']]);
        $actor = $request->user();
        $contact = ChatAccess::contact($actor, $conversation);
        ChatBlocks::put($actor->id, $contact->id, (bool) $data['blocked']);
        $blocks = ChatBlocks::state($actor->id, $contact->id);

        return $this->response(['data' => [
            'blocked_by_me' => $blocks['blocked_by_me'],
            'sending_allowed' => ChatAccess::sendingAllowed($actor, $conversation, $blocks),
        ]]);
    }

    public function report(Request $request, Conversation $conversation): JsonResponse
    {
        ChatAccess::require($request, $conversation);
        $data = $request->validate([
            'message_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', Rule::enum(ReportReason::class)],
            'details' => ['nullable', 'string', 'max:2000'],
        ]);
        $message = $conversation->messages()->findOrFail($data['message_id']);
        $report = DB::transaction(fn () => Report::query()->firstOrCreate([
            'reporter_id' => $request->user()->id, 'reportable_type' => $message->getMorphClass(),
            'reportable_id' => $message->id, 'reason' => $data['reason'],
        ], ['details' => $data['details'] ?? null]), attempts: 5);

        return $this->response([
            'data' => ['id' => $report->id, 'status' => $report->status?->value ?? 'open'],
        ], $report->wasRecentlyCreated ? 201 : 200);
    }

    public function download(Request $request, Conversation $conversation, int $attachment): StreamedResponse
    {
        ChatAccess::require($request, $conversation);
        $file = MessageAttachment::query()->whereIn('message_id', $conversation->messages()->select('messages.id'))
            ->findOrFail($attachment);
        $disk = Storage::disk('local');
        abort_unless(preg_match('~^chat-attachments/[a-f0-9-]{36}\.(?:pdf|docx|jpg|png|webp)$~D', $file->storage_path)
            && $disk->exists($file->storage_path), 404);

        return $disk->download($file->storage_path, $file->name, [
            'Content-Type' => $file->mime, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @param Collection<int, Message> $messages */
    private function markRead(Request $request, Conversation $conversation, Collection $messages): void
    {
        if ($messages->isEmpty()) {
            return;
        }
        $viewer = (int) $request->user()->id;
        $when = now();
        $conversation->messages()->where('sender_id', '!=', $viewer)->where('messages.id', '<=', $messages->max('id'))
            ->whereNull('read_at')->update(['read_at' => $when]);

        foreach ($messages as $message) {
            if ((int) $message->sender_id !== $viewer && $message->read_at === null) {
                $message->read_at = $when;
            }
        }
    }

    private function summary(Conversation $conversation): array
    {
        return [
            ...$conversation->only(['id', 'employer_id', 'seeker_id', 'company_id', 'job_listing_id', 'created_at', 'updated_at']),
            'employer' => $conversation->employer->only(['id', 'name']),
            'seeker' => $conversation->seeker->only(['id', 'name']),
            'job_listing' => $conversation->jobListing?->only(['id', 'title', 'slug']),
        ];
    }

    private function response(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store');
    }
}
