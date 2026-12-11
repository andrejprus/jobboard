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
use App\Http\Requests\Messaging\ConversationPageRequest;
use App\Http\Requests\Messaging\ConversationRequest;
use App\Http\Requests\Messaging\ReportMessageRequest;
use App\Http\Requests\Messaging\SendChatMessage;
use App\Http\Requests\Messaging\StartConversationRequest;
use App\Http\Resources\Messaging\ChatHistoryResource;
use App\Http\Resources\Messaging\ContactBlockResource;
use App\Http\Resources\Messaging\ConversationInboxCollection;
use App\Http\Resources\Messaging\MessageCollection;
use App\Http\Resources\Messaging\MessageResource;
use App\Http\Resources\Messaging\StartedConversationResource;
use App\Http\Resources\Moderation\ReportReceiptResource;
use App\Http\Responses\PrivateFileResponse;
use App\Models\Messaging\Conversation;
use App\Queries\Messaging\ConversationAttachment;
use App\Queries\Messaging\ConversationInbox;
use App\Services\Messaging\ChatBlocks;
use App\Services\Messaging\ChatContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ChatController extends Controller
{
    public function index(ChatInboxRequest $request, ConversationInbox $inbox): JsonResponse
    {
        $data = $request->validated();
        $companyId = $request->safe()->nullableInteger('company_id');
        $actor = $request->user();
        if ($data['summary'] ?? false) {
            return $this->response(new ConversationInboxCollection(collect(), [], $companyId))
                ->header('X-Unread-Count', (string) $inbox->unread($actor, $companyId, includeUnbound: $companyId === null));
        }

        $page = $inbox->paginate($actor, $companyId, $data['search'] ?? null, $data['limit'] ?? 30, $data['cursor'] ?? null);
        $threads = $page->getCollection();
        $contacts = ChatContext::inboxContacts($actor, $threads);
        $next = $page->appends($request->safe()->only(['company_id', 'search', 'limit']))->nextPageUrl();

        return $this->response(new ConversationInboxCollection($threads, $contacts, $companyId), next: $next);
    }

    public function store(StartConversationRequest $request, StartConversation $start, ConversationInbox $inbox): JsonResponse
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

        $inbox->prepareSummary($started->conversation);

        return $this->response(new StartedConversationResource($started, $companyId), $started->delivery->created ? 201 : 200);
    }

    public function show(ConversationPageRequest $request, Conversation $conversation, ReadConversation $read): JsonResponse
    {
        $companyId = $request->companyId();
        $page = $read->paginate($request->user(), $conversation, (int) $request->validated('limit', 50), $request->validated('cursor'));
        $next = $page->appends(array_filter(['company_id' => $companyId, 'limit' => $request->validated('limit')]))->nextPageUrl();

        return $this->response(new MessageCollection($page->getCollection(), $companyId), next: $next);
    }

    public function history(ChatHistoryRequest $request, Conversation $conversation, ReadConversation $read): JsonResponse
    {
        $filters = $request->validated();
        [$messages, $meta, $context] = $read->history(
            $request->user(), $conversation, $filters['before'] ?? null, $filters['after'] ?? null, $filters['limit'] ?? 30,
        );

        return $this->response(new ChatHistoryResource($messages, $meta, $context, $request->companyId()));
    }

    public function sendMessage(SendChatMessage $request, Conversation $conversation, SendMessage $send): JsonResponse
    {
        $delivery = $send->handle($request->user(), $conversation, $request->outgoing());

        return $this->response(new MessageResource($delivery->message, companyId: $request->companyId()), $delivery->created ? 201 : 200);
    }

    public function block(BlockContactRequest $request, Conversation $conversation, ChatBlocks $blocks): JsonResponse
    {
        return $this->response(new ContactBlockResource($blocks->change($request->user(), $conversation, $request->validated('blocked'))));
    }

    public function report(ReportMessageRequest $request, Conversation $conversation, ReportConversationMessage $reportMessage): JsonResponse
    {
        $data = $request->validated();
        $report = $reportMessage->run($request->user(), $conversation, $data['message_id'], $data['reason'], $data['details'] ?? null);

        return $this->response(new ReportReceiptResource($report), $report->wasRecentlyCreated ? 201 : 200);
    }

    public function download(ConversationRequest $request, Conversation $conversation, int $attachment, ConversationAttachment $attachments): StreamedResponse
    {
        $file = $attachments->find($conversation, $attachment);

        return PrivateFileResponse::download($file->storage_path, $file->name, $file->mime);
    }

    public function previewAttachment(ConversationRequest $request, Conversation $conversation, int $attachment, ConversationAttachment $attachments): StreamedResponse
    {
        $file = $attachments->find($conversation, $attachment);
        abort_unless($file->supportsInlinePreview(), 404);

        return PrivateFileResponse::inline($file->storage_path, $file->mime);
    }

    private function response(JsonResource $resource, int $status = 200, ?string $next = null): JsonResponse
    {
        $response = $resource->response()->setStatusCode($status)->header('Cache-Control', 'private, no-store');
        if ($next !== null) {
            $response->header('Link', '<'.$next.'>; rel="next"');
        }

        return $response;
    }
}
