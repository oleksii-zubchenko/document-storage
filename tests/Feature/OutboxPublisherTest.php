<?php

namespace Tests\Feature;

use App\Models\OutboxMessage;
use App\Services\RabbitMQService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class OutboxPublisherTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_message_is_published_successfully(): void
    {
        $eventId = (string) Str::uuid();

        $payload = [
            'event_id' => $eventId,
            'event' => 'document.deleted',
            'document_id' => 1,
            'original_name' => 'document.pdf',
            'reason' => 'manual',
            'email' => 'admin@example.com',
            'deleted_at' => now()->toIso8601String(),
        ];

        $message = OutboxMessage::create([
            'event_id' => $eventId,
            'event_type' => 'document.deleted',
            'payload' => $payload,
            'attempts' => 0,
            'available_at' => now()->subMinute(),
        ]);

        $this->mock(
            RabbitMQService::class,
            function (MockInterface $mock) use ($payload): void {
                $mock->shouldReceive('publish')
                    ->once()
                    ->with($payload)
                    ->andReturnNull();
            }
        );

        $this->artisan('outbox:publish')
            ->assertSuccessful();

        $message->refresh();

        $this->assertNotNull($message->published_at);
        $this->assertSame(1, $message->attempts);
        $this->assertNull($message->last_error);
    }

    public function test_failed_message_is_scheduled_for_retry(): void
    {
        $eventId = (string) Str::uuid();

        $payload = [
            'event_id' => $eventId,
            'event' => 'document.deleted',
            'document_id' => 1,
            'original_name' => 'document.pdf',
            'reason' => 'manual',
            'email' => 'admin@example.com',
            'deleted_at' => now()->toIso8601String(),
        ];

        $message = OutboxMessage::create([
            'event_id' => $eventId,
            'event_type' => 'document.deleted',
            'payload' => $payload,
            'attempts' => 0,
            'available_at' => now()->subMinute(),
        ]);

        $this->mock(
            RabbitMQService::class,
            function (MockInterface $mock) use ($payload): void {
                $mock->shouldReceive('publish')
                    ->once()
                    ->with($payload)
                    ->andThrow(new RuntimeException('RabbitMQ unavailable'));
            }
        );

        $this->artisan('outbox:publish')->run();

        $message->refresh();

        $this->assertNull($message->published_at);
        $this->assertSame(1, $message->attempts);
        $this->assertNotNull($message->last_error);
        $this->assertTrue($message->available_at->isFuture());

        $this->assertDatabaseCount('outbox_messages', 1);
    }

    public function test_failed_message_can_be_published_on_retry(): void
    {
        $eventId = (string) Str::uuid();

        $payload = [
            'event_id' => $eventId,
            'event' => 'document.deleted',
            'document_id' => 1,
            'original_name' => 'document.pdf',
            'reason' => 'manual',
            'email' => 'admin@example.com',
            'deleted_at' => now()->toIso8601String(),
        ];

        $message = OutboxMessage::create([
            'event_id' => $eventId,
            'event_type' => 'document.deleted',
            'payload' => $payload,
            'attempts' => 1,
            'available_at' => now()->subMinute(),
            'last_error' => 'RabbitMQ unavailable',
        ]);

        $this->mock(
            RabbitMQService::class,
            function (MockInterface $mock) use ($payload): void {
                $mock->shouldReceive('publish')
                    ->once()
                    ->with($payload)
                    ->andReturnNull();
            }
        );

        $this->artisan('outbox:publish')
            ->assertSuccessful();

        $message->refresh();

        $this->assertNotNull($message->published_at);
        $this->assertSame(2, $message->attempts);
        $this->assertNull($message->last_error);
    }

    public function test_published_message_is_not_published_again(): void
    {
        $eventId = (string) Str::uuid();

        $message = OutboxMessage::create([
            'event_id' => $eventId,
            'event_type' => 'document.deleted',
            'payload' => [
                'event_id' => $eventId,
                'event' => 'document.deleted',
            ],
            'attempts' => 1,
            'available_at' => now()->subMinute(),
            'published_at' => now()->subMinute(),
        ]);

        $this->mock(
            RabbitMQService::class,
            function (MockInterface $mock): void {
                $mock->shouldNotReceive('publish');
            }
        );

        $this->artisan('outbox:publish')
            ->assertSuccessful();

        $message->refresh();

        $this->assertSame(1, $message->attempts);
        $this->assertNotNull($message->published_at);
    }

    public function test_message_is_not_published_before_available_at(): void
    {
        $eventId = (string) Str::uuid();

        $message = OutboxMessage::create([
            'event_id' => $eventId,
            'event_type' => 'document.deleted',
            'payload' => [
                'event_id' => $eventId,
                'event' => 'document.deleted',
            ],
            'attempts' => 0,
            'available_at' => now()->addMinutes(10),
        ]);

        $this->mock(
            RabbitMQService::class,
            function (MockInterface $mock): void {
                $mock->shouldNotReceive('publish');
            }
        );

        $this->artisan('outbox:publish')
            ->assertSuccessful();

        $message->refresh();

        $this->assertNull($message->published_at);
        $this->assertSame(0, $message->attempts);
    }
}