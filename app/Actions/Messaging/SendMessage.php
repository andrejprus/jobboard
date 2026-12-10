<?php

namespace App\Actions\Messaging;

use App\Actions\Notifications\SendCabinetNotification;
use App\Data\Messaging\MessageDelivery;
use App\Data\Messaging\OutgoingMessage;
use App\Data\Notifications\NotificationContext;
use App\Enums\Notifications\NotificationCategory;
use App\Models\Messaging\Conversation;
use App\Models\Messaging\Message;
use App\Models\Users\User;
use App\Rules\Messaging\ValidChatAttachment;
use App\Services\Localization\ManagedLanguage;
use App\Services\Messaging\ChatAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

final class SendMessage
{
    public function __construct(private readonly SendCabinetNotification $notifications, private readonly ManagedLanguage $languages) {}

    public function handle(User $actor, Conversation $conversation, OutgoingMessage $input): MessageDelivery
    {
        $conversation->loadMissing(ChatAccess::RELATIONS);
        abort_unless(ChatAccess::permits($actor, $conversation), 403, __('jobboard_messages.conversation_forbidden'));
        $body = $input->body;
        $uploads = $input->uploads;
        $nonce = $input->nonce;
        $manifest = $this->manifest($uploads);
        $digest = $nonce === null ? null : hash('sha256', json_encode([$body, $manifest], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
        if ($replayed = $this->replay($conversation, $actor, $nonce, $digest)) {
            return new MessageDelivery($replayed->load(Message::DELIVERY_RELATIONS), false);
        }
        abort_unless(ChatAccess::sendingAllowed($actor, $conversation), 403, __('jobboard_messages.contact_messaging_unavailable'));

        $disk = Storage::disk('local');
        $paths = [];
        try {
            foreach ($uploads as $position => $upload) {
                $filename = Str::uuid()->toString().'.'.ValidChatAttachment::extension($upload['extension']);
                $path = $disk->putFileAs('chat-attachments', $upload['path'], $filename, ['visibility' => 'private']);
                abort_unless(is_string($path), 503, __('jobboard_messages.attachment_store_failed'));
                $paths[$position] = $path;
            }

            [$message, $created] = DB::transaction(function () use ($actor, $conversation, $body, $nonce, $digest, $manifest, $paths) {
                $current = Conversation::query()->with(ChatAccess::RELATIONS)->lockForUpdate()->findOrFail($conversation->id);
                $freshActor = User::findOrFail($actor->id);
                abort_unless(ChatAccess::permits($freshActor, $current), 403, __('jobboard_messages.conversation_forbidden'));
                if ($replayed = $this->replay($current, $freshActor, $nonce, $digest)) {
                    return [$replayed, false];
                }
                abort_unless(ChatAccess::sendingAllowed($freshActor, $current), 403, __('jobboard_messages.contact_messaging_unavailable'));

                $message = $current->messages()->create([
                    'sender_id' => $freshActor->id, 'content' => $body, 'client_nonce' => $nonce, 'client_digest' => $digest,
                ]);
                foreach ($paths as $position => $path) {
                    $attachment = $manifest[$position];
                    $message->attachments()->create([
                        'name' => $attachment['name'], 'mime' => $attachment['mime'], 'size_bytes' => $attachment['size_bytes'],
                        'position' => $position, 'storage_path' => $path,
                    ]);
                }

                $contact = ChatAccess::contact($freshActor, $current);
                $translator = $this->languages->translatorFor($contact->preferred_locale ?? app()->getLocale());
                $companyId = $contact->isEmployer() ? ($current->jobListing?->company_id ?? $current->company_id) : null;
                $this->notifications->handle($contact, $translator->get('jobboard_messages.message_received'), '',
                    context: new NotificationContext(NotificationCategory::Messages, $current->id, $companyId));

                return [$message, true];
            }, attempts: 5);
        } catch (Throwable $failure) {
            if ($paths !== []) {
                $disk->delete(array_values($paths));
            }
            if ($failure instanceof UniqueConstraintViolationException && ($replayed = $this->replay($conversation, $actor, $nonce, $digest))) {
                return new MessageDelivery($replayed->load(Message::DELIVERY_RELATIONS), false);
            }
            throw $failure;
        }

        if (! $created && $paths !== []) {
            $disk->delete(array_values($paths));
        }

        return new MessageDelivery($message->load(Message::DELIVERY_RELATIONS), $created);
    }

    private function replay(Conversation $conversation, User $actor, ?string $nonce, ?string $digest): ?Message
    {
        if ($nonce === null) {
            return null;
        }
        $message = $conversation->messages()->where(['sender_id' => $actor->id, 'client_nonce' => $nonce])->first();
        abort_if($message && ! hash_equals($message->client_digest ?? '', $digest ?? ''), 409, __('jobboard_messages.message_nonce_conflict'));

        return $message;
    }

    /** @param list<array{path: string, name: string, extension: string, size_bytes: int}> $uploads */
    private function manifest(array $uploads): array
    {
        $manifest = [];
        foreach ($uploads as $upload) {
            $digest = hash_file('sha256', $upload['path']);
            abort_unless(is_string($digest), 422, __('jobboard_validation.readable_attachment'));
            $extension = ValidChatAttachment::extension($upload['extension']);
            $manifest[] = [
                'name' => $this->safeName($upload['name'], $upload['extension']),
                'mime' => ValidChatAttachment::MIME[$extension],
                'size_bytes' => $upload['size_bytes'],
                'digest' => $digest,
            ];
        }

        return $manifest;
    }

    private function safeName(string $original, string $extension): string
    {
        $filename = basename(str_replace('\\', '/', $original));
        $stem = trim(preg_replace('/[\x00-\x1F\x7F]/u', '', pathinfo($filename, PATHINFO_FILENAME)) ?? '');
        if ($stem === '' || in_array($stem, ['.', '..'], true)) {
            $stem = 'attachment';
        }

        return mb_substr($stem, 0, 190).'.'.$extension;
    }
}
