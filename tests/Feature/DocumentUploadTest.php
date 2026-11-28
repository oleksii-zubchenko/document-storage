<?php

namespace Tests\Feature;

use App\Models\Document;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DocumentUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_pdf_document_can_be_uploaded(): void
    {
        Storage::fake('local');

        $file = UploadedFile::fake()->createWithContent(
            'document.pdf',
            "%PDF-1.4\n%%EOF"
        );

        $response = $this->postJson(
            route('documents.store'),
            ['file' => $file]
        );

        $response->assertCreated();

        $this->assertDatabaseCount('documents', 1);

        $document = Document::query()->firstOrFail();

        $this->assertSame('document.pdf', $document->original_name);
        $this->assertSame('application/pdf', $document->mime_type);
        $this->assertSame($file->getSize(), $document->size);

        Storage::disk('local')->assertExists($document->path);
    }

    public function test_file_larger_than_10_mb_is_rejected(): void
    {
        Storage::fake('local');

        $file = UploadedFile::fake()->create(
            'large.pdf',
            10241,
            'application/pdf'
        );

        $response = $this->postJson(
            route('documents.store'),
            ['file' => $file]
        );

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('file');

        $this->assertDatabaseCount('documents', 0);
        $this->assertEmpty(Storage::disk('local')->allFiles());
    }

    public function test_unsupported_file_type_is_rejected(): void
    {
        Storage::fake('local');

        $file = UploadedFile::fake()->image('photo.jpg');

        $response = $this->postJson(
            route('documents.store'),
            ['file' => $file]
        );

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('file');

        $this->assertDatabaseCount('documents', 0);
        $this->assertEmpty(Storage::disk('local')->allFiles());
    }

    public function test_disguised_pdf_file_is_rejected(): void
    {
        Storage::fake('local');

        $path = tempnam(sys_get_temp_dir(), 'fake_pdf_');

        try {
            file_put_contents($path, 'This is not a PDF document.');

            $file = new UploadedFile(
                $path,
                'fake.pdf',
                'application/pdf',
                null,
                true
            );

            $response = $this->postJson(
                route('documents.store'),
                ['file' => $file]
            );

            $response->assertUnprocessable();
            $response->assertJsonValidationErrors('file');

            $this->assertDatabaseCount('documents', 0);
            $this->assertEmpty(Storage::disk('local')->allFiles());
        } finally {
            unlink($path);
        }
    }

    public function test_document_expires_after_24_hours(): void
    {
        Storage::fake('local');

        $this->freezeTime();

        $file = UploadedFile::fake()->createWithContent(
            'document.pdf',
            "%PDF-1.4\n%%EOF"
        );

        $response = $this->postJson(
            route('documents.store'),
            ['file' => $file]
        );

        $response->assertCreated();

        $document = Document::query()->firstOrFail();

        $this->assertEquals(
            now()->addHours(24)->timestamp,
            $document->expires_at->timestamp
        );
    }

    public function test_docx_document_can_be_uploaded(): void
    {
        Storage::fake('local');

        $file = new UploadedFile(
            base_path('tests/Fixtures/document.docx'),
            'document.docx',
            null,
            null,
            true
        );

        $response = $this->postJson(
            route('documents.store'),
            ['file' => $file]
        );

        $response->assertCreated();

        $this->assertDatabaseCount('documents', 1);

        $document = Document::query()->firstOrFail();

        $this->assertSame('document.docx', $document->original_name);

        $this->assertSame(
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            $document->mime_type
        );

        $this->assertSame($file->getSize(), $document->size);

        Storage::disk('local')->assertExists($document->path);
    }
}