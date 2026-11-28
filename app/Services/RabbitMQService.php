<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use RuntimeException;
use Throwable;

class RabbitMQService
{
    public function publish(array $payload): void
    {
        $connection = null;
        $channel = null;

        try {
            $connection = new AMQPStreamConnection(
                config('rabbitmq.host'),
                config('rabbitmq.port'),
                config('rabbitmq.user'),
                config('rabbitmq.password'),
                config('rabbitmq.vhost')
            );

            $channel = $connection->channel();

            $queue = config('rabbitmq.queue');

            $channel->queue_declare(
                $queue,
                false,
                true,
                false,
                false
            );

            $message = new AMQPMessage(
                json_encode($payload, JSON_THROW_ON_ERROR),
                [
                    'content_type' => 'application/json',
                    'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
                ]
            );

            $channel->confirm_select();

            $returned = false;
            $rejected = false;

            $channel->set_return_listener(
                function () use (&$returned): void {
                    $returned = true;
                }
            );

            $channel->set_nack_handler(
                function (AMQPMessage $message) use (&$rejected): void {
                    $rejected = true;
                }
            );

            $channel->basic_publish(
                $message,
                '',
                $queue,
                true
            );

            $channel->wait_for_pending_acks_returns(5);

            if ($returned) {
                throw new RuntimeException(
                    'RabbitMQ could not route the message.'
                );
            }

            if ($rejected) {
                throw new RuntimeException(
                    'RabbitMQ rejected the message.'
                );
            }
        } finally {
            try {
                $channel?->close();
            } catch (Throwable $exception) {
                $this->logCleanupError($exception);
            }

            try {
                $connection?->close();
            } catch (Throwable $exception) {
                $this->logCleanupError($exception);
            }
        }
    }

    private function logCleanupError(Throwable $exception): void
    {
        try {
            Log::warning('RabbitMQ connection cleanup failed.', [
                'exception' => $exception,
            ]);
        } catch (Throwable) {
            // Preserve the original publishing outcome.
        }
    }
}