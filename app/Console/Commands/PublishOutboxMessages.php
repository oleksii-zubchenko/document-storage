<?php

namespace App\Console\Commands;

use App\Services\OutboxPublisher;
use Illuminate\Console\Command;

class PublishOutboxMessages extends Command
{
    protected $signature = 'outbox:publish';

    protected $description = 'Publish pending outbox messages to RabbitMQ';

    public function handle(OutboxPublisher $publisher): int
    {
        $result = $publisher->publishPending();

        $this->info("Published messages: {$result['published']}");

        if ($result['failed'] > 0) {
            $this->error("Failed messages: {$result['failed']}");
        } else {
            $this->info('Failed messages: 0');
        }

        return $result['failed'] > 0
            ? self::FAILURE
            : self::SUCCESS;
    }
}