<?php

namespace App\Http\Controllers\Messaging;

use App\Actions\Messaging\ReadConversation;
use App\Actions\Messaging\ReportConversationMessage;
use App\Actions\Messaging\SendMessage;
use App\Actions\Messaging\StartConversation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Messaging\BlockContactRequest;
use App\Http\Requests\Messaging\ChatHistoryRequest;
use App\Http\Requests\Messaging\ChatInboxRequest;
use App\Http\Requests\Messaging\ConversationRequest;
use App\Http\Requests\Messaging\ReportMessageRequest;
use App\Http\Requests\Messaging\SendChatMessage;
use App\Http\Requests\Messaging\StartConversationRequest;
use App\Http\Resources\Messaging\ConversationResource;
use App\Http\Resources\Messaging\MessageResource;
use App\Http\Resources\Moderation\ReportReceiptResource;
use App\Http\Responses\PrivateFileResponse;
use App\Models\Messaging\Conversation;
use App\Models\Messaging\Message;
use App\Queries\Messaging\ConversationAttachment;
use App\Queries\Messaging\ConversationInbox;
use App\Services\Messaging\ChatBlocks;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ChatController extends Controller
{
    public function index(ChatInboxRequest $request, ConversationInbox $inbox): JsonResponse
    {
        $data = $request->validated();
        $companyId = $request->safe()->nullableInteger('company_id');
        [$conversations, $contacts] = $inbox->for($request->user(), $companyId, $data['search'] ?? null);

        return $this->response($conversations->map(fn (Conversation $thread) => (new ConversationResource($thread, companyId: $companyId))
            ->withInboxContact($contacts[$thread->id])->resolve($request))->all());
    }

    public function store(StartConversationRequest $request, StartConversation $start): JsonResponse
    {
        $data = $request->validated();
        $companyId = $request->safe()->nullableInteger('company_id');
        $started = $start->run(
            $request->user(),
            $data['seeker_id'],
            $data['job_listing_id'] ?? null,
            $companyId,
            $request->outgoing(),
        );

        return $this->response([
            'conversation' => (new ConversationResource($started->conversation))->resolve($request),
            'message' => (new MessageResource($started->delivery->message, companyId: $companyId))->resolve($request),
        ], $started->delivery->created ? 201 : 200);
    }

    public function show(ConversationRequest $request, Conversation $conversation, ReadConversation $read): JsonResponse
    {
        $messages = $read->all($request->user(), $conversation);

        return $this->response($messages->map(fn (Message $message) => (new MessageResource($message, companyId: $request->companyId()))->resolve($request))->all());
    }

    public function history(ChatHistoryRequest $request, Conversation $conversation, ReadConversation $read): JsonResponse
    {
        $filters = $request->validated();
        [$messages, $meta, $context] = $read->history(
            $request->user(), $conversation, $filters['before'] ?? null, $filters['after'] ?? null, $filters['limit'] ?? 30,
        );

        return $this->response([
            'data' => $messages->map(fn (Message $message) => (new MessageResource($message, showOwnNonce: true, companyId: $request->companyId()))->resolve($request))->all(),
            'meta' => $meta,
            'context' => $context,
        ]);
    }

    public function sendMessage(SendChatMessage $request, Conversation $conversation, SendMessage $send): JsonResponse
    {
        $delivery = $send->handle($request->user(), $conversation, $request->outgoing());

        return $this->response((new MessageResource($delivery->message, companyId: $request->companyId()))->resolve($request), $delivery->created ? 201 : 200);
    }

    public function block(BlockContactRequest $request, Conversation $conversation, ChatBlocks $blocks): JsonResponse
    {
        return $this->response(['data' => $blocks->change($request->user(), $conversation, $request->validated('blocked'))]);
    }

    public function report(ReportMessageRequest $request, Conversation $conversation, ReportConversationMessage $reportMessage): JsonResponse
    {
        $data = $request->validated();
        $report = $reportMessage->run($request->user(), $conversation, $data['message_id'], $data['reason'], $data['details'] ?? null);

        return $this->response([
            'data' => (new ReportReceiptResource($report))->resolve($request),
        ], $report->wasRecentlyCreated ? 201 : 200);
    }

    public function download(ConversationRequest $request, Conversation $conversation, int $attachment, ConversationAttachment $attachments): StreamedResponse
    {
        $file = $attachments->find($conversation, $attachment);

        return PrivateFileResponse::download($file->storage_path, $file->name, $file->mime);
    }

    private function response(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'private, no-store');
    }
}
