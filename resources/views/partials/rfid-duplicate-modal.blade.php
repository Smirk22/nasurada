<div
    class="modal fade"
    id="rfidDuplicateModal"
    tabindex="-1"
    aria-labelledby="rfidDuplicateModalLabel"
    aria-describedby="rfidDuplicateModalMessage"
    aria-hidden="true"
    style="z-index: 1090;"
>
    <div class="modal-dialog modal-dialog-centered" style="max-width: 420px;">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 1rem;">
            <div class="modal-body text-center px-4 py-4">
                <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-danger-subtle text-danger mb-3"
                     style="width: 64px; height: 64px;">
                    <i class="bi bi-exclamation-triangle-fill fs-3" aria-hidden="true"></i>
                </div>
                <h5 class="fw-bold text-dark mb-2" id="rfidDuplicateModalLabel">RFID already registered</h5>
                <p class="text-secondary small mb-4" id="rfidDuplicateModalMessage">
                    This RFID tag is already assigned to another record. Please scan a different tag.
                </p>
                <button type="button" class="btn btn-ieti fw-semibold px-4" data-bs-dismiss="modal">
                    Scan another tag
                </button>
            </div>
        </div>
    </div>
</div>

<script>
    (function () {
        const modalElement = document.getElementById('rfidDuplicateModal');
        const messageElement = document.getElementById('rfidDuplicateModalMessage');

        if (!modalElement || !messageElement) {
            return;
        }

        window.showRfidDuplicateModal = function (message) {
            messageElement.textContent = message || 'This RFID tag is already assigned to another record. Please scan a different tag.';
            bootstrap.Modal.getOrCreateInstance(modalElement).show();
        };
    })();
</script>
