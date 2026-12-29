<?php

declare(strict_types=1);

use App\Core\Csrf;

$baseUrl = defined('BASE_URL') ? BASE_URL : '';
$serverCsrfToken = class_exists(Csrf::class) ? Csrf::token() : '';
?>

<!-- Simple Role-Based Permanent Account Deletion Modal -->
<div class="modal fade" id="modalAccountPermanentDeletion" tabindex="-1" aria-labelledby="modalAccountPermanentDeletionTitle" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-danger shadow-lg">
            <div class="modal-header bg-danger text-white py-3">
                <h5 class="modal-title fw-bold d-flex align-items-center gap-2" id="modalAccountPermanentDeletionTitle">
                    <i class="bi bi-exclamation-triangle-fill"></i> Permanently Delete Account
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-dark fw-semibold mb-3">
                    Are you sure you want to permanently delete this account?
                </p>

                <div class="card bg-light border mb-3">
                    <div class="card-body p-3 small">
                        <div class="mb-1 d-flex justify-content-between">
                            <span class="text-secondary">Name:</span>
                            <strong class="text-dark" id="delModalTargetUserName">—</strong>
                        </div>
                        <div class="mb-1 d-flex justify-content-between">
                            <span class="text-secondary">Role:</span>
                            <strong class="text-dark text-capitalize" id="delModalTargetUserRole">—</strong>
                        </div>
                        <div class="mb-0 d-flex justify-content-between align-items-center">
                            <span class="text-secondary">Status:</span>
                            <span class="badge bg-danger text-uppercase px-2 py-1" id="delModalTargetUserStatusBadge"><i class="bi bi-pause-circle me-1"></i> Suspended</span>
                        </div>
                    </div>
                </div>

                <div class="alert alert-danger py-2 px-3 small d-flex align-items-start gap-2 mb-3">
                    <i class="bi bi-shield-slash-fill text-danger fs-5 mt-0"></i>
                    <div>This action will permanently remove the account from the database and cannot be undone.</div>
                </div>

                <div class="mb-3">
                    <label for="delInputConfirmPhrase" class="form-label fw-bold small text-dark mb-1">
                        Type <code class="text-danger fw-bold">DELETE</code> to confirm
                    </label>
                    <input type="text" class="form-control form-control-sm font-monospace text-uppercase" id="delInputConfirmPhrase" placeholder="DELETE" autocomplete="off" oninput="validateAccountDeletionForm()">
                    <div class="form-text small text-muted">You must type exactly <strong>DELETE</strong> to enable permanent removal.</div>
                </div>

                <div id="delModalActionError" class="alert alert-danger py-2 px-3 small mb-3" style="display: none;"></div>
                <div id="delModalActionSuccess" class="alert alert-success py-2 px-3 small mb-3" style="display: none;"></div>

                <div class="d-flex justify-content-between align-items-center pt-3 border-top">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal"><i class="bi bi-arrow-return-left me-1" aria-hidden="true"></i>Cancel &amp; Keep Account</button>
                    <button type="button" id="delBtnExecutePermanentDelete" class="btn btn-danger btn-sm px-4 fw-bold shadow-sm" disabled onclick="executeAccountDeletion()">
                        <i class="bi bi-trash3-fill me-1"></i> Permanently Delete
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    'use strict';

    const BASE_URL = '<?php echo $baseUrl; ?>';
    const SERVER_CSRF_TOKEN = '<?php echo $serverCsrfToken; ?>';
    let currentDeleteUrl = '';

    window.openAccountDeletionModal = function(userId, role, name, email, customDeleteUrl, currentStatus) {
        document.getElementById('delModalTargetUserName').innerText = name || ('User #' + userId);
        document.getElementById('delModalTargetUserRole').innerText = role ? role.replace('_', ' ') : 'Account';

        const statusEl = document.getElementById('delModalTargetUserStatusBadge');
        if (statusEl) {
            const st = (currentStatus || 'suspended').toLowerCase();
            if (st === 'rejected') {
                statusEl.className = 'badge bg-danger text-uppercase px-2 py-1';
                statusEl.innerHTML = '<i class="bi bi-x-circle me-1"></i> Rejected';
            } else if (st === 'offboarded') {
                statusEl.className = 'badge bg-secondary text-uppercase px-2 py-1';
                statusEl.innerHTML = '<i class="bi bi-person-x me-1"></i> Offboarded';
            } else {
                statusEl.className = 'badge bg-danger text-uppercase px-2 py-1';
                statusEl.innerHTML = '<i class="bi bi-pause-circle me-1"></i> Suspended';
            }
        }

        // Determine target deletion URL if not explicitly provided
        if (customDeleteUrl) {
            currentDeleteUrl = customDeleteUrl;
        } else {
            const rolePlural = role.endsWith('s') ? role : (role === 'student' ? 'students' : 'supervisors');
            currentDeleteUrl = `${BASE_URL}/admin/${rolePlural}/${userId}/delete`;
        }

        // Reset input and states
        const phraseInput = document.getElementById('delInputConfirmPhrase');
        const submitBtn = document.getElementById('delBtnExecutePermanentDelete');
        const errEl = document.getElementById('delModalActionError');
        const succEl = document.getElementById('delModalActionSuccess');

        phraseInput.value = '';
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<i class="bi bi-trash3-fill me-1"></i> Permanently Delete';
        if (errEl) {
            errEl.style.display = 'none';
            errEl.innerText = '';
        }
        if (succEl) {
            succEl.style.display = 'none';
            succEl.innerText = '';
        }

        const modalEl = document.getElementById('modalAccountPermanentDeletion');
        const modal = new bootstrap.Modal(modalEl);
        modal.show();

        setTimeout(() => phraseInput.focus(), 300);
    };

    window.validateAccountDeletionForm = function() {
        const phrase = document.getElementById('delInputConfirmPhrase').value.trim();
        const btn = document.getElementById('delBtnExecutePermanentDelete');
        btn.disabled = (phrase !== 'DELETE');
    };

    window.executeAccountDeletion = function() {
        const phrase = document.getElementById('delInputConfirmPhrase').value.trim();
        const btn = document.getElementById('delBtnExecutePermanentDelete');
        const errEl = document.getElementById('delModalActionError');
        const succEl = document.getElementById('delModalActionSuccess');

        if (phrase !== 'DELETE') {
            if (errEl) {
                errEl.innerText = 'Please type DELETE to confirm permanent deletion.';
                errEl.style.display = 'block';
            }
            return;
        }

        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status"></span> Deleting...';
        if (errEl) errEl.style.display = 'none';
        if (succEl) succEl.style.display = 'none';

        // Retrieve CSRF token from multiple reliable sources
        let token = SERVER_CSRF_TOKEN;
        if (!token) {
            const csrfInput = document.querySelector('input[name="csrf_token"]') || document.querySelector('input[name="_token"]');
            if (csrfInput) token = csrfInput.value;
        }
        if (!token) {
            const metaCsrf = document.querySelector('meta[name="csrf-token"]');
            if (metaCsrf) token = metaCsrf.getAttribute('content');
        }

        const formData = new FormData();
        formData.append('confirmation', 'DELETE');
        formData.append('csrf_token', token || '');
        formData.append('_token', token || '');

        fetch(currentDeleteUrl, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': token || '',
                'Accept': 'application/json'
            },
            body: formData
        })
        .then(async (res) => {
            let data = null;
            try {
                data = await res.json();
            } catch (jsonErr) {
                data = null;
            }

            if (!res.ok || !data || !data.success) {
                btn.disabled = false;
                btn.innerHTML = '<i class="bi bi-trash3-fill me-1"></i> Permanently Delete';
                const errorText = (data && (data.message || data.error)) 
                    ? (data.message || data.error) 
                    : ('Deletion failed (HTTP status ' + res.status + ').');
                if (errEl) {
                    errEl.innerText = errorText;
                    errEl.style.display = 'block';
                }
                return;
            }

            if (succEl) {
                succEl.innerText = data.message || 'The account has been permanently deleted.';
                succEl.style.display = 'block';
            }

            setTimeout(() => {
                const modalEl = document.getElementById('modalAccountPermanentDeletion');
                const modalInstance = bootstrap.Modal.getInstance(modalEl);
                if (modalInstance) modalInstance.hide();
                window.location.reload();
            }, 900);
        })
        .catch(err => {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-trash3-fill me-1"></i> Permanently Delete';
            if (errEl) {
                errEl.innerText = 'Network error: ' + err.message;
                errEl.style.display = 'block';
            }
        });
    };
})();
</script>
