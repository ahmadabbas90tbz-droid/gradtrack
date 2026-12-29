<?php

declare(strict_types=1);

use App\Core\Csrf;

$baseUrl = defined('BASE_URL') ? BASE_URL : '';
$serverCsrfToken = class_exists(Csrf::class) ? Csrf::token() : '';
?>

<!-- Role-Based Student Group Deletion Modal -->
<div class="modal fade" id="modalDeleteStudentGroup" tabindex="-1" aria-labelledby="modalDeleteStudentGroupTitle" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-danger shadow-lg">
            <div class="modal-header bg-danger text-white py-3">
                <h5 class="modal-title fw-bold d-flex align-items-center gap-2" id="modalDeleteStudentGroupTitle">
                    <i class="bi bi-trash3-fill"></i> Delete Student Group
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-dark fw-semibold mb-3">
                    Are you sure you want to delete this student group?
                </p>

                <div class="card bg-light border mb-3">
                    <div class="card-body p-3 small">
                        <div class="mb-1 d-flex justify-content-between">
                            <span class="text-secondary">Group Code:</span>
                            <strong class="font-monospace text-dark" id="delGroupTargetCode">—</strong>
                        </div>
                        <div class="mb-1 d-flex justify-content-between">
                            <span class="text-secondary">Group Title:</span>
                            <strong class="text-dark text-truncate ms-2" style="max-width: 280px;" id="delGroupTargetName">—</strong>
                        </div>
                        <div class="mb-1 d-flex justify-content-between">
                            <span class="text-secondary">Academic Class:</span>
                            <span class="text-dark" id="delGroupTargetClass">—</span>
                        </div>
                        <div class="mb-0 d-flex justify-content-between align-items-center">
                            <span class="text-secondary">Assigned Members:</span>
                            <span class="badge bg-secondary px-2 py-1" id="delGroupTargetMembers">0 Members</span>
                        </div>
                    </div>
                </div>

                <!-- CRITICAL GUARANTEE: STUDENTS REMAIN REGISTERED -->
                <div class="alert alert-info py-2 px-3 small d-flex align-items-start gap-2 mb-3">
                    <i class="bi bi-shield-check text-info fs-5 mt-0"></i>
                    <div>
                        <strong>Safe Student Reassignment:</strong> Deleting this group removes <strong>ONLY the group record</strong> and its project associations. 
                        <strong>No student accounts or profiles will be deleted.</strong> 
                        All students remain active and immediately eligible for new group or solo group creation.
                    </div>
                </div>

                <div class="mb-3">
                    <label for="delGroupInputConfirmPhrase" class="form-label fw-bold small text-dark mb-1">
                        Type <code class="text-danger fw-bold">DELETE</code> to confirm
                    </label>
                    <input type="text" class="form-control form-control-sm font-monospace text-uppercase" id="delGroupInputConfirmPhrase" placeholder="DELETE" autocomplete="off" oninput="validateGroupDeletionForm()">
                    <div class="form-text small text-muted">You must type exactly <strong>DELETE</strong> to confirm group deletion.</div>
                </div>

                <div id="delGroupModalActionError" class="alert alert-danger py-2 px-3 small mb-3" style="display: none;"></div>
                <div id="delGroupModalActionSuccess" class="alert alert-success py-2 px-3 small mb-3" style="display: none;"></div>

                <div class="d-flex justify-content-between align-items-center pt-3 border-top">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal"><i class="bi bi-arrow-return-left me-1" aria-hidden="true"></i>Cancel &amp; Keep Group</button>
                    <button type="button" id="delGroupBtnExecute" class="btn btn-danger btn-sm px-4 fw-bold shadow-sm" disabled onclick="executeGroupDeletion()">
                        <i class="bi bi-trash3-fill me-1"></i> Delete Group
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
    let currentGroupDeleteUrl = '';
    let currentRedirectUrl = '';

    window.openGroupDeletionModal = function(groupId, groupCode, groupName, className, membersSummary, customDeleteUrl, redirectUrl) {
        document.getElementById('delGroupTargetCode').innerText = groupCode || ('Group #' + groupId);
        document.getElementById('delGroupTargetName').innerText = groupName || 'FYP Group';
        document.getElementById('delGroupTargetClass').innerText = className || '—';
        document.getElementById('delGroupTargetMembers').innerText = membersSummary || 'Members Assigned';

        currentGroupDeleteUrl = customDeleteUrl || `${BASE_URL}/supervisor/groups/${groupId}/delete`;
        currentRedirectUrl = redirectUrl || '';

        const phraseInput = document.getElementById('delGroupInputConfirmPhrase');
        const submitBtn = document.getElementById('delGroupBtnExecute');
        const errEl = document.getElementById('delGroupModalActionError');
        const succEl = document.getElementById('delGroupModalActionSuccess');

        phraseInput.value = '';
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<i class="bi bi-trash3-fill me-1"></i> Delete Group';
        if (errEl) {
            errEl.style.display = 'none';
            errEl.innerText = '';
        }
        if (succEl) {
            succEl.style.display = 'none';
            succEl.innerText = '';
        }

        const modalEl = document.getElementById('modalDeleteStudentGroup');
        const modal = new bootstrap.Modal(modalEl);
        modal.show();

        setTimeout(() => phraseInput.focus(), 300);
    };

    window.validateGroupDeletionForm = function() {
        const phrase = document.getElementById('delGroupInputConfirmPhrase').value.trim();
        const btn = document.getElementById('delGroupBtnExecute');
        btn.disabled = (phrase !== 'DELETE' && phrase !== 'DELETE GROUP');
    };

    window.executeGroupDeletion = function() {
        const phrase = document.getElementById('delGroupInputConfirmPhrase').value.trim();
        const btn = document.getElementById('delGroupBtnExecute');
        const errEl = document.getElementById('delGroupModalActionError');
        const succEl = document.getElementById('delGroupModalActionSuccess');

        if (phrase !== 'DELETE' && phrase !== 'DELETE GROUP') {
            if (errEl) {
                errEl.innerText = 'Please type DELETE to confirm group deletion.';
                errEl.style.display = 'block';
            }
            return;
        }

        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status"></span> Deleting Group...';
        if (errEl) errEl.style.display = 'none';
        if (succEl) succEl.style.display = 'none';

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

        fetch(currentGroupDeleteUrl, {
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
                btn.innerHTML = '<i class="bi bi-trash3-fill me-1"></i> Delete Group';
                const errorText = (data && (data.message || data.error)) 
                    ? (data.message || data.error) 
                    : ('Group deletion failed (HTTP status ' + res.status + ').');
                if (errEl) {
                    errEl.innerText = errorText;
                    errEl.style.display = 'block';
                }
                return;
            }

            if (succEl) {
                succEl.innerText = data.message || 'The FYP group has been deleted. Student accounts are preserved.';
                succEl.style.display = 'block';
            }

            setTimeout(() => {
                const modalEl = document.getElementById('modalDeleteStudentGroup');
                const modalInstance = bootstrap.Modal.getInstance(modalEl);
                if (modalInstance) modalInstance.hide();
                if (currentRedirectUrl) {
                    window.location.href = currentRedirectUrl;
                } else if (data.class_id) {
                    window.location.href = `${BASE_URL}/supervisor/classes/${data.class_id}`;
                } else {
                    window.location.reload();
                }
            }, 900);
        })
        .catch(err => {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-trash3-fill me-1"></i> Delete Group';
            if (errEl) {
                errEl.innerText = 'Network error: ' + err.message;
                errEl.style.display = 'block';
            }
        });
    };
})();
</script>

