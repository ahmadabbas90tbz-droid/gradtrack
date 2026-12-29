<!-- GradTrack Website-Native Confirmation Dialog Modal -->
<div class="modal fade" id="gtConfirmModal" tabindex="-1" aria-labelledby="gtConfirmModalTitle" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-dialog-centered" style="max-width: 440px;">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-body p-4 text-center">
                <div id="gtConfirmIconWrapper" class="mx-auto mb-3 d-inline-flex align-items-center justify-content-center rounded-circle" style="width: 56px; height: 56px; background-color: #fee2e2; color: #dc2626;">
                    <i id="gtConfirmIcon" class="bi bi-exclamation-triangle-fill fs-3"></i>
                </div>
                <h5 id="gtConfirmModalTitle" class="fw-bold mb-2 text-dark">Confirm Action</h5>
                <p id="gtConfirmModalMessage" class="text-secondary small mb-4 px-2" style="line-height: 1.5;"></p>
                <div class="d-flex gap-2 justify-content-center">
                    <button type="button" class="btn btn-light px-4 py-2 fw-semibold rounded-3 text-secondary border" id="gtConfirmCancelBtn" data-bs-dismiss="modal"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel</button>
                    <button type="button" class="btn btn-primary px-4 py-2 fw-semibold rounded-3 shadow-sm" id="gtConfirmOkBtn"><i class="bi bi-check-lg me-1" aria-hidden="true"></i>Confirm</button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- GradTrack Website-Native Toast Container -->
<div id="gtToastContainer" class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 1095;"></div>

