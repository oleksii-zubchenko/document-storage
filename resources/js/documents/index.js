import $ from 'jquery';
import { Modal } from 'bootstrap';

$(function () {
    const modalElement = document.getElementById('deleteDocumentModal');

    if (!modalElement) {
        return;
    }

    const modal = new Modal(modalElement);
    const $modal = $(modalElement);
    const $confirmButton = $('#confirm-delete');
    const $alert = $('#documents-alert');
    const tableContainer = document.getElementById('documents-table-container');
    const scrollHint = document.getElementById('documents-scroll-hint');

    let deleteUrl = null;
    let deleteTrigger = null;
    let isDeleting = false;

    if (tableContainer && scrollHint) {
        const updateScrollHint = () => {
            scrollHint.hidden = tableContainer.scrollWidth <= tableContainer.clientWidth;
        };
        const observer = new ResizeObserver(updateScrollHint);
        observer.observe(tableContainer);
        observer.observe(tableContainer.querySelector('table'));
        updateScrollHint();
    }

    function showAlert(type, message) {
        $alert
            .removeClass('d-none alert-success alert-danger')
            .addClass(`alert-${type}`)
            .text(message);
    }

    $(document).on('click', '.delete-document', function () {
        if (isDeleting) {
            return;
        }

        deleteUrl = $(this).attr('data-url');
        deleteTrigger = this;

        $('#delete-document-name').text(
            $(this).attr('data-name')
        );

        $alert.addClass('d-none').text('');

        modal.show();
    });

    $modal.on('hide.bs.modal', function (event) {
        if (isDeleting) {
            event.preventDefault();
            return;
        }

        // Clear modal focus before Bootstrap sets aria-hidden.
        const focusedElement = document.activeElement;
        if (modalElement.contains(focusedElement)) {
            focusedElement.blur();
        }
    });

    $modal.on('hidden.bs.modal', function () {
        deleteUrl = null;
        const trigger = deleteTrigger;
        deleteTrigger = null;

        if (trigger?.isConnected) {
            trigger.focus({ preventScroll: true });
        }
    });

    $confirmButton.on('click', function () {
        if (!deleteUrl || isDeleting) {
            return;
        }

        isDeleting = true;

        $confirmButton
            .prop('disabled', true)
            .text('Deleting...');

        $modal.find('[data-bs-dismiss="modal"]')
            .prop('disabled', true);

        $.ajax({
            url: deleteUrl,
            method: 'DELETE',
            dataType: 'json',

            headers: {
                'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
                'Accept': 'application/json',
            },

            success: function () {
                refreshDocuments();
            },

            error: function (xhr) {
                let message = 'Failed to delete the document. Please try again.';

                if (xhr.status === 404) {
                    refreshDocuments();
                    return;
                }

                if (xhr.status === 419) {
                    message = 'Session expired. Please refresh the page.';
                } else if (xhr.status === 0) {
                    message = 'Network error. Please check your connection.';
                }

                isDeleting = false;

                modal.hide();

                showAlert('danger', message);
            },

            complete: function () {
                isDeleting = false;

                $confirmButton
                    .prop('disabled', false)
                    .text('Delete document');

                $modal.find('[data-bs-dismiss="modal"]')
                    .prop('disabled', false);
            },
        });
    });

    function refreshDocuments() {
        const url = new URL(window.location.href);
        const page = Number(url.searchParams.get('page') || 1);
        const rows = $('tr[data-document-id]').length;

        if (rows === 1 && page > 1) {
            url.searchParams.set('page', page - 1);
        }

        window.location.replace(url.toString());
    }
});
