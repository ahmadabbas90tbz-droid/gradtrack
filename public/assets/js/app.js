/**
 * GradTrack Frontend Interactive Scripts & Live Dynamic Sync Engine
 */

// -------------------------------------------------------------------------
// 1. Centralized Website-Native Alert & Toast Component
// -------------------------------------------------------------------------
window.showGradTrackToast = function (message, type = 'info', title = null) {
    if (!message) return;

    let container = document.getElementById('gtToastContainer');
    if (!container) {
        container = document.createElement('div');
        container.id = 'gtToastContainer';
        container.className = 'toast-container gt-toast-container position-fixed';
        container.style.zIndex = '1095';
        document.body.appendChild(container);
    }

    let iconClass = 'bi-info-circle-fill text-primary';
    let accentClass = 'gt-toast-info';
    let defaultTitle = title || 'Notice';
    let delayMs = 5500;

    if (type === 'success') {
        iconClass = 'bi-check-circle-fill text-success';
        accentClass = 'gt-toast-success';
        defaultTitle = title || 'Success';
        delayMs = 5000;
    } else if (type === 'error' || type === 'danger') {
        iconClass = 'bi-exclamation-octagon-fill text-danger';
        accentClass = 'gt-toast-error';
        defaultTitle = title || 'Action Error';
        delayMs = 9000;
    } else if (type === 'warning') {
        iconClass = 'bi-exclamation-triangle-fill text-warning';
        accentClass = 'gt-toast-warning';
        defaultTitle = title || 'Warning';
        delayMs = 7000;
    }

    const toastId = 'toast_' + Date.now() + '_' + Math.floor(Math.random() * 1000);
    const safeTitle = (defaultTitle || '').replace(/[&<>"']/g, function (m) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
    });
    const safeMsg = (message || '').replace(/[&<>"']/g, function (m) {
        return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
    });

    const toastHtml = `
        <div id="${toastId}" class="toast gt-toast ${accentClass} show border-0 mb-2 bg-white" role="alert" aria-live="assertive" aria-atomic="true">
            <div class="toast-header bg-white border-bottom-0 pb-1 pt-3 px-3">
                <i class="bi ${iconClass} fs-5 me-2"></i>
                <strong class="me-auto fw-bold text-dark" style="font-size: 0.92rem;">${safeTitle}</strong>
                <small class="text-muted">Just now</small>
                <button type="button" class="btn-close ms-2 mb-1" data-bs-dismiss="toast" aria-label="Close" onclick="this.closest('.toast').remove()"></button>
            </div>
            <div class="toast-body pt-1 pb-3 px-3 text-secondary small" style="white-space: pre-line; line-height: 1.5; font-size: 0.86rem;">
                ${safeMsg}
            </div>
        </div>
    `;

    container.insertAdjacentHTML('beforeend', toastHtml);
    const toastEl = document.getElementById(toastId);

    if (toastEl && window.bootstrap && window.bootstrap.Toast) {
        const bsToast = new bootstrap.Toast(toastEl, { delay: delayMs, autohide: true });
        bsToast.show();
        toastEl.addEventListener('hidden.bs.toast', function () {
            toastEl.remove();
        });
    } else if (toastEl) {
        setTimeout(function () {
            if (toastEl && toastEl.parentNode) toastEl.remove();
        }, delayMs);
    }
};

document.addEventListener('DOMContentLoaded', function () {
    const flashPayload = document.getElementById('gtFlashToastPayload');
    if (flashPayload) {
        const rawJson = flashPayload.getAttribute('data-gt-toasts') || '[]';
        flashPayload.remove();
        try {
            const items = JSON.parse(rawJson);
            if (Array.isArray(items)) {
                items.forEach(function (item) {
                    if (item && item.message) {
                        window.showGradTrackToast(item.message, item.type || 'info', item.title || null);
                    }
                });
            }
        } catch (e) {}
    }
});

// -------------------------------------------------------------------------
// 2. Centralized Website-Native Confirmation Dialog Engine
// -------------------------------------------------------------------------
window.showGradTrackConfirm = function (options) {
    return new Promise(function (resolve) {
        let message = '';
        let title = 'Confirm Action';
        let confirmText = 'Confirm';
        let cancelText = 'Cancel';
        let type = 'primary';

        if (typeof options === 'string') {
            message = options;
        } else if (options && typeof options === 'object') {
            message = options.message || '';
            title = options.title || title;
            confirmText = options.confirmText || confirmText;
            cancelText = options.cancelText || cancelText;
            type = options.type || type;
        }

        const lower = (message + ' ' + title).toLowerCase();
        if (options.type === undefined) {
            if (/delete|remove|suspend|revoke|reject|cancel|permanent|trash|purge/i.test(lower)) {
                type = 'danger';
                if (confirmText === 'Confirm') confirmText = 'Yes, Proceed';
            } else if (/approve|activate|reactivate|accept/i.test(lower)) {
                type = 'success';
                if (confirmText === 'Confirm') confirmText = 'Approve';
            }
        }

        let modalEl = document.getElementById('gtConfirmModal');
        if (!modalEl) {
            const modalMarkup = `
            <div class="modal fade" id="gtConfirmModal" tabindex="-1" aria-labelledby="gtConfirmModalTitle" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
                <div class="modal-dialog modal-dialog-centered" style="max-width: 440px;">
                    <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
                        <div class="modal-body p-4 text-center">
                            <div id="gtConfirmIconWrapper" class="mx-auto mb-3 d-inline-flex align-items-center justify-content-center rounded-circle" style="width: 56px; height: 56px;">
                                <i id="gtConfirmIcon" class="bi fs-3"></i>
                            </div>
                            <h5 id="gtConfirmModalTitle" class="fw-bold mb-2 text-dark">Confirm Action</h5>
                            <p id="gtConfirmModalMessage" class="text-secondary small mb-4 px-2" style="line-height: 1.5;"></p>
                            <div class="d-flex gap-2 justify-content-center">
                                <button type="button" class="btn btn-light px-4 py-2 fw-semibold rounded-3 text-secondary border" id="gtConfirmCancelBtn" data-bs-dismiss="modal">Cancel</button>
                                <button type="button" class="btn btn-primary px-4 py-2 fw-semibold rounded-3 shadow-sm" id="gtConfirmOkBtn">Confirm</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>`;
            document.body.insertAdjacentHTML('beforeend', modalMarkup);
            modalEl = document.getElementById('gtConfirmModal');
        }

        const titleEl = document.getElementById('gtConfirmModalTitle');
        const msgEl = document.getElementById('gtConfirmModalMessage');
        const iconWrapper = document.getElementById('gtConfirmIconWrapper');
        const iconEl = document.getElementById('gtConfirmIcon');
        const confirmBtn = document.getElementById('gtConfirmOkBtn');
        const cancelBtn = document.getElementById('gtConfirmCancelBtn');

        if (titleEl) titleEl.textContent = title;
        if (msgEl) msgEl.textContent = message;
        if (confirmBtn) {
            confirmBtn.textContent = confirmText;
            confirmBtn.className = 'btn px-4 py-2 fw-semibold rounded-3 shadow-sm ' +
                (type === 'danger' ? 'btn-danger' : (type === 'success' ? 'btn-success' : 'btn-primary'));
        }
        if (cancelBtn) cancelBtn.textContent = cancelText;

        if (iconWrapper && iconEl) {
            if (type === 'danger') {
                iconWrapper.style.backgroundColor = '#fee2e2';
                iconWrapper.style.color = '#dc2626';
                iconEl.className = 'bi bi-exclamation-triangle-fill fs-3';
            } else if (type === 'success') {
                iconWrapper.style.backgroundColor = '#dcfce7';
                iconWrapper.style.color = '#16a34a';
                iconEl.className = 'bi bi-check-circle-fill fs-3';
            } else {
                iconWrapper.style.backgroundColor = '#e0f2fe';
                iconWrapper.style.color = '#0284c7';
                iconEl.className = 'bi bi-question-circle-fill fs-3';
            }
        }

        let isResolved = false;
        const bsModal = window.bootstrap && window.bootstrap.Modal ? bootstrap.Modal.getOrCreateInstance(modalEl) : null;

        function cleanup() {
            confirmBtn.removeEventListener('click', onConfirm);
            cancelBtn.removeEventListener('click', onCancel);
            modalEl.removeEventListener('hidden.bs.modal', onDismiss);
        }

        function onConfirm() {
            if (!isResolved) {
                isResolved = true;
                cleanup();
                if (confirmBtn) {
                    confirmBtn.style.pointerEvents = 'none';
                    confirmBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Processing...';
                }
                if (bsModal) bsModal.hide();
                resolve(true);
            }
        }

        function onCancel() {
            if (!isResolved) {
                isResolved = true;
                cleanup();
                if (bsModal) bsModal.hide();
                resolve(false);
            }
        }

        function onDismiss() {
            if (!isResolved) {
                isResolved = true;
                cleanup();
                resolve(false);
            }
        }

        confirmBtn.addEventListener('click', onConfirm);
        cancelBtn.addEventListener('click', onCancel);
        modalEl.addEventListener('hidden.bs.modal', onDismiss, { once: true });

        if (bsModal) {
            bsModal.show();
        } else {
            resolve(true);
        }
    });
};

// Override browser-native dialogs so 'localhost says' or browser alerts never appear
window.alert = function (message) {
    window.showGradTrackToast(message, 'info');
};
window.confirm = function (message) {
    console.warn('Synchronous window.confirm is deprecated. Use window.showGradTrackConfirm.');
    return false;
};

document.addEventListener('DOMContentLoaded', function () {
    // Determine dynamic base URL for AJAX requests
    function getBaseUrl() {
        const path = window.location.pathname;
        if (path.startsWith('/gradtrack-localhost/public')) {
            return window.location.origin + '/gradtrack-localhost/public';
        }
        // ALC or production / root deploy
        return window.location.origin;
    }

    const appBaseUrl = getBaseUrl();

    function escapeHtml(text) {
        if (!text) return '';
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    // -------------------------------------------------------------------------
    // 2. Universal Password Visibility Toggle
    // -------------------------------------------------------------------------
    document.addEventListener('click', function (e) {
        const button = e.target.closest('.toggle-password-btn, #toggleMailPassword');
        if (!button) return;

        e.preventDefault();
        const targetId = button.getAttribute('data-target') || (button.id === 'toggleMailPassword' ? 'mail_password' : null);
        if (!targetId) return;

        const input = document.getElementById(targetId);
        if (!input) return;

        const willShow = (input.type === 'password');
        input.type = willShow ? 'text' : 'password';

        let icon = button.querySelector('i');
        if (!icon) {
            button.innerHTML = '<i class="bi"></i>';
            icon = button.querySelector('i');
        }

        if (willShow) {
            icon.className = 'bi bi-eye-slash';
            button.setAttribute('title', 'Hide password');
            button.setAttribute('aria-label', 'Hide password');
        } else {
            icon.className = 'bi bi-eye';
            button.setAttribute('title', 'Show password');
            button.setAttribute('aria-label', 'Show password');
        }
    });

    // -------------------------------------------------------------------------
    // 3. Dynamic Cohort Filtering by Department in Registration Form
    // -------------------------------------------------------------------------
    const deptSelect = document.getElementById('department_id');
    const cohortSelect = document.getElementById('cohort_id');

    if (deptSelect && cohortSelect) {
        function filterCohorts() {
            const selectedDept = deptSelect.value;
            const cohortOptions = cohortSelect.querySelectorAll('option[data-department]');

            let visibleCount = 0;
            cohortOptions.forEach(function (opt) {
                const optDept = opt.getAttribute('data-department');
                if (!selectedDept || optDept === selectedDept) {
                    opt.style.display = '';
                    visibleCount++;
                } else {
                    opt.style.display = 'none';
                    if (opt.selected) {
                        cohortSelect.value = '';
                    }
                }
            });

            cohortSelect.disabled = (visibleCount === 0 && selectedDept !== '');
        }

        deptSelect.addEventListener('change', filterCohorts);
        filterCohorts();
    }

    // -------------------------------------------------------------------------
    // 4. Skill Selection Card Interactivity
    // -------------------------------------------------------------------------
    document.querySelectorAll('.skill-checkbox').forEach(function (checkbox) {
        checkbox.addEventListener('change', function () {
            const card = this.closest('.skill-item-card');
            const proficiencySelect = card ? card.querySelector('.skill-proficiency-select') : null;

            if (this.checked) {
                if (card) card.classList.add('selected');
                if (proficiencySelect) proficiencySelect.disabled = false;
            } else {
                if (card) card.classList.remove('selected');
                if (proficiencySelect) proficiencySelect.disabled = true;
            }
        });
    });

    // -------------------------------------------------------------------------
    // 5. Accessible Keyboard Navigation for Clickable Cards
    // -------------------------------------------------------------------------
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') {
            const activeCard = document.activeElement ? document.activeElement.closest('.gt-kpi-clickable, .gt-card-clickable') : null;
            if (activeCard && activeCard.tagName !== 'A' && activeCard.getAttribute('role') === 'button') {
                e.preventDefault();
                activeCard.click();
            }
        }
    });

    // -------------------------------------------------------------------------
    // Universal GradTrack Website-Native Confirmation Guard (Capturing Phase)
    // -------------------------------------------------------------------------
    document.addEventListener('submit', async function (e) {
        const form = e.target;
        if (!form || !form.matches) return;

        // If action was already confirmed by GradTrack modal, allow submission
        if (form.getAttribute('data-gt-confirmed') === 'true') {
            form.removeAttribute('data-gt-confirmed');
            return;
        }

        // Support data-confirm or legacy onsubmit on form or submit button
        const submitter = e.submitter || document.activeElement;
        let confirmMsg = (submitter && submitter.getAttribute && submitter.getAttribute('data-confirm')) ||
                         form.getAttribute('data-confirm');

        if (!confirmMsg) {
            const onsub = form.getAttribute('onsubmit');
            if (onsub && onsub.includes('confirm(')) {
                const m = onsub.match(/confirm\(\s*(['"])(.*?)\1\s*\)/s);
                if (m) confirmMsg = m[2];
            }
        }
        if (!confirmMsg && submitter && submitter.getAttribute) {
            const onclk = submitter.getAttribute('onclick');
            if (onclk && onclk.includes('confirm(')) {
                const m = onclk.match(/confirm\(\s*(['"])(.*?)\1\s*\)/s);
                if (m) confirmMsg = m[2];
            }
        }

        if (confirmMsg) {
            e.preventDefault();
            e.stopImmediatePropagation();

            const confirmed = await window.showGradTrackConfirm({
                message: confirmMsg,
                title: /delete|remove|suspend|revoke|reject|cancel/i.test(confirmMsg) ? 'Confirm Action' : 'Please Confirm'
            });

            if (confirmed) {
                form.setAttribute('data-gt-confirmed', 'true');

                const isAjaxForm = form.hasAttribute('data-ajax') ||
                                  form.classList.contains('ajax-form') ||
                                  form.hasAttribute('data-action');

                if (isAjaxForm) {
                    form.dispatchEvent(new Event('submit', { bubbles: true, cancelable: true }));
                } else {
                    if (submitter && submitter.name && submitter.value) {
                        const hidden = document.createElement('input');
                        hidden.type = 'hidden';
                        hidden.name = submitter.name;
                        hidden.value = submitter.value;
                        form.appendChild(hidden);
                    }
                    if (submitter) {
                        submitter.style.pointerEvents = 'none';
                        submitter.classList.add('disabled');
                        submitter.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Processing...';
                    }
                    HTMLFormElement.prototype.submit.call(form);
                }
            }
            return false;
        }
    }, true);

    document.addEventListener('click', async function (e) {
        // Any click on or inside a form (or submit button) must be handled exclusively by the submit event interceptor
        const formParent = e.target.closest('form');
        if (formParent && (
            formParent.hasAttribute('data-confirm') ||
            e.target.closest('button[type="submit"], input[type="submit"], button:not([type]), [data-confirm]')
        )) {
            return;
        }

        const el = e.target.closest('[data-confirm], a[onclick*="confirm("], button[onclick*="confirm("]');
        if (!el || el.tagName === 'FORM' || el.closest('form')) return;

        if (el.getAttribute('data-gt-confirmed') === 'true') {
            el.removeAttribute('data-gt-confirmed');
            return;
        }

        let confirmMsg = el.getAttribute('data-confirm');
        if (!confirmMsg) {
            const onclk = el.getAttribute('onclick');
            if (onclk && onclk.includes('confirm(')) {
                const m = onclk.match(/confirm\(\s*(['"])(.*?)\1\s*\)/s);
                if (m) confirmMsg = m[2];
            }
        }

        if (confirmMsg) {
            e.preventDefault();
            e.stopImmediatePropagation();

            const confirmed = await window.showGradTrackConfirm({
                message: confirmMsg,
                title: /delete|remove|suspend|revoke|reject|cancel/i.test(confirmMsg) ? 'Confirm Action' : 'Please Confirm'
            });
            if (confirmed) {
                el.setAttribute('data-gt-confirmed', 'true');
                if (el.tagName === 'A' && el.href) {
                    window.location.href = el.href;
                } else {
                    el.click();
                }
            }
        }
    }, true);

    // Sanitize any remaining legacy inline confirm handlers to clean data-confirm
    function sanitizeConfirmElements(root = document) {
        root.querySelectorAll('form[onsubmit*="confirm("]').forEach(f => {
            const onsub = f.getAttribute('onsubmit');
            const m = onsub ? onsub.match(/confirm\(\s*(['"])(.*?)\1\s*\)/s) : null;
            if (m) {
                f.setAttribute('data-confirm', m[2]);
                f.removeAttribute('onsubmit');
            }
        });
        root.querySelectorAll('[onclick*="confirm("]').forEach(btn => {
            const onclk = btn.getAttribute('onclick');
            const m = onclk ? onclk.match(/confirm\(\s*(['"])(.*?)\1\s*\)/s) : null;
            if (m) {
                btn.setAttribute('data-confirm', m[2]);
                btn.removeAttribute('onclick');
            }
        });
    }
    sanitizeConfirmElements();

    // -------------------------------------------------------------------------
    // 6. Universal AJAX Form Submissions & Live In-Page State Updates
    // -------------------------------------------------------------------------
    document.addEventListener('submit', async function (e) {
        const form = e.target;
        if (!form || !form.matches) return;

        // Cancelled action safety: If confirmation dialog was cancelled, do not proceed
        if (e.defaultPrevented) return;

        // Safety Exclusions:
        // 1. Explicit opt-out via attribute or class
        if (form.hasAttribute('data-no-ajax') || form.getAttribute('data-no-ajax') === 'true' || form.classList.contains('no-ajax')) {
            return;
        }

        // 2. Chat send form has its own dedicated rich handler
        if (form.id === 'chatSendForm') {
            return;
        }

        // 3. New window or target
        if (form.hasAttribute('target') && form.getAttribute('target') !== '_self') {
            return;
        }

        const actionUrl = form.getAttribute('action') || window.location.href;

        // 4. Download / preview / export actions
        if (/\/(download|preview|export|export-csv|export-pdf)(\/|\?|$)/i.test(actionUrl)) {
            return;
        }

        // 5. Traditional auth and session routes
        if (/\/(login|logout|register|forgot-password|reset-password)/i.test(actionUrl)) {
            return;
        }

        // Check if form explicitly requests AJAX submission
        const isAjaxForm = form.hasAttribute('data-ajax') ||
                          form.classList.contains('ajax-form') ||
                          form.hasAttribute('data-action');

        if (!isAjaxForm) {
            // Standard form handling: add loading spinner
            if (form.checkValidity && !form.checkValidity()) {
                if (form.reportValidity) {
                    form.reportValidity();
                }
                return;
            }
            const submitBtn = form.querySelector('button[type="submit"]');
            if (submitBtn && !submitBtn.classList.contains('disabled')) {
                const originalText = submitBtn.innerHTML;
                submitBtn.classList.add('disabled');
                submitBtn.style.pointerEvents = 'none';
                submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Processing...';
                setTimeout(function () {
                    submitBtn.classList.remove('disabled');
                    submitBtn.style.pointerEvents = '';
                    submitBtn.innerHTML = originalText;
                }, 8000);
            }
            return;
        }

        // Intercept AJAX form
        e.preventDefault();
        if (form.checkValidity && !form.checkValidity()) {
            form.reportValidity();
            return;
        }

        const submitBtn = form.querySelector('button[type="submit"]');
        let originalBtnHtml = '';
        if (submitBtn) {
            originalBtnHtml = submitBtn.innerHTML;
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>Saving...';
        }

        const formData = new FormData(form);
        const method = (form.getAttribute('method') || 'POST').toUpperCase();
        const actionType = form.getAttribute('data-action') || '';
        const targetId = form.getAttribute('data-id') || '';

        // Extract CSRF token
        let csrfVal = formData.get('csrf_token') || formData.get('_csrf_token');
        if (!csrfVal) {
            const metaCsrf = document.querySelector('meta[name="csrf-token"]');
            if (metaCsrf) csrfVal = metaCsrf.getAttribute('content');
        }

        try {
            const response = await fetch(actionUrl, {
                method: method,
                headers: {
                    'Accept': 'application/json, text/html, */*',
                    'X-Requested-With': 'XMLHttpRequest',
                    ...(csrfVal ? { 'X-CSRF-TOKEN': csrfVal } : {})
                },
                body: formData
            });

            // Check Content-Type to avoid crashing on redirects / HTML / binary downloads
            const contentType = response.headers.get('content-type') || '';
            const disposition = response.headers.get('content-disposition') || '';

            if (disposition.includes('attachment')) {
                const blob = await response.blob();
                const downloadUrl = window.URL.createObjectURL(blob);
                const a = document.createElement('a');
                a.href = downloadUrl;
                a.download = '';
                document.body.appendChild(a);
                a.click();
                a.remove();
                window.URL.revokeObjectURL(downloadUrl);
                return;
            }

            if (!contentType.includes('application/json')) {
                if (response.redirected) {
                    window.location.href = response.url;
                    return;
                }
                // If it returned HTML or unexpected response, reload page smoothly
                window.location.reload();
                return;
            }

            const data = await response.json();

            if (response.ok && data.success) {
                showGradTrackToast(data.message || 'Action saved successfully.', 'success');

                // A. Specific handler: Notification Mark Single Read
                if (actionType === 'mark-read') {
                    const row = document.getElementById('notif-item-' + (data.id || targetId));
                    if (row) {
                        row.classList.remove('bg-primary-subtle', 'bg-opacity-25');
                        const newBadge = row.querySelector('.notif-new-badge');
                        if (newBadge) newBadge.remove();
                        const actionContainer = row.querySelector('.notif-action-container');
                        if (actionContainer) {
                            actionContainer.innerHTML = '<span class="badge bg-light text-muted border small">Read Just now</span>';
                        }
                    }
                    if (data.unread_count !== undefined) {
                        updateNavbarBadge('navNotificationsBadge', data.unread_count);
                        const listBadge = document.getElementById('notificationsUnreadCountBadge');
                        if (listBadge) {
                            listBadge.textContent = data.unread_count;
                            listBadge.style.display = data.unread_count > 0 ? '' : 'none';
                        }
                    }
                }
                // B. Specific handler: Notification Mark All Read
                else if (actionType === 'mark-all-read') {
                    document.querySelectorAll('#notificationsListContainer .list-group-item').forEach(function (row) {
                        row.classList.remove('bg-primary-subtle', 'bg-opacity-25');
                        const newBadge = row.querySelector('.notif-new-badge');
                        if (newBadge) newBadge.remove();
                        const actionContainer = row.querySelector('.notif-action-container');
                        if (actionContainer && actionContainer.querySelector('form')) {
                            actionContainer.innerHTML = '<span class="badge bg-light text-muted border small">Read Just now</span>';
                        }
                    });
                    updateNavbarBadge('navNotificationsBadge', 0);
                    const listBadge = document.getElementById('notificationsUnreadCountBadge');
                    if (listBadge) listBadge.style.display = 'none';
                    form.remove();
                }
                // C. Specific handler: Task Complete / Reopen / Status
                else if (actionType === 'task-status' || actionType === 'task-complete' || actionType === 'task-reopen') {
                    const statusBadge = document.querySelector(`[data-task-status-badge="${data.task_id || targetId}"]`);
                    if (statusBadge && data.status) {
                        const statusLabel = data.status.replace('_', ' ');
                        statusBadge.textContent = statusLabel.charAt(0).toUpperCase() + statusLabel.slice(1);
                        statusBadge.className = 'badge text-capitalize ' + (
                            data.status === 'completed' ? 'bg-success-subtle text-success border border-success-subtle' :
                            (data.status === 'in_progress' ? 'bg-primary-subtle text-primary border border-primary-subtle' : 'bg-light text-secondary border')
                        );
                    }
                    // Close containing modal if open
                    const modalEl = form.closest('.modal');
                    if (modalEl && window.bootstrap && window.bootstrap.Modal) {
                        const modalInstance = bootstrap.Modal.getInstance(modalEl);
                        if (modalInstance) modalInstance.hide();
                    }
                }
                // D. Specific handler: Proposal Review
                else if (actionType === 'proposal-review') {
                    if (data.planning_url) {
                        setTimeout(function () {
                            window.location.href = data.planning_url;
                        }, 800);
                        return;
                    }
                    const modalEl = form.closest('.modal');
                    if (modalEl && window.bootstrap && window.bootstrap.Modal) {
                        const modalInstance = bootstrap.Modal.getInstance(modalEl);
                        if (modalInstance) modalInstance.hide();
                    }
                }
                // E. Specific handler: Thesis Review
                else if (actionType === 'thesis-review') {
                    const statusBadge = document.querySelector(`[data-thesis-status-badge]`);
                    if (statusBadge && data.status) {
                        statusBadge.textContent = data.status.charAt(0).toUpperCase() + data.status.slice(1);
                        statusBadge.className = 'badge ' + (data.status === 'approved' ? 'bg-success' : 'bg-danger');
                    }
                    const modalEl = form.closest('.modal');
                    if (modalEl && window.bootstrap && window.bootstrap.Modal) {
                        const modalInstance = bootstrap.Modal.getInstance(modalEl);
                        if (modalInstance) modalInstance.hide();
                    }
                }
                // F. Specific handler: Admin Account Approval / Status Toggle
                else if (actionType === 'admin-approval' || actionType === 'admin-status-toggle') {
                    const rowStatusBadge = document.querySelector(`[data-user-status-badge="${data.id || targetId}"]`);
                    if (rowStatusBadge && data.status) {
                        rowStatusBadge.textContent = data.status.charAt(0).toUpperCase() + data.status.slice(1);
                        rowStatusBadge.className = 'badge ' + (
                            data.status === 'active' ? 'bg-success-subtle text-success border border-success-subtle' :
                            (data.status === 'suspended' ? 'bg-danger-subtle text-danger border border-danger-subtle' : 'bg-warning-subtle text-warning-emphasis border border-warning-subtle')
                        );
                    }
                    const modalEl = form.closest('.modal');
                    if (modalEl && window.bootstrap && window.bootstrap.Modal) {
                        const modalInstance = bootstrap.Modal.getInstance(modalEl);
                        if (modalInstance) modalInstance.hide();
                    }
                }
                // G. Generic modal closer for other modals
                else {
                    const modalEl = form.closest('.modal');
                    if (modalEl && window.bootstrap && window.bootstrap.Modal) {
                        const modalInstance = bootstrap.Modal.getInstance(modalEl);
                        if (modalInstance) modalInstance.hide();
                    }
                }

                // Immediately trigger background sync so navbar badges reflect changes
                pollLiveStatus();
            } else {
                const errMsg = data.error || (data.errors ? Object.values(data.errors).join(' ') : 'Request failed.');
                showGradTrackToast(errMsg, 'error', 'Action Incomplete');
            }
        } catch (netErr) {
            console.error('AJAX form submission error:', netErr);
            showGradTrackToast('A network failure occurred. Please check your connection.', 'error', 'Network Error');
        } finally {
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = originalBtnHtml;
            }
        }
    });

    // -------------------------------------------------------------------------
    // 7. Real-Time Cross-User Live Sync Engine
    // -------------------------------------------------------------------------
    let isLiveSyncing = false;
    let lastLiveSyncTime = 0;

    function updateNavbarBadge(badgeId, count) {
        const badge = document.getElementById(badgeId);
        if (!badge) return;

        const num = parseInt(count, 10) || 0;
        if (num > 0) {
            badge.textContent = num > 99 ? '99+' : num;
            badge.style.display = '';
        } else {
            badge.textContent = '0';
            badge.style.display = 'none';
        }
    }

    let prevPendingThesis = null;
    let prevPendingProposals = null;
    let prevPendingResets = null;

    async function refreshReviewListIfChanged(changed) {
        if (!changed) return;
        // Don't disturb if user has an active modal open or is typing in an input
        if (document.querySelector('.modal.show')) return;
        const activeTag = document.activeElement ? document.activeElement.tagName : '';
        if (activeTag === 'INPUT' || activeTag === 'TEXTAREA' || activeTag === 'SELECT') return;

        try {
            const currentUrl = window.location.href;
            const resp = await fetch(currentUrl, {
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            if (!resp.ok) return;
            const html = await resp.text();
            const parser = new DOMParser();
            const doc = parser.parseFromString(html, 'text/html');

            const targets = ['#reviewTableContainer', '#requestsTable', '.table-responsive', '#proposalsListContainer', '.card-body:has(.table)'];
            for (const selector of targets) {
                const currentEl = document.querySelector(selector);
                const newEl = doc.querySelector(selector);
                if (currentEl && newEl) {
                    currentEl.innerHTML = newEl.innerHTML;
                    break;
                }
            }
        } catch (e) {}
    }

    async function pollLiveStatus() {
        // Shared-hosting optimization: pause when browser tab is inactive/hidden
        if (document.hidden || isLiveSyncing) {
            return;
        }

        isLiveSyncing = true;
        lastLiveSyncTime = Date.now();

        try {
            const res = await fetch(`${appBaseUrl}/api/live/status`, {
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });

            if (!res.ok) {
                // If unauthenticated (session expired or logged out), return silently
                return;
            }

            const data = await res.json();
            if (!data || !data.success) return;

            // 1. Update Navbar Notification Bell Badge
            if (data.unread_notifications !== undefined) {
                updateNavbarBadge('navNotificationsBadge', data.unread_notifications);
            }

            // 2. Update Navbar Chat / Messages & Announcement Badges
            if (data.unread_chat) {
                if (data.user.role === 'supervisor') {
                    updateNavbarBadge('navSupervisorMessagesBadge', data.unread_chat.supervisor_messages || 0);
                } else if (data.user.role === 'student') {
                    updateNavbarBadge('navStudentGroupChatBadge', data.unread_chat.group_chat || 0);
                    updateNavbarBadge('navStudentSupervisorBadge', data.unread_chat.supervisor_messages || 0);
                }
            }
            if (data.user && data.user.role === 'student' && data.unread_broadcasts !== undefined) {
                updateNavbarBadge('navStudentBroadcastsBadge', data.unread_broadcasts || 0);
            }

            // 3. Update Role-Specific Live Statuses & Counters
            const live = data.live_data;
            if (live) {
                // Student Context
                if (data.user.role === 'student') {
                    // Proposal status live badge
                    if (live.proposal_status) {
                        const proposalEl = document.querySelector('[data-live="proposal-status"]');
                        if (proposalEl && proposalEl.getAttribute('data-current') !== live.proposal_status) {
                            proposalEl.setAttribute('data-current', live.proposal_status);
                            proposalEl.textContent = live.proposal_status.toUpperCase();
                            proposalEl.className = 'badge ' + (
                                live.proposal_status === 'approved' ? 'bg-success' :
                                (live.proposal_status === 'rejected' ? 'bg-danger' : 'bg-warning text-dark')
                            );
                        }
                    }

                    // Thesis status live badge
                    if (live.thesis_status) {
                        const thesisEl = document.querySelector('[data-live="thesis-status"]');
                        if (thesisEl && thesisEl.getAttribute('data-current') !== live.thesis_status) {
                            thesisEl.setAttribute('data-current', live.thesis_status);
                            thesisEl.textContent = live.thesis_status.replace('_', ' ').toUpperCase();
                            thesisEl.className = 'badge ' + (
                                live.thesis_status === 'approved' ? 'bg-success' :
                                (live.thesis_status === 'pending_review' ? 'bg-warning text-dark' : 'bg-secondary')
                            );
                        }
                    }

                    // Task progress bar & percentage
                    if (live.task_progress) {
                        const pBar = document.querySelector('[data-live="task-progress-bar"]');
                        if (pBar) {
                            const pct = live.task_progress.completion_percentage;
                            pBar.style.width = pct + '%';
                            pBar.setAttribute('aria-valuenow', pct);
                        }
                        const pText = document.querySelector('[data-live="task-progress-text"]');
                        if (pText) {
                            pText.textContent = live.task_progress.completion_percentage + '% Complete';
                        }
                    }
                }
                // Supervisor Context
                else if (data.user.role === 'supervisor') {
                    let supChanged = false;
                    if (live.pending_thesis !== undefined) {
                        updateNavbarBadge('navThesisReviewsBadge', live.pending_thesis);
                        if (prevPendingThesis !== null && prevPendingThesis !== live.pending_thesis) {
                            supChanged = true;
                        }
                        prevPendingThesis = live.pending_thesis;
                    }
                    if (live.pending_proposals !== undefined) {
                        const supPropEl = document.querySelector('[data-live="pending-proposals-count"]');
                        if (supPropEl) supPropEl.textContent = live.pending_proposals;
                        if (prevPendingProposals !== null && prevPendingProposals !== live.pending_proposals) {
                            supChanged = true;
                        }
                        prevPendingProposals = live.pending_proposals;
                    }
                    if (supChanged) {
                        refreshReviewListIfChanged(true);
                    }

                    // Live synchronization of student suspension/reactivation status
                    if (live.suspended_student_ids !== undefined) {
                        const suspendedIds = new Set(live.suspended_student_ids.map(Number));

                        // 1. Live update on Group Creation Form
                        document.querySelectorAll('tr[data-student-id]').forEach(row => {
                            const stuId = parseInt(row.getAttribute('data-student-id'), 10);
                            const chk = row.querySelector('input[type="checkbox"]');
                            const badgeCell = row.querySelector('.eligibility-cell');
                            const nameLabel = row.querySelector('.student-name-label');
                            const nameBadge = row.querySelector('.suspended-name-badge');

                            if (suspendedIds.has(stuId)) {
                                if (chk) {
                                    if (chk.checked) {
                                        chk.checked = false;
                                        if (typeof updateMemberSelection === 'function') {
                                            updateMemberSelection();
                                        }
                                    }
                                    chk.disabled = true;
                                    chk.classList.remove('student-checkbox');
                                    chk.title = 'Student account suspended by Admin — Cannot Assign';
                                }
                                row.classList.add('table-light', 'text-muted', 'opacity-75');
                                if (nameLabel) {
                                    nameLabel.classList.remove('cursor-pointer');
                                }
                                if (badgeCell && !badgeCell.querySelector('.badge-suspended')) {
                                    badgeCell.innerHTML = '<span class="badge bg-danger-subtle text-danger border border-danger-subtle badge-suspended"><i class="bi bi-shield-x me-1"></i>Suspended &mdash; Cannot Assign</span>';
                                }
                                if (nameBadge) {
                                    nameBadge.style.display = 'inline-block';
                                }
                            } else {
                                // Reactivated by Admin
                                if (chk && chk.getAttribute('data-assigned') !== '1') {
                                    chk.disabled = false;
                                    chk.classList.add('student-checkbox');
                                    chk.title = '';
                                    row.classList.remove('table-light', 'text-muted', 'opacity-75');
                                    if (nameLabel) {
                                        nameLabel.classList.add('cursor-pointer');
                                    }
                                    if (badgeCell && badgeCell.querySelector('.badge-suspended')) {
                                        badgeCell.innerHTML = '<span class="badge bg-success-subtle text-success">Available</span>';
                                    }
                                }
                                if (nameBadge) {
                                    nameBadge.style.display = 'none';
                                }
                            }
                        });

                        // 2. Live update on Group Membership Change Request Modal (group show)
                        const availGroup = document.getElementById('availableStudentsOptGroup');
                        if (availGroup) {
                            availGroup.querySelectorAll('option').forEach(opt => {
                                const stuId = parseInt(opt.value, 10);
                                if (suspendedIds.has(stuId)) {
                                    opt.disabled = true;
                                    opt.classList.add('text-danger');
                                    if (!opt.textContent.includes('Suspended')) {
                                        opt.textContent = opt.textContent.replace(' — Suspended (Cannot Assign)', '') + ' — Suspended (Cannot Assign)';
                                    }
                                    if (opt.selected) {
                                        opt.selected = false;
                                        const select = opt.closest('select');
                                        if (select) select.value = '';
                                    }
                                } else {
                                    // Reactivated
                                    if (opt.disabled && opt.textContent.includes('Suspended')) {
                                        opt.disabled = false;
                                        opt.classList.remove('text-danger');
                                        opt.textContent = opt.textContent.replace(' — Suspended (Cannot Assign)', '');
                                    }
                                }
                            });
                        }

                        // 3. Live update on Supervisor Class Show Student Roster & Student Directory
                        document.querySelectorAll('[data-student-id]').forEach(el => {
                            const stuId = parseInt(el.getAttribute('data-student-id'), 10);
                            const statusBadge = el.querySelector('[data-role="account-status-badge"]');
                            const nameBadge = el.querySelector('.student-suspended-badge');
                            if (suspendedIds.has(stuId)) {
                                if (statusBadge) {
                                    statusBadge.className = 'badge bg-danger text-white';
                                    statusBadge.innerHTML = '<i class="bi bi-shield-x me-1"></i>Suspended';
                                }
                                if (nameBadge) {
                                    nameBadge.style.display = 'inline-block';
                                }
                            } else {
                                // Reactivated
                                if (statusBadge && statusBadge.textContent.includes('Suspended')) {
                                    statusBadge.className = 'badge bg-success-subtle text-success border border-success-subtle';
                                    statusBadge.innerHTML = 'Active';
                                }
                                if (nameBadge) {
                                    nameBadge.style.display = 'none';
                                }
                            }
                        });
                    }
                }
                // Admin Context
                else if (data.user.role === 'admin') {
                    if (live.pending_resets !== undefined) {
                        updateNavbarBadge('navPendingResetsBadge', live.pending_resets);
                        updateNavbarBadge('navAdminMoreBadge', live.pending_resets);
                        if (prevPendingResets !== null && prevPendingResets !== live.pending_resets) {
                            refreshReviewListIfChanged(true);
                        }
                        prevPendingResets = live.pending_resets;
                    }
                }
            }
        } catch (pollErr) {
            // Silently retry on next scheduled interval
        } finally {
            isLiveSyncing = false;
        }
    }

    // Polling interval: every 12 seconds when page is active
    setInterval(pollLiveStatus, 12000);

    // Initial check on page load after 1.5 seconds
    setTimeout(pollLiveStatus, 1500);

    // Immediate check when tab returns to focus / visibility
    document.addEventListener('visibilitychange', function () {
        if (!document.hidden && (Date.now() - lastLiveSyncTime > 8000)) {
            pollLiveStatus();
        }
    });
});


// -------------------------------------------------------------------------
// GradTrack Student Panel: Mobile Sidebar Drawer & Live Search
// -------------------------------------------------------------------------
document.addEventListener('DOMContentLoaded', function () {
    const mobileToggleBtn = document.getElementById('gtMobileSidebarToggle');
    const sidebarCloseBtn = document.getElementById('gtSidebarCloseBtn');
    const sidebarBackdrop = document.getElementById('gtSidebarBackdrop');
    const studentSidebar = document.getElementById('gtStudentSidebar');
    const supervisorSidebar = document.getElementById('gtSupervisorSidebar');
    const activeSidebar = supervisorSidebar || studentSidebar;
    const searchInput = document.getElementById('gtStudentGlobalSearch');

    function openMobileSidebar() {
        if (activeSidebar) activeSidebar.classList.add('show');
        if (sidebarBackdrop) sidebarBackdrop.classList.add('show');
        document.body.style.overflow = 'hidden';
    }

    function closeMobileSidebar() {
        if (activeSidebar) activeSidebar.classList.remove('show');
        if (sidebarBackdrop) sidebarBackdrop.classList.remove('show');
        document.body.style.overflow = '';
    }

    if (mobileToggleBtn) {
        mobileToggleBtn.addEventListener('click', openMobileSidebar);
    }
    if (sidebarCloseBtn) {
        sidebarCloseBtn.addEventListener('click', closeMobileSidebar);
    }
    if (sidebarBackdrop) {
        sidebarBackdrop.addEventListener('click', closeMobileSidebar);
    }

    // Auto-close on escape key
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && activeSidebar && activeSidebar.classList.contains('show')) {
            closeMobileSidebar();
        }
    });

    // Close sidebar when clicking links on mobile
    if (activeSidebar) {
        activeSidebar.querySelectorAll('.gt-sidebar-link, .gt-sidebar-sublink').forEach(function (link) {
            link.addEventListener('click', function () {
                if (window.innerWidth < 992) {
                    closeMobileSidebar();
                }
            });
        });
    }

    // Client-side quick filter for tables and cards when typing in the search box
    if (searchInput) {
        searchInput.addEventListener('input', function () {
            const query = searchInput.value.toLowerCase().trim();
            // Filter table rows
            document.querySelectorAll('table tbody tr').forEach(function (row) {
                if (!query) {
                    row.style.display = '';
                    return;
                }
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(query) ? '' : 'none';
            });
            // Filter task / announcement items on dashboard
            document.querySelectorAll('.gt-dash-item').forEach(function (item) {
                if (!query) {
                    item.style.display = '';
                    return;
                }
                const text = item.textContent.toLowerCase();
                item.style.display = text.includes(query) ? '' : 'none';
            });
        });
    }

    // -------------------------------------------------------------------------
    // Smart Back Navigation Helper (Respects explicit href destinations)
    // -------------------------------------------------------------------------
    // Links navigate directly to their declared href destination.
});
