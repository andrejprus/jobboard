<?php

namespace App\Support\Chat;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

final class ChatMessages
{
    /** @param array<int, UploadedFile> $uploads */
    public function send(User $actor, Conversation $conversation, string $body, array $uploads, ?string $nonce): array
    {
        $manifest = $this->manifest($uploads);
        $digest = $nonce === null ? null : hash('sha256', json_encode([$body, $manifest], JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
        if ($replayed = $this->replay($conversation, $actor, $nonce, $digest)) {
            return [$replayed, false];
        }
        abort_unless(ChatAccess::sendingAllowed($actor, $conversation), 403, 'Messages are unavailable for this contact.');

        $disk = Storage::disk('local');
        $paths = [];
        try {
            foreach ($uploads as $position => $upload) {
                $filename = Str::uuid()->toString().'.'.ChatAttachmentUpload::extension($upload);
                $path = $disk->putFileAs('chat-attachments', $upload, $filename, ['visibility' => 'private']);
                abort_unless(is_string($path), 503, 'The attachment could not be stored.');
                $paths[$position] = $path;
            }

            [$message, $created] = DB::transaction(function () use ($actor, $conversation, $body, $nonce, $digest, $manifest, $paths) {
                $current = Conversation::query()->with(ChatAccess::RELATIONS)->lockForUpdate()->findOrFail($conversation->id);
                $freshActor = User::findOrFail($actor->id);
                abort_unless(ChatAccess::permits($freshActor, $current), 403, 'You are not part of this conversation.');
                if ($replayed = $this->replay($current, $freshActor, $nonce, $digest)) {
                    return [$replayed, false];
                }
                abort_unless(ChatAccess::sendingAllowed($freshActor, $current), 403, 'Messages are unavailable for this contact.');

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

                return [$message, true];
            }, attempts: 5);
        } catch (Throwable $failure) {
            if ($paths !== []) {
                $disk->delete(array_values($paths));
            }
            if ($failure instanceof UniqueConstraintViolationException && ($replayed = $this->replay($conversation, $actor, $nonce, $digest))) {
                return [$replayed, false];
            }
            throw $failure;
        }

        if (! $created && $paths !== []) {
            $disk->delete(array_values($paths));
        }

        return [$message, $created];
    }

    private function replay(Conversation $conversation, User $actor, ?string $nonce, ?string $digest): ?Message
    {
        if ($nonce === null) {
            return null;
        }
        $message = $conversation->messages()->where(['sender_id' => $actor->id, 'client_nonce' => $nonce])->first();
        abort_if($message && ! hash_equals($message->client_digest ?? '', $digest ?? ''), 409, 'This message was already sent with different content.');

        return $message;
    }

    /** @param array<int, UploadedFile> $uploads */
    private function manifest(array $uploads): array
    {
        $manifest = [];
        foreach ($uploads as $upload) {
            $digest = hash_file('sha256', $upload->path());
            abort_unless(is_string($digest), 422, __('jobboard_validation.readable_attachment'));
            $extension = ChatAttachmentUpload::extension($upload);
            $manifest[] = [
                'name' => $this->safeName($upload->getClientOriginalName(), $upload->getClientOriginalExtension()),
                'mime' => ChatAttachmentUpload::MIME[$extension],
                'size_bytes' => $upload->getSize(),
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
