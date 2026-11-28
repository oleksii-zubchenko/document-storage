import $ from 'jquery';

$(function () {
    const $form = $('#upload-form');

    if (!$form.length) {
        return;
    }

    const $fileInput = $('#document-file');
    const $dropZone = $('#drop-zone');
    const $uploadButton = $('#upload-button');
    const $removeButton = $('#remove-file');
    const $selectedFile = $('#selected-file');
    const $progress = $('#upload-progress');
    const $progressBar = $('#progress-bar');
    const $alert = $('#upload-alert');

    const maxFileSize = 10 * 1024 * 1024;
    const allowedExtensions = ['pdf', 'docx'];

    let selectedFile = null;
    let isUploading = false;

    function showAlert(type, message) {
        $alert
            .removeClass('d-none alert-success alert-danger')
            .addClass(`alert-${type}`)
            .text(message);
    }

    function hideAlert() {
        $alert.addClass('d-none').text('');
    }

    function updateProgress(percent) {
        $progressBar.css('width', `${percent}%`);
        $progressBar.parent().attr('aria-valuenow', percent);
        $('#progress-percent').text(`${percent}%`);
    }

    function resetFile() {
        selectedFile = null;

        $fileInput.val('');
        $selectedFile.addClass('d-none');
        $uploadButton.prop('disabled', true);

        $('#file-name').text('');
        $('#file-size').text('');
    }

    function selectFile(file) {
        if (isUploading || !file) {
            return;
        }

        hideAlert();
        resetFile();

        const extension = file.name
            .split('.')
            .pop()
            .toLowerCase();

        if (!allowedExtensions.includes(extension)) {
            showAlert('danger', 'Only PDF and DOCX files are allowed.');
            return;
        }

        if (file.size > maxFileSize) {
            showAlert('danger', 'The file must not exceed 10 MB.');
            return;
        }

        if (file.size === 0) {
            showAlert('danger', 'The selected file is empty.');
            return;
        }

        selectedFile = file;

        $('#file-name').text(file.name);
        $('#file-size').text(
            `${(file.size / 1024 / 1024).toFixed(2)} MB`
        );

        $selectedFile.removeClass('d-none');
        $uploadButton.prop('disabled', false);
    }

    $fileInput.on('change', function () {
        selectFile(this.files[0]);
    });

    $removeButton.on('click', function () {
        if (!isUploading) {
            resetFile();
            hideAlert();
        }
    });

    $dropZone.on('dragover', function (event) {
        event.preventDefault();

        if (!isUploading) {
            $dropZone.addClass('is-dragover');
        }
    });

    $dropZone.on('dragleave', function () {
        $dropZone.removeClass('is-dragover');
    });

    $dropZone.on('drop', function (event) {
        event.preventDefault();
        $dropZone.removeClass('is-dragover');

        if (isUploading) {
            return;
        }

        const files = event.originalEvent.dataTransfer.files;

        if (files.length !== 1) {
            showAlert('danger', 'Please select one document at a time.');
            return;
        }

        selectFile(files[0]);
    });

    $form.on('submit', function (event) {
        event.preventDefault();

        if (!selectedFile || isUploading) {
            return;
        }

        hideAlert();

        isUploading = true;

        $uploadButton.prop('disabled', true).text('Uploading...');
        $removeButton.prop('disabled', true);
        $fileInput.prop('disabled', true);
        $dropZone.addClass('is-disabled');

        $progress.removeClass('d-none');
        updateProgress(0);

        const formData = new FormData();

        formData.append('file', selectedFile);

        $.ajax({
            url: $form.attr('action'),
            method: 'POST',
            data: formData,
            processData: false,
            contentType: false,
            dataType: 'json',

            headers: {
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                'Accept': 'application/json',
            },

            xhr: function () {
                const xhr = $.ajaxSettings.xhr();

                if (xhr.upload) {
                    xhr.upload.addEventListener('progress', function (event) {
                        if (event.lengthComputable) {
                            const percent = Math.round(
                                (event.loaded / event.total) * 100
                            );

                            updateProgress(percent);
                        }
                    });
                }

                return xhr;
            },

            success: function () {
                updateProgress(100);
                resetFile();

                showAlert('success', 'Document uploaded successfully.');
            },

            error: function (xhr) {
                let message = 'Upload failed. Please try again.';

                if (xhr.status === 422) {
                    message = xhr.responseJSON?.errors?.file?.[0]
                        || 'Invalid document.';
                } else if (xhr.status === 413) {
                    message = 'The file is too large.';
                } else if (xhr.status === 419) {
                    message = 'Session expired. Please refresh the page.';
                } else if (xhr.status === 0) {
                    message = 'Network error. Please check your connection.';
                }

                showAlert('danger', message);
            },

            complete: function () {
                isUploading = false;

                $progress.addClass('d-none');
                $dropZone.removeClass('is-disabled');

                $fileInput.prop('disabled', false);
                $removeButton.prop('disabled', false);

                $uploadButton
                    .prop('disabled', !selectedFile)
                    .text('Upload document');
            },
        });
    });
});