<?php

namespace App\Services;

use App\Models\OutboxMessage;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class OutboxPublisher
{
    public function __construct(
        private readonly RabbitMQService $rabbitMQService
    ) {}

    public function publishPending(int $limit = 50): array
    {
        $messageIds = OutboxMessage::query()
            ->whereNull('published_at')
            ->where('available_at', '<=', now())
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        $published = 0;
        $failed = 0;

        foreach ($messageIds as $messageId) {
            $result = DB::transaction(function () use ($messageId): string {
                $message = OutboxMessage::query()
                    ->whereNull('published_at')
                    ->where('available_at', '<=', now())
                    ->lockForUpdate()
                    ->find($messageId);

                if ($message === null) {
                    return 'skipped';
                }

                $message->attempts++;

                try {
                    $this->rabbitMQService->publish($message->payload);
                } catch (Throwable $exception) {
                    $delay = min(
                        3600,
                        60 * (2 ** min($message->attempts - 1, 6))
                    );

                    $message->available_at = now()->addSeconds($delay);
                    $message->last_error = get_class($exception);

                    if (! $message->save()) {
                        throw new RuntimeException('Failed to save outbox retry state.');
                    }

                    return 'failed';
                }

                $message->published_at = now();
                $message->last_error = null;

                if (! $message->save()) {
                    throw new RuntimeException('Failed to save outbox publishing state.');
                }

                return 'published';
            });

            if ($result === 'published') {
                $published++;
            } elseif ($result === 'failed') {
                $failed++;
            }
        }

        return [
            'published' => $published,
            'failed' => $failed,
        ];
    }
}