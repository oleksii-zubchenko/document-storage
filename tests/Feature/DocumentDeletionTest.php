<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\OutboxMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_document_can_be_deleted_manually(): void
    {
        Storage::fake('local');

        $file = UploadedFile::fake()->createWithContent(
            'document.pdf',
            "%PDF-1.4\n%%EOF"
        );

        $this->postJson(
            route('documents.store'),
            ['file' => $file]
        )->assertCreated();

        $document = Document::query()->firstOrFail();

        Storage::disk('local')->assertExists($document->path);

        $response = $this->deleteJson(
            route('documents.destroy', $document)
        );

        $response->assertOk();

        $this->assertDatabaseMissing('documents', [
            'id' => $document->id,
        ]);

        Storage::disk('local')->assertMissing($document->path);

        $this->assertDatabaseCount('outbox_messages', 1);

        $message = OutboxMessage::query()->firstOrFail();

        $this->assertSame('document.deleted', $message->event_type);
        $this->assertSame('manual', $message->payload['reason']);
        $this->assertSame($document->id, $message->payload['document_id']);
        $this->assertSame(config('rabbitmq.notification_email'), $message->payload['email']);
    }

    public function test_expired_document_is_deleted_automatically(): void
    {
        Storage::fake('local');

        $file = UploadedFile::fake()->createWithContent(
            'document.pdf',
            "%PDF-1.4\n%%EOF"
        );

        $this->postJson(
            route('documents.store'),
            ['file' => $file]
        )->assertCreated();

        $document = Document::query()->firstOrFail();

        $document->update([
            'expires_at' => now()->subMinute(),
        ]);

        $this->artisan('documents:delete-expired')
            ->assertSuccessful();

        $this->assertDatabaseMissing('documents', [
            'id' => $document->id,
        ]);

        Storage::disk('local')->assertMissing($document->path);

        $this->assertDatabaseCount('outbox_messages', 1);

        $message = OutboxMessage::query()->firstOrFail();

        $this->assertSame('document.deleted', $message->event_type);
        $this->assertSame('expired', $message->payload['reason']);
        $this->assertSame($document->id, $message->payload['document_id']);
    }

    public function test_non_expired_document_is_not_deleted(): void
    {
        Storage::fake('local');

        $file = UploadedFile::fake()->createWithContent(
            'document.pdf',
            "%PDF-1.4\n%%EOF"
        );

        $this->postJson(
            route('documents.store'),
            ['file' => $file]
        )->assertCreated();

        $document = Document::query()->firstOrFail();

        $this->artisan('documents:delete-expired')
            ->assertSuccessful();

        $this->assertDatabaseHas('documents', [
            'id' => $document->id,
        ]);

        Storage::disk('local')->assertExists($document->path);

        $this->assertDatabaseCount('outbox_messages', 0);
    }

    public function test_repeated_deletion_does_not_create_duplicate_events(): void
    {
        Storage::fake('local');

        $file = UploadedFile::fake()->createWithContent(
            'document.pdf',
            "%PDF-1.4\n%%EOF"
        );

        $this->postJson(
            route('documents.store'),
            ['file' => $file]
        )->assertCreated();

        $document = Document::query()->firstOrFail();

        $url = route('documents.destroy', $document);

        $this->deleteJson($url)->assertOk();

        $this->deleteJson($url)->assertNotFound();

        $this->assertDatabaseCount('documents', 0);

        Storage::disk('local')->assertMissing($document->path);

        $this->assertDatabaseCount('outbox_messages', 1);
    }
}