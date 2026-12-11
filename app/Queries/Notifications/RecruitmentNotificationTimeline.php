<?php

namespace App\Queries\Notifications;

use App\Enums\Notifications\RecruitmentNotificationSource as Source;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\Cursor;
use stdClass;

final class RecruitmentNotificationTimeline
{
    /** @param array<string, Builder<covariant Model>> $sources */
    public function items(array $sources, int $offset, int $limit, ?Cursor $cursor = null): array
    {
        $ascending = $cursor?->pointsToPreviousItems() ?? false;
        $streams = [];
        foreach ($sources as $name => $query) {
            $source = Source::from($name);
            $key = $query->getModel()->getKeyName();
            $first = (int) $query->min($key);
            if ($first < 1) {
                continue;
            }

            $last = (int) $query->max($key);
            foreach ($this->idRanges($first, $last) as [$min, $max]) {
                $range = (clone $query)->whereBetween($key, [$min, $max]);
                if ($cursor !== null) {
                    $this->seekFromCursor($range, $source, strlen((string) $min), $cursor, $ascending);
                }

                $stream = $this->stream($range, $source, min(100, $limit), $ascending);
                if ($stream->valid()) {
                    $streams[] = $stream;
                }
            }
        }

        return $this->merge($streams, $offset, $limit, $ascending);
    }

    /**
     * Within each digit range, numeric ID order agrees with the existing text-key order.
     *
     * @return Generator<int, array{int, int}>
     */
    private function idRanges(int $first, int $last): Generator
    {
        for ($min = $first; $min <= $last; $min = $max + 1) {
            $digits = strlen((string) $min);
            $rangeEnd = $digits < strlen((string) PHP_INT_MAX) ? (int) str_repeat('9', $digits) : PHP_INT_MAX;
            $max = min($last, $rangeEnd);
            yield [$min, $max];
            if ($max === PHP_INT_MAX) {
                break;
            }
        }
    }

    /** @param Builder<covariant Model> $query */
    private function seekFromCursor(Builder $query, Source $source, int $digits, Cursor $cursor, bool $ascending): void
    {
        $date = $source->dateColumn();
        $comparison = $ascending ? '>' : '<';
        $time = $cursor->parameter('feed.created_at');
        [$cursorSource, $cursorId] = explode('-', $cursor->parameter('feed.id'), 2);
        $sourceOrder = strcmp($source->value, $cursorSource);

        $query->where(function (Builder $after) use ($date, $comparison, $time, $sourceOrder, $digits, $cursorId, $ascending): void {
            $after->where($date, $comparison, $time);
            if ($sourceOrder !== 0) {
                if ($ascending ? $sourceOrder > 0 : $sourceOrder < 0) {
                    $after->orWhere($date, $time);
                }

                return;
            }

            $cursorDigits = strlen($cursorId);
            $boundary = str_pad(substr($cursorId, 0, $digits), $digits, '0');
            $includeBoundary = $ascending ? $digits > $cursorDigits : $digits < $cursorDigits;
            $after->orWhere(fn (Builder $tie) => $tie->where($date, $time)
                ->where($tie->getModel()->getKeyName(), $comparison.($includeBoundary ? '=' : ''), $boundary));
        });
    }

    /**
     * @param  Builder<covariant Model>  $query
     * @return Generator<int, stdClass>
     */
    private function stream(Builder $query, Source $source, int $batch, bool $ascending): Generator
    {
        $date = $source->dateColumn();
        $key = $query->getModel()->getKeyName();
        $direction = $ascending ? 'asc' : 'desc';
        $comparison = $ascending ? '>' : '<';
        $columns = match ($source) {
            Source::Activity => ['subject_type', 'subject_id', 'action', 'actor_id'],
            Source::Application => ['user_id'],
            Source::Task => [],
            Source::Notice => ['category', 'read_at', 'title', 'message', 'message_document', 'related_id'],
        };
        $query->select([$key, $date, ...$columns])->reorder($date, $direction)->orderBy($key, $direction)->limit($batch);
        $lastDate = null;
        $lastId = null;

        do {
            $next = clone $query;
            if ($lastId !== null) {
                $next->where(fn (Builder $seek) => $seek->where($date, $comparison, $lastDate)
                    ->orWhere(fn (Builder $tie) => $tie->where($date, $lastDate)->where($key, $comparison, $lastId)));
            }

            $rows = $next->get();
            foreach ($rows as $record) {
                $lastDate = $record->getRawOriginal($date);
                $lastId = (int) $record->getKey();
                yield $this->item($source, $record, $lastId, $lastDate);
            }
        } while ($rows->count() === $batch);
    }

    /** @param list<Generator<int, stdClass>> $streams */
    private function merge(array $streams, int $offset, int $limit, bool $ascending): array
    {
        $items = [];
        while ($streams !== [] && count($items) < $limit) {
            $selected = array_key_first($streams);
            foreach ($streams as $key => $stream) {
                $item = $stream->current();
                $current = $streams[$selected]->current();
                $comparison = strcmp($item->created_at, $current->created_at) ?: strcmp($item->id, $current->id);
                if ($ascending ? $comparison < 0 : $comparison > 0) {
                    $selected = $key;
                }
            }

            $stream = $streams[$selected];
            if ($offset === 0) {
                $items[] = $stream->current();
            } else {
                $offset--;
            }
            if (count($items) === $limit) {
                break;
            }
            $stream->next();
            if (! $stream->valid()) {
                unset($streams[$selected]);
            }
        }

        return $items;
    }

    private function item(Source $source, Model $record, int $id, string $createdAt): stdClass
    {
        $data = $record->getRawOriginal();

        return (object) [
            'id' => $source->key($id),
            'created_at' => $createdAt,
            'subject_id' => $source === Source::Activity ? $data['subject_id'] : $id,
            'subject_type' => match ($source) {
                Source::Activity => $data['subject_type'],
                Source::Notice => 'notification',
                default => $source->value,
            },
            'action' => match ($source) {
                Source::Activity => $data['action'],
                Source::Application => 'application.received',
                Source::Task => 'task.due',
                Source::Notice => 'platform.notification',
            },
            'category' => match ($source) {
                Source::Activity => Source::activityCategory($data['subject_type'])->value,
                Source::Application => 'applications',
                Source::Task => 'system',
                Source::Notice => $data['category'],
            },
            'avatar_actor_id' => match ($source) {
                Source::Activity => $data['actor_id'],
                Source::Application => $data['user_id'],
                default => null,
            },
            'actor' => null,
            'read_at' => $data['read_at'] ?? null,
            'title' => $data['title'] ?? null,
            'message' => $data['message'] ?? null,
            'message_document' => $data['message_document'] ?? null,
            'related_id' => $data['related_id'] ?? null,
        ];
    }
}
