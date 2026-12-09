<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ChatController extends Controller
{
    /**
     * The user's conversations with the latest message each, most recent activity first.
     */
    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $conversations = Conversation::query()
            ->where(fn ($q) => $q->where('employer_id', $userId)->orWhere('seeker_id', $userId))
            ->with(['employer', 'seeker', 'jobListing'])
            ->with(['messages' => fn ($q) => $q->latest()->latest('id')->limit(1)])
            ->latest('updated_at')
            ->latest('id')
            ->get();

        return response()->json($conversations);
    }

    /**
     * An employer starts (or continues) a conversation with a seeker, optionally about one
     * of the employer's own jobs.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'seeker_id' => ['required', 'integer', Rule::exists('users', 'id')->where('role', 'seeker')],
            'job_listing_id' => [
                'nullable',
                'integer',
                Rule::exists('job_listings', 'id')->where('company_id', $user->company?->id ?? 0),
            ],
            'message' => 'required|string|max:5000',
        ], [
            'seeker_id.exists' => 'The selected user is not a job seeker.',
            'job_listing_id.exists' => 'The selected job does not belong to your company.',
        ]);

        $conversation = Conversation::firstOrCreate([
            'employer_id' => $user->id,
            'seeker_id' => (int) $validated['seeker_id'],
            'job_listing_id' => isset($validated['job_listing_id']) ? (int) $validated['job_listing_id'] : null,
        ]);

        $message = $conversation->messages()->create([
            'sender_id' => $user->id,
            'content' => $validated['message'],
        ]);

        return response()->json([
            'conversation' => $conversation->load(['employer', 'seeker', 'jobListing']),
            'message' => $message->load('sender'),
        ], 201);
    }

    /**
     * The conversation's messages, oldest first (participants only).
     */
    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        if (! $conversation->hasParticipant($request->user())) {
            return response()->json(['message' => 'You are not part of this conversation.'], 403);
        }

        $messages = $conversation->messages()->with('sender')->oldest()->oldest('id')->get();

        return response()->json($messages);
    }

    /**
     * Post a message to the conversation (participants only).
     */
    public function sendMessage(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();

        if (! $conversation->hasParticipant($user)) {
            return response()->json(['message' => 'You are not part of this conversation.'], 403);
        }

        $validated = $request->validate([
            'content' => 'required|string|max:5000',
        ]);

        $message = $conversation->messages()->create([
            'sender_id' => $user->id,
            'content' => $validated['content'],
        ]);

        return response()->json($message->load('sender'), 201);
    }
}
