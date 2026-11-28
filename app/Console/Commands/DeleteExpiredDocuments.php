<?php

namespace App\Console\Commands;

use App\Models\Document;
use App\Services\DocumentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class DeleteExpiredDocuments extends Command
{
    protected $signature = 'documents:delete-expired';

    protected $description = 'Delete expired documents and create notification events';

    public function handle(DocumentService $documentService): int
    {
        $deleted = 0;
        $failed = 0;

        Document::query()
            ->where('expires_at', '<=', now())
            ->chunkById(100, function ($documents) use (
                $documentService,
                &$deleted,
                &$failed
            ): void {
                foreach ($documents as $document) {
                    try {
                        if ($documentService->delete($document, 'expired')) {
                            $deleted++;
                        }
                    } catch (Throwable $exception) {
                        $failed++;

                        Log::error('Failed to delete expired document.', [
                            'document_id' => $document->id,
                            'exception' => $exception,
                        ]);

                        $this->error(
                            "Failed to delete document: {$document->id}"
                        );
                    }
                }
            });

        $this->info("Deleted documents: {$deleted}");
        $this->info("Failed deletions: {$failed}");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}