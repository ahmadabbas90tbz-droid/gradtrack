/**
 * GradTrack Customizable Table Columns Runtime
 *
 * Manages per-user, per-role, per-environment, and per-table column visibility,
 * synchronizes pre-paint styles to prevent flicker, updates empty-state colspans,
 * and powers the shared "Manage Columns" dialog across all portals.
 */
(function (window, document) {
    'use strict';

    var STORAGE_PREFIX = 'gt_cols:v1:';
    var SAFE_ID_RE = /^[a-z0-9_-]{1,64}$/i;
    var configs = {};
    var stateByTable = {};
    var activeTableId = null;
    var activeTriggerEl = null;
    var observer = null;
    var observerScheduled = false;

    function getStyleElement() {
        var el = document.getElementById('gtColStyles');
        if (!el) {
            el = document.createElement('style');
            el.id = 'gtColStyles';
            (document.head || document.documentElement).appendChild(el);
        }
        return el;
    }

    function readStorageRaw(key) {
        try {
            if (!window.localStorage) return null;
            return window.localStorage.getItem(key);
        } catch (err) {
            return null;
        }
    }

    function writeStorageRaw(key, value) {
        try {
            if (!window.localStorage) return false;
            window.localStorage.setItem(key, value);
            return true;
        } catch (err) {
            return false;
        }
    }

    function removeStorageRaw(key) {
        try {
            if (!window.localStorage) return;
            window.localStorage.removeItem(key);
        } catch (err) {}
    }

    function storageKeyFor(cfg) {
        return STORAGE_PREFIX
            + cfg.envHash + ':u_' + cfg.userId + ':' + cfg.userRole + ':' + cfg.id;
    }

    function defaultHiddenKeys(cfg) {
        var hidden = [];
        for (var i = 0; i < cfg.columns.length; i++) {
            var col = cfg.columns[i];
            if (!col.mandatory && col.defaultVisible === false) {
                hidden.push(col.key);
            }
        }
        return hidden;
    }

    function sanitizeHiddenList(cfg, candidateList) {
        if (!Array.isArray(candidateList)) {
            return defaultHiddenKeys(cfg);
        }

        var allowedOptional = {};
        for (var i = 0; i < cfg.columns.length; i++) {
            var col = cfg.columns[i];
            if (!col.mandatory) {
                allowedOptional[col.key] = true;
            }
        }

        var seen = {};
        var clean = [];
        for (var j = 0; j < candidateList.length; j++) {
            var key = String(candidateList[j] || '');
            if (SAFE_ID_RE.test(key) && allowedOptional[key] && !seen[key]) {
                seen[key] = true;
                clean.push(key);
            }
        }

        // Enforce at least one column remains visible at all times.
        if (clean.length >= cfg.columns.length && clean.length > 0) {
            clean.shift();
        }

        return clean;
    }

    function loadTableState(cfg) {
        var key = storageKeyFor(cfg);
        var raw = readStorageRaw(key);
        if (!raw) {
            return {
                hidden: defaultHiddenKeys(cfg),
                customized: false
            };
        }

        try {
            var parsed = JSON.parse(raw);
            if (!parsed || parsed.v !== cfg.version || !Array.isArray(parsed.hidden)) {
                var resetHidden = defaultHiddenKeys(cfg);
                removeStorageRaw(key);
                return { hidden: resetHidden, customized: false };
            }

            var clean = sanitizeHiddenList(cfg, parsed.hidden);
            if (clean.length !== parsed.hidden.length) {
                saveTableState(cfg, clean);
            }
            return {
                hidden: clean,
                customized: true
            };
        } catch (err) {
            removeStorageRaw(key);
            return {
                hidden: defaultHiddenKeys(cfg),
                customized: false
            };
        }
    }

    function saveTableState(cfg, hiddenList) {
        var clean = sanitizeHiddenList(cfg, hiddenList);
        var payload = JSON.stringify({
            v: cfg.version,
            hidden: clean
        });
        writeStorageRaw(storageKeyFor(cfg), payload);
        stateByTable[cfg.id] = clean;
        return clean;
    }

    function parseConfigs() {
        configs = {};
        var nodes = document.querySelectorAll('script[data-gt-table-config]');
        for (var i = 0; i < nodes.length; i++) {
            var node = nodes[i];
            var tableId = node.getAttribute('data-gt-table-config') || '';
            if (!SAFE_ID_RE.test(tableId)) continue;

            try {
                var parsed = JSON.parse(node.textContent || '{}');
                if (!parsed || !Array.isArray(parsed.columns) || parsed.columns.length === 0) continue;

                configs[tableId] = {
                    id: tableId,
                    title: parsed.title || 'Table Columns',
                    version: Number(parsed.version || 1),
                    envHash: node.getAttribute('data-gt-env') || 'default',
                    userId: node.getAttribute('data-gt-user-id') || '0',
                    userRole: node.getAttribute('data-gt-user-role') || 'guest',
                    columns: parsed.columns
                };
            } catch (err) {}
        }
    }

    function rebuildStyles() {
        var cssRules = [];
        var handledTables = {};

        // Apply active page configurations (validated against authoritative server config).
        Object.keys(configs).forEach(function (tableId) {
            handledTables[tableId] = true;
            var hidden = stateByTable[tableId] || [];
            for (var i = 0; i < hidden.length; i++) {
                var colKey = hidden[i];
                if (!SAFE_ID_RE.test(colKey)) continue;
                cssRules.push(
                    'table[data-gt-table="' + tableId + '"] [data-gt-col="' + colKey + '"],'
                    + '[data-gt-mobile-table="' + tableId + '"] [data-gt-col="' + colKey + '"]'
                    + '{display:none !important;}'
                );
            }
        });

        // Preserve saved rules for other tables owned by the same user scope.
        try {
            if (window.localStorage) {
                var anyKeyPrefix = null;
                var firstId = Object.keys(configs)[0];
                if (firstId) {
                    var c = configs[firstId];
                    anyKeyPrefix = STORAGE_PREFIX + c.envHash + ':u_' + c.userId + ':' + c.userRole + ':';
                }
                if (anyKeyPrefix) {
                    for (var s = 0; s < window.localStorage.length; s++) {
                        var k = window.localStorage.key(s);
                        if (!k || k.indexOf(anyKeyPrefix) !== 0) continue;
                        var tid = k.slice(anyKeyPrefix.length);
                        if (!SAFE_ID_RE.test(tid) || handledTables[tid]) continue;
                        var raw = readStorageRaw(k);
                        if (!raw) continue;
                        try {
                            var data = JSON.parse(raw);
                            if (data && data.v === 1 && Array.isArray(data.hidden)) {
                                for (var h = 0; h < data.hidden.length; h++) {
                                    var ck = String(data.hidden[h] || '');
                                    if (!SAFE_ID_RE.test(ck)) continue;
                                    cssRules.push(
                                        'table[data-gt-table="' + tid + '"] [data-gt-col="' + ck + '"],'
                                        + '[data-gt-mobile-table="' + tid + '"] [data-gt-col="' + ck + '"]'
                                        + '{display:none !important;}'
                                    );
                                }
                            }
                        } catch (e) {}
                    }
                }
            }
        } catch (e) {}

        getStyleElement().textContent = cssRules.join('\n');
    }

    function updateTableIndicators(tableId) {
        var cfg = configs[tableId];
        if (!cfg) return;

        var hidden = stateByTable[tableId] || [];
        var total = cfg.columns.length;
        var visibleCount = Math.max(1, total - hidden.length);

        // Update empty-state cell colspans inside matching table(s)
        var tables = document.querySelectorAll('table[data-gt-table="' + tableId + '"]');
        for (var i = 0; i < tables.length; i++) {
            var emptyCells = tables[i].querySelectorAll('td[data-gt-empty-colspan]');
            for (var j = 0; j < emptyCells.length; j++) {
                emptyCells[j].colSpan = visibleCount;
            }
        }

        // Update toolbar button count badge & customized state
        var buttons = document.querySelectorAll('[data-gt-manage-columns="' + tableId + '"]');
        for (var b = 0; b < buttons.length; b++) {
            var btn = buttons[b];
            var badge = btn.querySelector('[data-gt-cols-badge="' + tableId + '"]');
            if (hidden.length > 0) {
                btn.classList.add('is-customized');
                if (badge) {
                    badge.textContent = visibleCount + '/' + total;
                    badge.classList.remove('d-none');
                }
            } else {
                btn.classList.remove('is-customized');
                if (badge) {
                    badge.textContent = '';
                    badge.classList.add('d-none');
                }
            }
        }
    }

    function applyTable(tableId) {
        rebuildStyles();
        updateTableIndicators(tableId);
    }

    function applyAllTables() {
        rebuildStyles();
        Object.keys(configs).forEach(function (tableId) {
            updateTableIndicators(tableId);
        });
    }

    function updateModalSummary(cfg) {
        var summaryEl = document.getElementById('gtMcVisibleSummary');
        if (!summaryEl || !cfg) return;

        var hidden = stateByTable[cfg.id] || [];
        var total = cfg.columns.length;
        var visible = Math.max(1, total - hidden.length);
        summaryEl.textContent = visible + ' of ' + total + ' visible';
    }

    function renderModalChecklist(tableId) {
        var cfg = configs[tableId];
        var listEl = document.getElementById('gtMcChecklist');
        var titleEl = document.getElementById('gtMcTableTitle');
        if (!cfg || !listEl) return;

        if (titleEl) {
            titleEl.textContent = cfg.title;
        }

        var hiddenSet = {};
        var hidden = stateByTable[tableId] || [];
        for (var h = 0; h < hidden.length; h++) {
            hiddenSet[hidden[h]] = true;
        }

        listEl.innerHTML = '';

        for (var i = 0; i < cfg.columns.length; i++) {
            var col = cfg.columns[i];
            var isVisible = col.mandatory || !hiddenSet[col.key];
            var inputId = 'gtMcChk_' + tableId + '_' + col.key;

            var labelEl = document.createElement('label');
            labelEl.className = 'gt-mc-option' + (col.mandatory ? ' gt-mc-option-locked' : '') + (isVisible ? ' is-checked' : '');
            labelEl.setAttribute('for', inputId);

            var leftWrap = document.createElement('span');
            leftWrap.className = 'gt-mc-option-left';

            var checkbox = document.createElement('input');
            checkbox.type = 'checkbox';
            checkbox.className = 'form-check-input gt-mc-checkbox';
            checkbox.id = inputId;
            checkbox.value = col.key;
            checkbox.checked = isVisible;
            if (col.mandatory) {
                checkbox.disabled = true;
            }

            var textSpan = document.createElement('span');
            textSpan.className = 'gt-mc-option-label';
            textSpan.textContent = col.label;

            leftWrap.appendChild(checkbox);
            leftWrap.appendChild(textSpan);
            labelEl.appendChild(leftWrap);

            if (col.mandatory) {
                var lockBadge = document.createElement('span');
                lockBadge.className = 'gt-mc-required-badge';
                lockBadge.title = 'This column is required and cannot be hidden.';
                lockBadge.innerHTML = '<i class="bi bi-lock-fill me-1" aria-hidden="true"></i>Required';
                labelEl.appendChild(lockBadge);
            }

            (function (columnConfig, chkEl, itemLabel) {
                chkEl.addEventListener('change', function () {
                    toggleColumn(tableId, columnConfig.key, chkEl.checked, itemLabel, chkEl);
                });
            })(col, checkbox, labelEl);

            listEl.appendChild(labelEl);
        }

        updateModalSummary(cfg);
    }

    function toggleColumn(tableId, colKey, shouldShow, itemLabel, chkEl) {
        var cfg = configs[tableId];
        if (!cfg) return;

        var currentHidden = (stateByTable[tableId] || []).slice();
        var idx = currentHidden.indexOf(colKey);

        if (shouldShow) {
            if (idx !== -1) {
                currentHidden.splice(idx, 1);
            }
        } else {
            // Prevent hiding if fewer than 1 visible column would remain.
            if (cfg.columns.length - currentHidden.length <= 1) {
                if (chkEl) chkEl.checked = true;
                return;
            }
            if (idx === -1) {
                currentHidden.push(colKey);
            }
        }

        saveTableState(cfg, currentHidden);
        if (itemLabel) {
            itemLabel.classList.toggle('is-checked', shouldShow);
        }
        applyTable(tableId);
        updateModalSummary(cfg);
    }

    function showAll(tableId) {
        var cfg = configs[tableId];
        if (!cfg) return;

        saveTableState(cfg, []);
        applyTable(tableId);
        if (activeTableId === tableId) {
            renderModalChecklist(tableId);
        }
    }

    function restoreDefault(tableId) {
        var cfg = configs[tableId];
        if (!cfg) return;

        var defaults = defaultHiddenKeys(cfg);
        saveTableState(cfg, defaults);
        applyTable(tableId);
        if (activeTableId === tableId) {
            renderModalChecklist(tableId);
        }
    }

    function openModal(tableId, triggerEl) {
        if (!configs[tableId]) return;

        var modalEl = document.getElementById('gtManageColumnsModal');
        if (!modalEl || typeof window.bootstrap === 'undefined') return;

        activeTableId = tableId;
        activeTriggerEl = triggerEl || document.activeElement;

        renderModalChecklist(tableId);

        var modalInstance = window.bootstrap.Modal.getOrCreateInstance(modalEl);
        modalInstance.show();
    }

    function bindModalEvents() {
        var modalEl = document.getElementById('gtManageColumnsModal');
        if (!modalEl || modalEl.dataset.gtBound === '1') return;
        modalEl.dataset.gtBound = '1';

        var showAllBtn = document.getElementById('gtMcShowAllBtn');
        var restoreBtn = document.getElementById('gtMcRestoreDefaultBtn');

        if (showAllBtn) {
            showAllBtn.addEventListener('click', function () {
                if (activeTableId) {
                    showAll(activeTableId);
                }
            });
        }

        if (restoreBtn) {
            restoreBtn.addEventListener('click', function () {
                if (activeTableId) {
                    restoreDefault(activeTableId);
                }
            });
        }

        modalEl.addEventListener('hidden.bs.modal', function () {
            if (activeTriggerEl && typeof activeTriggerEl.focus === 'function') {
                try {
                    activeTriggerEl.focus();
                } catch (e) {}
            }
            activeTableId = null;
            activeTriggerEl = null;
        });
    }

    function attachTableObservers() {
        if (typeof window.MutationObserver !== 'function' || observer) return;

        var tables = document.querySelectorAll('table[data-gt-table]');
        if (!tables.length) return;

        observer = new window.MutationObserver(function () {
            if (observerScheduled) return;
            observerScheduled = true;
            window.requestAnimationFrame(function () {
                observerScheduled = false;
                Object.keys(configs).forEach(function (tableId) {
                    updateTableIndicators(tableId);
                });
            });
        });

        for (var i = 0; i < tables.length; i++) {
            var tbody = tables[i].querySelector('tbody');
            if (tbody) {
                observer.observe(tbody, { childList: true });
            }
        }
    }

    function init() {
        parseConfigs();
        stateByTable = {};

        Object.keys(configs).forEach(function (tableId) {
            var loaded = loadTableState(configs[tableId]);
            stateByTable[tableId] = loaded.hidden;
        });

        applyAllTables();
        bindModalEvents();
        attachTableObservers();
    }

    // Delegated click listener supports both static and dynamically rendered buttons
    document.addEventListener('click', function (event) {
        var trigger = event.target.closest ? event.target.closest('[data-gt-manage-columns]') : null;
        if (!trigger) return;

        var tableId = trigger.getAttribute('data-gt-manage-columns');
        if (!tableId) return;

        event.preventDefault();
        openModal(tableId, trigger);
    });

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', init);
    } else {
        init();
    }

    window.GradTrackTableColumns = {
        init: init,
        openModal: openModal,
        applyTable: applyTable,
        showAll: showAll,
        restoreDefault: restoreDefault,
        getVisibleColumns: function (tableId) {
            var cfg = configs[tableId];
            if (!cfg) return [];
            var hidden = stateByTable[tableId] || [];
            var hiddenMap = {};
            for (var i = 0; i < hidden.length; i++) {
                hiddenMap[hidden[i]] = true;
            }
            var out = [];
            for (var j = 0; j < cfg.columns.length; j++) {
                if (cfg.columns[j].mandatory || !hiddenMap[cfg.columns[j].key]) {
                    out.push(cfg.columns[j].key);
                }
            }
            return out;
        }
    };
})(window, document);

