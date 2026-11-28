<?php

namespace App\Services;

use App\Models\Document;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class DocumentService
{
    public function store(UploadedFile $file): Document
    {
        $storedName = Str::uuid() . '.' . $file->guessExtension();

        $path = $file->storeAs('documents', $storedName, 'local');

        if ($path === false) {
            throw new RuntimeException('Failed to store the document.');
        }

        try {
            return Document::create([
                'original_name' => $file->getClientOriginalName(),
                'stored_name' => $storedName,
                'path' => $path,
                'mime_type' => $file->getMimeType(),
                'size' => $file->getSize(),
                'expires_at' => now()->addHours(24),
            ]);
        } catch (Throwable $exception) {
            try {
                if (! Storage::disk('local')->delete($path)) {
                    throw new RuntimeException('Failed to clean up document.');
                }
            } catch (Throwable $cleanupException) {
                try {
                    Log::error('Document cleanup failed.', [
                        'path' => $path,
                        'exception' => $cleanupException,
                    ]);
                } catch (Throwable) {
                    // Preserve the original exception if logging fails.
                }
            }

            throw $exception;
        }
    }

    public function delete(Document $document): bool
    {
        return DB::transaction(function () use ($document): bool {
            $document = Document::query()
                ->lockForUpdate()
                ->find($document->id);

            if ($document === null) {
                return false;
            }

            $disk = Storage::disk('local');

            if (! $disk->delete($document->path)) {
                throw new RuntimeException('Failed to delete the document.');
            }

            if (! $document->delete()) {
                throw new RuntimeException('Failed to delete document metadata.');
            }

            return true;
        });
    }
}