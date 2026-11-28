@extends('layouts.app')

@section('title', 'Manage Documents')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h1 class="fw-bold">Manage documents</h1>
            <p class="text-secondary mb-0">
                View and manage your uploaded documents.
            </p>
        </div>

        <a href="{{ route('documents.create') }}"
           class="btn btn-primary">
            Upload document
        </a>
    </div>

    <div id="documents-alert"
         class="alert d-none"
         role="alert">
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body p-4">

            <div class="d-flex justify-content-between align-items-center mb-4">
                <h5 class="mb-0">Uploaded documents</h5>

                <span class="badge bg-secondary">
                    Total: {{ $documents->total() }}
                </span>
            </div>

            @if ($documents->isEmpty())

                <div class="text-center py-5">
                    <h5>No documents found</h5>

                    <p class="text-secondary">
                        Upload a document to get started.
                    </p>

                    <a href="{{ route('documents.create') }}"
                       class="btn btn-outline-primary">
                        Upload document
                    </a>
                </div>

            @else

                <p id="documents-scroll-hint" class="small text-secondary mb-2" hidden>
                    Scroll horizontally to see more columns.
                </p>

                <div id="documents-table-container" class="table-responsive">
                    <table class="table table-hover align-middle mb-0">

                        <thead class="table-light">
                            <tr>
                                <th>File name</th>
                                <th>Type</th>
                                <th>Size</th>
                                <th>Uploaded at</th>
                                <th>Expires at</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>

                        <tbody>
                            @foreach ($documents as $document)
                                <tr data-document-id="{{ $document->id }}">

                                    <td class="text-break"
                                        style="min-width: 180px; max-width: 300px;">
                                        {{ $document->original_name }}
                                    </td>

                                    <td>
                                        <span class="badge text-bg-light border">
                                            {{ strtoupper(pathinfo($document->stored_name, PATHINFO_EXTENSION)) }}
                                        </span>
                                    </td>

                                    <td class="text-nowrap">
                                        {{ number_format($document->size / 1024 / 1024, 2) }} MB
                                    </td>

                                    <td class="text-nowrap">
                                        {{ $document->created_at->format('d M Y, H:i') }}
                                    </td>

                                    <td class="text-nowrap">
                                        {{ $document->expires_at->format('d M Y, H:i') }}
                                    </td>

                                    <td class="text-end">
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-outline-danger delete-document"
                                            data-url="{{ route('documents.destroy', $document) }}"
                                            data-name="{{ $document->original_name }}"
                                        >
                                            Delete
                                        </button>
                                    </td>

                                </tr>
                            @endforeach
                        </tbody>

                    </table>
                </div>

                <div class="mt-4">
                    {{ $documents->links('pagination::bootstrap-5') }}
                </div>

            @endif

        </div>
    </div>

    <p class="small text-secondary mt-3">
        Documents are automatically deleted after 24 hours.
    </p>
<div class="modal fade"
     id="deleteDocumentModal"
     tabindex="-1"
     aria-labelledby="deleteDocumentModalLabel"
     aria-hidden="true">

    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title"
                    id="deleteDocumentModalLabel">
                    Delete document?
                </h5>

                <button type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                        aria-label="Close">
                </button>
            </div>

            <div class="modal-body">

                <p>
                    Are you sure you want to delete this document?
                </p>

                <div class="bg-light border rounded p-3 mb-3">
                    <strong id="delete-document-name"
                            class="text-break">
                    </strong>
                </div>

                <p class="small text-secondary mb-0">
                    This action cannot be undone.
                </p>

            </div>

            <div class="modal-footer">

                <button type="button"
                        class="btn btn-outline-secondary"
                        data-bs-dismiss="modal">
                    Cancel
                </button>

                <button type="button"
                        id="confirm-delete"
                        class="btn btn-danger">
                    Delete document
                </button>

            </div>

        </div>
    </div>
</div>
@endsection
