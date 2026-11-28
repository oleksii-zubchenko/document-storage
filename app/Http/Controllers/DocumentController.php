<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDocumentRequest;
use App\Models\Document;
use App\Services\DocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DocumentController extends Controller
{
    public function __construct(
        private readonly DocumentService $documentService
    ) {}

    public function create(): View
    {
        return view('documents.create');
    }

    public function index(): View|RedirectResponse
    {
        $documents = Document::query()
            ->latest()
            ->orderByDesc('id')
            ->paginate(20);

        if ($documents->total() > 0 && $documents->currentPage() > $documents->lastPage()) {
            return redirect()->route('documents.index', ['page' => $documents->lastPage()]);
        }

        return view('documents.index', [
            'documents' => $documents,
        ]);
    }

    public function store(StoreDocumentRequest $request): JsonResponse
    {
        $document = $this->documentService->store(
            $request->file('file')
        );

        return response()->json([
            'message' => 'Document uploaded successfully.',
            'document' => [
                'id' => $document->id,
                'original_name' => $document->original_name,
                'size' => $document->size,
                'expires_at' => $document->expires_at,
            ],
        ], 201);
    }

    public function destroy(Document $document): JsonResponse
    {
        $deleted = $this->documentService->delete($document);

        return response()->json([
            'message' => $deleted
                ? 'Document deleted successfully.'
                : 'Document has already been deleted.',
        ]);
    }
}
