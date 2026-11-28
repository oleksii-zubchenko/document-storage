@extends('layouts.app')

@section('title', 'Upload Document')

@section('content')
    <div class="row justify-content-center">
        <div class="col-lg-8">

            <div class="mb-4">
                <h1 class="fw-bold">Upload document</h1>
                <p class="text-secondary">
                    Upload and store your documents for 24 hours.
                </p>
            </div>

            <div class="card border-0 shadow-sm">
                <div class="card-body p-4">

                    <div id="upload-alert"
                         class="alert d-none"
                         role="alert">
                    </div>

                    <form id="upload-form"
                          action="{{ route('documents.store') }}"
                          method="POST"
                          enctype="multipart/form-data">

                        @csrf

                        <div id="drop-zone" class="upload-zone">

                            <h5 class="fw-semibold upload-instructions-pointer">
                                Drag & drop your document
                            </h5>

                            <p class="text-secondary upload-instructions-pointer">
                                or browse files from your computer
                            </p>

                            <h5 class="fw-semibold upload-instructions-touch">
                                Choose a document
                            </h5>

                            <input type="file"
                                   id="document-file"
                                   name="file"
                                   accept=".pdf,.docx"
                                   class="visually-hidden">

                            <label for="document-file"
                                   class="btn btn-outline-primary">
                                Choose file
                            </label>

                            <p class="small text-secondary mt-3 mb-0">
                                PDF or DOCX · Maximum 10 MB
                            </p>

                        </div>

                        <div id="selected-file"
                             class="alert alert-light border mt-3 d-none">

                            <div class="d-flex align-items-center justify-content-between gap-3">

                                <div class="text-break">
                                    <strong id="file-name"></strong>
                                    <div id="file-size"
                                         class="small text-secondary">
                                    </div>
                                </div>

                                <button type="button"
                                        id="remove-file"
                                        class="btn btn-sm btn-outline-danger">
                                    Remove
                                </button>

                            </div>
                        </div>

                        <div id="upload-progress"
                             class="mt-4 d-none">

                            <div class="d-flex justify-content-between mb-2">
                                <span>Uploading...</span>
                                <span id="progress-percent">0%</span>
                            </div>

                            <div class="progress"
                                 role="progressbar"
                                 aria-label="Upload progress"
                                 aria-valuenow="0"
                                 aria-valuemin="0"
                                 aria-valuemax="100">

                                <div id="progress-bar"
                                     class="progress-bar progress-bar-striped progress-bar-animated"
                                     style="width: 0%">
                                </div>

                            </div>
                        </div>

                        <button type="submit"
                                id="upload-button"
                                class="btn btn-primary w-100 mt-4"
                                disabled>
                            Upload document
                        </button>

                    </form>

                    <hr class="my-4">

                    <p class="small text-secondary mb-0">
                        Documents are automatically deleted after 24 hours.
                    </p>

                </div>
            </div>

        </div>
    </div>
@endsection
