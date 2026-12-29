/**
 * GradTrack Phase 4 — Customizable Dashboard & Chart Engine
 *
 * Powers role-aware dashboard editing, catalog widget addition/removal,
 * drag-and-drop + accessible button reordering, widget width resizing,
 * switchable Chart.js visualization with HTML5 canvas offline fallback,
 * unsaved-draft tracking, and scoped localStorage persistence.
 */
(function (window, document) {
    'use strict';

    var STORAGE_PREFIX = 'gt_dash:v1:';
    var SAFE_ID_RE = /^[a-z0-9_-]{1,64}$/i;

    var chartSpecsById = {};
    var chartInstances = {};
    var activeDash = null;

    var SPAN_LABELS = {
        3: 'Compact (1/4)',
        4: 'Third (1/3)',
        6: 'Half (1/2)',
        8: 'Wide (2/3)',
        12: 'Full Width'
    };

    var FALLBACK_PALETTE = [
        '#1d4ed8', '#16a34a', '#d97706', '#dc2626',
        '#0ea5e9', '#7c3aed', '#0d9488', '#4f46e5', '#64748b'
    ];

    function getDashStyleEl() {
        return document.getElementById('gtDashStyles');
    }

    function clearPrePaintStyles() {
        var el = getDashStyleEl();
        if (el) {
            el.textContent = '';
        }
    }

    function readStorage(key) {
        try {
            return window.localStorage ? window.localStorage.getItem(key) : null;
        } catch (err) {
            return null;
        }
    }

    function writeStorage(key, val) {
        try {
            if (!window.localStorage) return false;
            window.localStorage.setItem(key, val);
            return true;
        } catch (err) {
            return false;
        }
    }

    function removeStorage(key) {
        try {
            if (window.localStorage) {
                window.localStorage.removeItem(key);
            }
        } catch (err) {}
    }

    function notifyToast(msg, type, title) {
        if (typeof window.showGradTrackToast === 'function') {
            window.showGradTrackToast(msg, type || 'info', title || null);
        }
    }

    function askConfirm(options) {
        var okBtn = document.getElementById('gtConfirmOkBtn');
        if (okBtn) {
            okBtn.style.pointerEvents = '';
            okBtn.disabled = false;
        }
        if (typeof window.showGradTrackConfirm === 'function') {
            return window.showGradTrackConfirm(options).then(function (res) {
                var btnAfter = document.getElementById('gtConfirmOkBtn');
                if (btnAfter) {
                    btnAfter.style.pointerEvents = '';
                    btnAfter.disabled = false;
                }
                return res;
            });
        }
        return Promise.resolve(true);
    }

    function escapeHtml(text) {
        return String(text || '').replace(/[&<>"']/g, function (m) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
        });
    }

    function buildStorageKey(cfg) {
        return STORAGE_PREFIX + cfg.envHash + ':u_' + cfg.userId + ':' + cfg.userRole + ':' + cfg.dashboardId;
    }

    function cloneState(st) {
        return {
            v: 1,
            order: (st.order || []).slice(),
            hidden: (st.hidden || []).slice(),
            spans: Object.assign({}, st.spans || {}),
            chartTypes: Object.assign({}, st.chartTypes || {})
        };
    }

    function buildDefaultState(cfg) {
        var order = [];
        var hidden = [];
        var spans = {};
        var chartTypes = {};

        for (var i = 0; i < cfg.catalog.length; i++) {
            var item = cfg.catalog[i];
            order.push(item.id);
            if (!item.defaultVisible && !item.mandatory) {
                hidden.push(item.id);
            }
            spans[item.id] = item.defaultSpan;
            if (item.supportsChartType && item.defaultChartType) {
                chartTypes[item.id] = item.defaultChartType;
            }
        }

        return {
            v: 1,
            order: order,
            hidden: hidden,
            spans: spans,
            chartTypes: chartTypes
        };
    }

    function sanitizeState(raw, cfg, catalogMap) {
        var def = buildDefaultState(cfg);
        if (!raw || typeof raw !== 'object' || Number(raw.v) !== 1) {
            return def;
        }

        var rawOrder = Array.isArray(raw.order) ? raw.order : [];
        var rawHidden = Array.isArray(raw.hidden) ? raw.hidden : [];
        var rawSpans = raw.spans && typeof raw.spans === 'object' ? raw.spans : {};
        var rawChartTypes = raw.chartTypes && typeof raw.chartTypes === 'object' ? raw.chartTypes : {};

        var hiddenSet = {};
        for (var h = 0; h < rawHidden.length; h++) {
            var hid = String(rawHidden[h] || '');
            if (SAFE_ID_RE.test(hid) && catalogMap[hid] && !catalogMap[hid].mandatory) {
                hiddenSet[hid] = true;
            }
        }

        var seen = {};
        var cleanOrder = [];
        for (var o = 0; o < rawOrder.length; o++) {
            var oid = String(rawOrder[o] || '');
            if (SAFE_ID_RE.test(oid) && catalogMap[oid] && !seen[oid]) {
                seen[oid] = true;
                cleanOrder.push(oid);
            }
        }

        // Reconcile any newly introduced authorized catalog items cleanly
        for (var c = 0; c < cfg.catalog.length; c++) {
            var item = cfg.catalog[c];
            if (!seen[item.id]) {
                seen[item.id] = true;
                cleanOrder.push(item.id);
                if (!item.defaultVisible && !item.mandatory) {
                    hiddenSet[item.id] = true;
                }
            }
        }

        var cleanHidden = [];
        for (var k = 0; k < cleanOrder.length; k++) {
            var id = cleanOrder[k];
            if (hiddenSet[id] && catalogMap[id] && !catalogMap[id].mandatory) {
                cleanHidden.push(id);
            }
        }

        // Guarantee at least one visible widget on dashboard
        if (cleanHidden.length >= cleanOrder.length && cleanOrder.length > 0) {
            cleanHidden.shift();
        }

        var cleanSpans = {};
        var cleanChartTypes = {};
        for (var i = 0; i < cfg.catalog.length; i++) {
            var meta = cfg.catalog[i];
            var candidateSpan = parseInt(rawSpans[meta.id], 10);
            if (meta.allowedSpans.indexOf(candidateSpan) !== -1) {
                cleanSpans[meta.id] = candidateSpan;
            } else {
                cleanSpans[meta.id] = meta.defaultSpan;
            }

            if (meta.supportsChartType) {
                var candidateType = String(rawChartTypes[meta.id] || '');
                if (meta.chartTypes && Object.prototype.hasOwnProperty.call(meta.chartTypes, candidateType)) {
                    cleanChartTypes[meta.id] = candidateType;
                } else {
                    cleanChartTypes[meta.id] = meta.defaultChartType;
                }
            }
        }

        return {
            v: 1,
            order: cleanOrder,
            hidden: cleanHidden,
            spans: cleanSpans,
            chartTypes: cleanChartTypes
        };
    }

    function statesEqual(a, b) {
        return JSON.stringify(a) === JSON.stringify(b);
    }

    // -------------------------------------------------------------------------
    // Chart Registry & Rendering (Chart.js 4 + Offline HTML5 Canvas Fallback)
    // -------------------------------------------------------------------------
    function collectChartSpecs(root) {
        var nodes = (root || document).querySelectorAll('script.gt-dash-chart-spec[type="application/json"]');
        for (var i = 0; i < nodes.length; i++) {
            try {
                var spec = JSON.parse(nodes[i].textContent || '{}');
                if (spec && spec.canvasId) {
                    chartSpecsById[spec.canvasId] = spec;
                }
            } catch (err) {}
        }
    }

    function isDatasetEmpty(spec, chartType) {
        var labels = Array.isArray(spec.labels) ? spec.labels : [];
        var datasets = Array.isArray(spec.datasets) ? spec.datasets : [];
        if (labels.length === 0 || datasets.length === 0) {
            return true;
        }
        var effectiveType = chartType || spec.defaultType || 'bar';
        if (effectiveType === 'pie' || effectiveType === 'doughnut') {
            var total = 0;
            for (var d = 0; d < datasets.length; d++) {
                var arr = datasets[d].data || [];
                for (var v = 0; v < arr.length; v++) {
                    total += Number(arr[v]) || 0;
                }
            }
            return total <= 0;
        }
        return false;
    }

    function resolveDatasetColors(dataset, count, chartType, dsIndex) {
        if (Array.isArray(dataset.backgroundColor) && dataset.backgroundColor.length > 0) {
            return dataset.backgroundColor;
        }
        if (typeof dataset.backgroundColor === 'string' && dataset.backgroundColor !== '') {
            if (chartType === 'pie' || chartType === 'doughnut') {
                return FALLBACK_PALETTE.slice(0, Math.max(count, 1));
            }
            return dataset.backgroundColor;
        }
        if (chartType === 'pie' || chartType === 'doughnut') {
            var list = [];
            for (var i = 0; i < Math.max(count, 1); i++) {
                list.push(FALLBACK_PALETTE[i % FALLBACK_PALETTE.length]);
            }
            return list;
        }
        return FALLBACK_PALETTE[dsIndex % FALLBACK_PALETTE.length];
    }

    function drawFallbackCanvas(canvas, chartType, spec) {
        var rect = canvas.parentElement ? canvas.parentElement.getBoundingClientRect() : null;
        var cssWidth = Math.max(rect && rect.width ? rect.width : 320, 220);
        var cssHeight = Number(spec.height) || 230;
        var dpr = window.devicePixelRatio || 1;

        canvas.width = Math.floor(cssWidth * dpr);
        canvas.height = Math.floor(cssHeight * dpr);
        canvas.style.width = '100%';
        canvas.style.height = cssHeight + 'px';

        var ctx = canvas.getContext('2d');
        if (!ctx) return;
        ctx.save();
        ctx.scale(dpr, dpr);
        ctx.clearRect(0, 0, cssWidth, cssHeight);

        var labels = spec.labels || [];
        var datasets = spec.datasets || [];
        ctx.font = '11px system-ui, -apple-system, Segoe UI, Roboto, sans-serif';

        if (chartType === 'doughnut' || chartType === 'pie') {
            var values = (datasets[0] && datasets[0].data) || [];
            var colors = resolveDatasetColors(datasets[0] || {}, values.length, chartType, 0);
            var sum = values.reduce(function (acc, val) { return acc + Math.max(0, Number(val) || 0); }, 0);
            var cx = cssWidth * 0.34;
            var cy = cssHeight * 0.5;
            var radius = Math.min(cx - 16, cy - 16, 86);
            var startAngle = -Math.PI / 2;

            for (var i = 0; i < values.length; i++) {
                var val = Math.max(0, Number(values[i]) || 0);
                var slice = sum > 0 ? (val / sum) * Math.PI * 2 : 0;
                ctx.beginPath();
                ctx.moveTo(cx, cy);
                ctx.arc(cx, cy, radius, startAngle, startAngle + slice);
                ctx.closePath();
                ctx.fillStyle = Array.isArray(colors) ? colors[i % colors.length] : colors;
                ctx.fill();
                startAngle += slice;
            }
            if (chartType === 'doughnut') {
                ctx.beginPath();
                ctx.arc(cx, cy, radius * 0.55, 0, Math.PI * 2);
                ctx.fillStyle = '#ffffff';
                ctx.fill();
            }

            var lx = cssWidth * 0.62;
            var ly = 24;
            for (var l = 0; l < labels.length && ly < cssHeight - 16; l++) {
                ctx.fillStyle = Array.isArray(colors) ? colors[l % colors.length] : colors;
                ctx.fillRect(lx, ly - 8, 10, 10);
                ctx.fillStyle = '#334155';
                ctx.fillText(String(labels[l]).slice(0, 20) + ' (' + (Number(values[l]) || 0) + ')', lx + 15, ly + 1);
                ly += 20;
            }
            ctx.restore();
            return;
        }

        // Cartesian (bar, horizontalBar, line)
        var padL = chartType === 'horizontalBar' ? 92 : 38;
        var padR = 16;
        var padT = 18;
        var padB = 34;
        var plotW = Math.max(cssWidth - padL - padR, 40);
        var plotH = Math.max(cssHeight - padT - padB, 40);

        var maxVal = Number(spec.options && spec.options.maxY) || 0;
        for (var d = 0; d < datasets.length; d++) {
            var dVals = datasets[d].data || [];
            for (var j = 0; j < dVals.length; j++) {
                maxVal = Math.max(maxVal, Number(dVals[j]) || 0);
            }
        }
        if (maxVal <= 0) maxVal = 10;

        ctx.strokeStyle = '#e2e8f0';
        ctx.lineWidth = 1;
        for (var g = 0; g <= 4; g++) {
            var gy = padT + (plotH * g) / 4;
            ctx.beginPath();
            ctx.moveTo(padL, gy);
            ctx.lineTo(padL + plotW, gy);
            ctx.stroke();
        }

        if (chartType === 'horizontalBar') {
            var rowH = plotH / Math.max(labels.length, 1);
            var hBarH = Math.min(18, rowH * 0.58);
            var hVals = (datasets[0] && datasets[0].data) || [];
            var hColor = resolveDatasetColors(datasets[0] || {}, hVals.length, 'bar', 0);

            for (var r = 0; r < labels.length; r++) {
                var ratio = Math.min(1, Math.max(0, (Number(hVals[r]) || 0) / maxVal));
                var yPos = padT + r * rowH + (rowH - hBarH) / 2;
                ctx.fillStyle = Array.isArray(hColor) ? hColor[r % hColor.length] : hColor;
                ctx.fillRect(padL, yPos, plotW * ratio, hBarH);
                ctx.fillStyle = '#475569';
                ctx.fillText(String(labels[r]).slice(0, 14), 6, yPos + hBarH * 0.75);
            }
            ctx.restore();
            return;
        }

        if (chartType === 'line') {
            for (var ld = 0; ld < datasets.length; ld++) {
                var lVals = datasets[ld].data || [];
                var lColor = typeof datasets[ld].borderColor === 'string'
                    ? datasets[ld].borderColor
                    : FALLBACK_PALETTE[ld % FALLBACK_PALETTE.length];
                ctx.strokeStyle = lColor;
                ctx.lineWidth = 2.5;
                ctx.beginPath();
                for (var p = 0; p < labels.length; p++) {
                    var px = labels.length === 1 ? padL + plotW / 2 : padL + (plotW * p) / (labels.length - 1);
                    var py = padT + plotH - ((Number(lVals[p]) || 0) / maxVal) * plotH;
                    if (p === 0) ctx.moveTo(px, py);
                    else ctx.lineTo(px, py);
                }
                ctx.stroke();
            }
        } else {
            var groupW = plotW / Math.max(labels.length, 1);
            var subW = Math.min(26, (groupW * 0.7) / Math.max(datasets.length, 1));
            for (var bd = 0; bd < datasets.length; bd++) {
                var bVals = datasets[bd].data || [];
                var bColor = resolveDatasetColors(datasets[bd], bVals.length, 'bar', bd);
                for (var bi = 0; bi < labels.length; bi++) {
                    var bh = ((Number(bVals[bi]) || 0) / maxVal) * plotH;
                    var bx = padL + bi * groupW + (groupW - subW * datasets.length) / 2 + bd * subW;
                    var by = padT + plotH - bh;
                    ctx.fillStyle = Array.isArray(bColor) ? bColor[bi % bColor.length] : bColor;
                    ctx.fillRect(bx, by, Math.max(subW - 2, 4), bh);
                }
            }
        }

        ctx.fillStyle = '#475569';
        var labelStep = Math.ceil(labels.length / 6);
        for (var xi = 0; xi < labels.length; xi += labelStep) {
            var lxPos = padL + (plotW * (xi + 0.5)) / Math.max(labels.length, 1) - 18;
            ctx.fillText(String(labels[xi]).slice(0, 10), lxPos, padT + plotH + 16);
        }

        ctx.restore();
    }

    function renderSingleChart(canvasId, selectedType) {
        var spec = chartSpecsById[canvasId];
        var canvas = document.getElementById(canvasId);
        if (!spec || !canvas) return;

        var wrapper = canvas.closest('.gt-dash-chart-box') || canvas.parentElement;
        var emptyEl = wrapper ? wrapper.querySelector('.gt-dash-chart-empty') : null;
        var chartType = selectedType || spec.defaultType || 'bar';

        if (chartInstances[canvasId]) {
            try {
                chartInstances[canvasId].destroy();
            } catch (err) {}
            delete chartInstances[canvasId];
        }

        if (isDatasetEmpty(spec, chartType)) {
            canvas.style.display = 'none';
            if (emptyEl) {
                emptyEl.classList.remove('d-none');
                var msgNode = emptyEl.querySelector('.gt-dash-chart-empty-text');
                if (msgNode && spec.options && spec.options.emptyMessage) {
                    msgNode.textContent = spec.options.emptyMessage;
                }
            }
            return;
        }

        canvas.style.display = '';
        if (emptyEl) {
            emptyEl.classList.add('d-none');
        }

        if (typeof window.Chart !== 'function') {
            drawFallbackCanvas(canvas, chartType, spec);
            return;
        }

        var isHorizontal = (chartType === 'horizontalBar');
        var jsType = isHorizontal ? 'bar' : chartType;
        var isCircular = (jsType === 'pie' || jsType === 'doughnut');
        var opts = spec.options || {};

        var datasets = (spec.datasets || []).map(function (ds, idx) {
            var copy = Object.assign({}, ds);
            if (jsType === 'line') {
                copy.tension = typeof copy.tension === 'number' ? copy.tension : 0.35;
                copy.fill = copy.fill !== undefined ? copy.fill : true;
                if (!copy.borderColor) {
                    copy.borderColor = FALLBACK_PALETTE[idx % FALLBACK_PALETTE.length];
                }
                if (!copy.backgroundColor || Array.isArray(copy.backgroundColor)) {
                    copy.backgroundColor = 'rgba(29, 78, 216, 0.14)';
                }
            } else if (isCircular) {
                if (!Array.isArray(copy.backgroundColor) || copy.backgroundColor.length <= 1) {
                    copy.backgroundColor = FALLBACK_PALETTE.slice(0, Math.max(spec.labels.length, 1));
                }
                copy.borderWidth = 1;
            } else {
                if (copy.backgroundColor === undefined) {
                    copy.backgroundColor = FALLBACK_PALETTE[idx % FALLBACK_PALETTE.length];
                }
                copy.borderRadius = typeof copy.borderRadius === 'number' ? copy.borderRadius : 5;
            }
            return copy;
        });

        var chartOpts = {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: isCircular || datasets.length > 1 || !!opts.showLegend,
                    position: opts.legendPosition || 'bottom',
                    labels: { boxWidth: 12, padding: 12 }
                }
            }
        };

        if (jsType === 'doughnut' && opts.cutout) {
            chartOpts.cutout = opts.cutout;
        }

        if (!isCircular) {
            var valueAxis = { beginAtZero: true };
            if (typeof opts.maxY === 'number' && opts.maxY > 0) {
                valueAxis.max = opts.maxY;
            }
            if (typeof opts.stepSize === 'number' && opts.stepSize > 0) {
                valueAxis.ticks = { stepSize: opts.stepSize };
            }
            if (opts.unit) {
                valueAxis.ticks = Object.assign({}, valueAxis.ticks || {}, {
                    callback: function (v) { return v + opts.unit; }
                });
            }

            if (isHorizontal) {
                chartOpts.indexAxis = 'y';
                chartOpts.scales = { x: valueAxis };
            } else {
                chartOpts.scales = { y: valueAxis };
            }
        }

        try {
            chartInstances[canvasId] = new window.Chart(canvas, {
                type: jsType,
                data: {
                    labels: spec.labels,
                    datasets: datasets
                },
                options: chartOpts
            });
        } catch (err) {
            drawFallbackCanvas(canvas, chartType, spec);
        }
    }

    function renderAllVisibleCharts(ctx) {
        collectChartSpecs(ctx.grid);
        var state = ctx.editing ? ctx.draftState : ctx.savedState;
        var canvases = ctx.grid.querySelectorAll('canvas[data-gt-chart-canvas]');
        for (var i = 0; i < canvases.length; i++) {
            var canvas = canvases[i];
            var widgetEl = canvas.closest('[data-gt-widget]');
            if (!widgetEl || widgetEl.hidden) continue;
            var wid = widgetEl.getAttribute('data-gt-widget');
            var chartType = (state && state.chartTypes && state.chartTypes[wid]) || null;
            renderSingleChart(canvas.id, chartType);
        }
    }

    // -------------------------------------------------------------------------
    // Dashboard DOM Chroming, Span Application, Reordering & Modal Library
    // -------------------------------------------------------------------------
    function ensureWidgetChrome(ctx, widgetEl, meta) {
        var existing = widgetEl.querySelector('.gt-dash-widget-chrome');
        if (existing) return;

        var chrome = document.createElement('div');
        chrome.className = 'gt-dash-widget-chrome';
        chrome.innerHTML =
            '<div class="d-flex align-items-center gap-1 min-w-0">' +
            '<span class="gt-dash-drag-handle" draggable="true" title="Drag to rearrange widget" aria-label="Drag ' + escapeHtml(meta.title) + '"><i class="bi bi-grip-vertical"></i></span>' +
            '<span class="gt-dash-chrome-title text-truncate">' + escapeHtml(meta.title) + '</span>' +
            '</div>' +
            '<div class="gt-dash-chrome-controls d-flex align-items-center gap-1 flex-wrap">' +
            '<button type="button" class="btn btn-light btn-xs gt-dash-ctrl-btn" data-gt-action="up" title="Move Up" aria-label="Move ' + escapeHtml(meta.title) + ' up"><i class="bi bi-arrow-up"></i></button>' +
            '<button type="button" class="btn btn-light btn-xs gt-dash-ctrl-btn" data-gt-action="down" title="Move Down" aria-label="Move ' + escapeHtml(meta.title) + ' down"><i class="bi bi-arrow-down"></i></button>' +
            '</div>';

        var controls = chrome.querySelector('.gt-dash-chrome-controls');

        if (meta.allowedSpans && meta.allowedSpans.length > 1) {
            var spanSel = document.createElement('select');
            spanSel.className = 'form-select form-select-sm gt-dash-ctrl-select';
            spanSel.setAttribute('data-gt-action', 'span');
            spanSel.setAttribute('aria-label', 'Width for ' + meta.title);
            for (var s = 0; s < meta.allowedSpans.length; s++) {
                var sp = meta.allowedSpans[s];
                var opt = document.createElement('option');
                opt.value = String(sp);
                opt.textContent = SPAN_LABELS[sp] || (sp + ' cols');
                spanSel.appendChild(opt);
            }
            controls.appendChild(spanSel);
        }

        if (meta.supportsChartType && meta.chartTypes) {
            var typeKeys = Object.keys(meta.chartTypes);
            if (typeKeys.length > 1) {
                var typeSel = document.createElement('select');
                typeSel.className = 'form-select form-select-sm gt-dash-ctrl-select';
                typeSel.setAttribute('data-gt-action', 'chart-type');
                typeSel.setAttribute('aria-label', 'Chart type for ' + meta.title);
                for (var t = 0; t < typeKeys.length; t++) {
                    var key = typeKeys[t];
                    var tOpt = document.createElement('option');
                    tOpt.value = key;
                    tOpt.textContent = meta.chartTypes[key];
                    typeSel.appendChild(tOpt);
                }
                controls.appendChild(typeSel);
            }
        }

        if (meta.removable !== false) {
            var remBtn = document.createElement('button');
            remBtn.type = 'button';
            remBtn.className = 'btn btn-outline-danger btn-xs gt-dash-ctrl-btn';
            remBtn.setAttribute('data-gt-action', 'remove');
            remBtn.setAttribute('title', 'Remove widget from dashboard');
            remBtn.setAttribute('aria-label', 'Remove ' + meta.title);
            remBtn.innerHTML = '<i class="bi bi-x-lg"></i>';
            controls.appendChild(remBtn);
        }

        widgetEl.insertBefore(chrome, widgetEl.firstChild);
    }

    function applySpanClass(widgetEl, spanVal) {
        widgetEl.classList.remove('gt-dash-span-3', 'gt-dash-span-4', 'gt-dash-span-6', 'gt-dash-span-8', 'gt-dash-span-12');
        var cleanSpan = [3, 4, 6, 8, 12].indexOf(Number(spanVal)) !== -1 ? Number(spanVal) : 12;
        widgetEl.classList.add('gt-dash-span-' + cleanSpan);
    }

    function applyLayoutToDom(ctx, state) {
        clearPrePaintStyles();
        var hiddenMap = {};
        for (var h = 0; h < state.hidden.length; h++) {
            hiddenMap[state.hidden[h]] = true;
        }

        var fragment = document.createDocumentFragment();
        var appended = {};

        for (var i = 0; i < state.order.length; i++) {
            var id = state.order[i];
            var meta = ctx.catalogMap[id];
            var el = ctx.widgetsById[id];
            if (!meta || !el) continue;

            ensureWidgetChrome(ctx, el, meta);
            el.hidden = !meta.mandatory && !!hiddenMap[id];
            applySpanClass(el, (state.spans && state.spans[id]) || meta.defaultSpan);

            var spanSel = el.querySelector('select[data-gt-action="span"]');
            if (spanSel && state.spans && state.spans[id]) {
                spanSel.value = String(state.spans[id]);
            }
            var typeSel = el.querySelector('select[data-gt-action="chart-type"]');
            if (typeSel && state.chartTypes && state.chartTypes[id]) {
                typeSel.value = String(state.chartTypes[id]);
            }

            fragment.appendChild(el);
            appended[id] = true;
        }

        // Hide any DOM node whose widget ID is no longer authorized in catalogMap
        var allIds = Object.keys(ctx.widgetsById);
        for (var j = 0; j < allIds.length; j++) {
            var wid = allIds[j];
            if (!appended[wid]) {
                ctx.widgetsById[wid].hidden = true;
                fragment.appendChild(ctx.widgetsById[wid]);
            }
        }

        ctx.grid.appendChild(fragment);

        var isCustomized = !statesEqual(ctx.savedState, ctx.defaultState);
        if (ctx.customDot) {
            ctx.customDot.classList.toggle('d-none', !isCustomized);
        }
        ctx.grid.setAttribute('data-gt-dash-customized', isCustomized ? '1' : '0');

        if (ctx.unsavedBadge) {
            var hasUnsaved = ctx.editing && !statesEqual(ctx.draftState, ctx.savedState);
            ctx.unsavedBadge.classList.toggle('d-none', !hasUnsaved);
        }

        updateVisibleMoveButtons(ctx);
        renderAllVisibleCharts(ctx);
    }

    function updateVisibleMoveButtons(ctx) {
        var visibleEls = [];
        var children = ctx.grid.children;
        for (var i = 0; i < children.length; i++) {
            var child = children[i];
            if (child.hasAttribute('data-gt-widget') && !child.hidden) {
                visibleEls.push(child);
            }
        }

        for (var j = 0; j < visibleEls.length; j++) {
            var el = visibleEls[j];
            var upBtn = el.querySelector('button[data-gt-action="up"]');
            var downBtn = el.querySelector('button[data-gt-action="down"]');
            if (upBtn) upBtn.disabled = (j === 0);
            if (downBtn) downBtn.disabled = (j === visibleEls.length - 1);
        }
    }

    function moveVisibleWidget(ctx, widgetId, delta) {
        var visibleIds = ctx.draftState.order.filter(function (id) {
            return ctx.catalogMap[id] && ctx.widgetsById[id] && ctx.draftState.hidden.indexOf(id) === -1;
        });

        var curVisIdx = visibleIds.indexOf(widgetId);
        if (curVisIdx === -1) return;
        var targetVisIdx = curVisIdx + delta;
        if (targetVisIdx < 0 || targetVisIdx >= visibleIds.length) return;

        var swapWithId = visibleIds[targetVisIdx];
        var idxA = ctx.draftState.order.indexOf(widgetId);
        var idxB = ctx.draftState.order.indexOf(swapWithId);
        if (idxA === -1 || idxB === -1) return;

        var tmp = ctx.draftState.order[idxA];
        ctx.draftState.order[idxA] = ctx.draftState.order[idxB];
        ctx.draftState.order[idxB] = tmp;

        applyLayoutToDom(ctx, ctx.draftState);

        var focusBtn = ctx.widgetsById[widgetId]
            ? ctx.widgetsById[widgetId].querySelector('button[data-gt-action="' + (delta < 0 ? 'up' : 'down') + '"]')
            : null;
        if (focusBtn && !focusBtn.disabled) {
            focusBtn.focus();
        }
    }

    function reorderWidgetBefore(ctx, draggedId, targetId, insertAfter) {
        if (!draggedId || !targetId || draggedId === targetId) return;
        var order = ctx.draftState.order.slice();
        var fromIdx = order.indexOf(draggedId);
        if (fromIdx === -1) return;
        order.splice(fromIdx, 1);

        var toIdx = order.indexOf(targetId);
        if (toIdx === -1) {
            order.push(draggedId);
        } else {
            order.splice(insertAfter ? toIdx + 1 : toIdx, 0, draggedId);
        }

        ctx.draftState.order = order;
        applyLayoutToDom(ctx, ctx.draftState);
    }

    function enterEditMode(ctx) {
        ctx.editing = true;
        ctx.draftState = cloneState(ctx.savedState);
        ctx.grid.classList.add('gt-dash-editing');
        if (ctx.editBar) ctx.editBar.classList.remove('d-none');
        if (ctx.triggerBtn) {
            ctx.triggerBtn.setAttribute('aria-expanded', 'true');
            ctx.triggerBtn.classList.add('active');
        }
        applyLayoutToDom(ctx, ctx.draftState);
    }

    function exitEditMode(ctx, commitState) {
        if (commitState) {
            ctx.savedState = cloneState(ctx.draftState);
            writeStorage(ctx.storageKey, JSON.stringify(ctx.savedState));
        }
        ctx.editing = false;
        ctx.draftState = cloneState(ctx.savedState);
        ctx.grid.classList.remove('gt-dash-editing');
        if (ctx.editBar) ctx.editBar.classList.add('d-none');
        if (ctx.triggerBtn) {
            ctx.triggerBtn.setAttribute('aria-expanded', 'false');
            ctx.triggerBtn.classList.remove('active');
        }
        applyLayoutToDom(ctx, ctx.savedState);
    }

    // -------------------------------------------------------------------------
    // Add Widget Library Modal Controller
    // -------------------------------------------------------------------------
    var modalCategory = 'All';
    var modalSearch = '';

    function renderAddWidgetModal(ctx) {
        var catWrap = document.getElementById('gtAddWidgetCategories');
        var gridWrap = document.getElementById('gtAddWidgetCatalogGrid');
        var emptyEl = document.getElementById('gtAddWidgetEmptyState');
        var countInfo = document.getElementById('gtAddWidgetCountInfo');
        var activeInfo = document.getElementById('gtAddWidgetActiveCount');
        if (!catWrap || !gridWrap) return;

        var state = ctx.editing ? ctx.draftState : ctx.savedState;
        var hiddenMap = {};
        for (var h = 0; h < state.hidden.length; h++) {
            hiddenMap[state.hidden[h]] = true;
        }

        var cats = ['All'];
        var catSeen = { All: true };
        var activeCount = 0;
        for (var c = 0; c < ctx.cfg.catalog.length; c++) {
            var w = ctx.cfg.catalog[c];
            if (!catSeen[w.category]) {
                catSeen[w.category] = true;
                cats.push(w.category);
            }
            if (!hiddenMap[w.id]) {
                activeCount++;
            }
        }
        if (cats.indexOf(modalCategory) === -1) {
            modalCategory = 'All';
        }

        catWrap.innerHTML = '';
        for (var i = 0; i < cats.length; i++) {
            (function (cat) {
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'btn btn-xs gt-dash-cat-pill ' + (modalCategory === cat ? 'btn-primary' : 'btn-outline-secondary');
                btn.textContent = cat;
                btn.addEventListener('click', function () {
                    modalCategory = cat;
                    renderAddWidgetModal(ctx);
                });
                catWrap.appendChild(btn);
            })(cats[i]);
        }

        var q = modalSearch.trim().toLowerCase();
        var filtered = ctx.cfg.catalog.filter(function (item) {
            if (modalCategory !== 'All' && item.category !== modalCategory) return false;
            if (!q) return true;
            return (item.title + ' ' + item.description + ' ' + item.category).toLowerCase().indexOf(q) !== -1;
        });

        // Show unadded widgets first, already-added widgets second
        filtered.sort(function (a, b) {
            var aHidden = !!hiddenMap[a.id];
            var bHidden = !!hiddenMap[b.id];
            if (aHidden !== bHidden) return aHidden ? -1 : 1;
            return a.defaultOrder - b.defaultOrder;
        });

        gridWrap.innerHTML = '';
        for (var j = 0; j < filtered.length; j++) {
            (function (meta) {
                var isActive = !hiddenMap[meta.id];
                var card = document.createElement('div');
                card.className = 'gt-dash-catalog-card' + (isActive ? ' is-added' : '');
                card.setAttribute('role', 'listitem');

                var badgeHtml = meta.badgeText
                    ? '<span class="badge bg-info-subtle text-info-emphasis border border-info-subtle" style="font-size:0.68rem;">' + escapeHtml(meta.badgeText) + '</span>'
                    : '';

                var actionHtml = isActive
                    ? '<span class="badge bg-success-subtle text-success border border-success-subtle px-2 py-1"><i class="bi bi-check-circle-fill me-1"></i>On Dashboard</span>'
                    : '<button type="button" class="btn btn-primary btn-sm px-3 fw-semibold gt-dash-modal-add-btn" data-gt-add-widget="' + escapeHtml(meta.id) + '"><i class="bi bi-plus-lg me-1"></i>Add Widget</button>';

                card.innerHTML =
                    '<div class="d-flex align-items-start gap-2 mb-2">' +
                    '  <div class="gt-dash-catalog-icon flex-shrink-0"><i class="bi ' + escapeHtml(meta.icon) + '"></i></div>' +
                    '  <div class="min-w-0 flex-grow-1">' +
                    '    <div class="fw-bold text-dark small mb-0">' + escapeHtml(meta.title) + '</div>' +
                    '    <div class="d-flex flex-wrap gap-1 mt-1">' +
                    '      <span class="badge bg-light text-secondary border" style="font-size:0.68rem;">' + escapeHtml(meta.category) + '</span>' +
                           badgeHtml +
                    '    </div>' +
                    '  </div>' +
                    '</div>' +
                    '<p class="text-secondary small mb-3 flex-grow-1" style="line-height:1.4;">' + escapeHtml(meta.description) + '</p>' +
                    '<div class="d-flex align-items-center justify-content-between gap-2 pt-2 border-top">' +
                    '  <span class="text-muted" style="font-size:0.72rem;">' + (meta.supportsChartType ? 'Switchable Chart Type' : (SPAN_LABELS[meta.defaultSpan] || 'Widget')) + '</span>' +
                       actionHtml +
                    '</div>';

                var addBtn = card.querySelector('[data-gt-add-widget]');
                if (addBtn) {
                    addBtn.addEventListener('click', function () {
                        if (!ctx.editing) {
                            enterEditMode(ctx);
                        }
                        var hidIdx = ctx.draftState.hidden.indexOf(meta.id);
                        if (hidIdx !== -1) {
                            ctx.draftState.hidden.splice(hidIdx, 1);
                        }
                        var ordIdx = ctx.draftState.order.indexOf(meta.id);
                        if (ordIdx !== -1) {
                            ctx.draftState.order.splice(ordIdx, 1);
                        }
                        ctx.draftState.order.push(meta.id);
                        applyLayoutToDom(ctx, ctx.draftState);
                        renderAddWidgetModal(ctx);
                        notifyToast(meta.title + ' added. Click Save Layout to keep changes.', 'success', 'Widget Added');
                    });
                }

                gridWrap.appendChild(card);
            })(filtered[j]);
        }

        if (emptyEl) {
            emptyEl.classList.toggle('d-none', filtered.length > 0);
        }
        if (countInfo) {
            countInfo.textContent = 'Showing ' + filtered.length + ' of ' + ctx.cfg.catalog.length + ' authorized widgets';
        }
        if (activeInfo) {
            activeInfo.textContent = activeCount + ' active on dashboard';
        }
    }

    // -------------------------------------------------------------------------
    // Bootstrap Dashboard Customizer for Current Page
    // -------------------------------------------------------------------------
    function initDashboard() {
        var grid = document.querySelector('.gt-dash-grid[data-gt-dashboard]');
        var configScript = document.querySelector('script.gt-dash-config[data-gt-dash-id]');
        if (!grid || !configScript) {
            return;
        }

        var cfg = null;
        try {
            cfg = JSON.parse(configScript.textContent || '{}');
        } catch (err) {
            return;
        }
        if (!cfg || !cfg.dashboardId || !Array.isArray(cfg.catalog)) {
            return;
        }

        var catalogMap = {};
        for (var i = 0; i < cfg.catalog.length; i++) {
            catalogMap[cfg.catalog[i].id] = cfg.catalog[i];
        }

        var widgetsById = {};
        var domWidgets = grid.querySelectorAll('[data-gt-widget]');
        for (var j = 0; j < domWidgets.length; j++) {
            var wid = domWidgets[j].getAttribute('data-gt-widget');
            if (wid && SAFE_ID_RE.test(wid)) {
                widgetsById[wid] = domWidgets[j];
            }
        }

        var storageKey = buildStorageKey(cfg);
        var defaultState = buildDefaultState(cfg);
        var savedRaw = readStorage(storageKey);
        var savedParsed = null;
        if (savedRaw) {
            try {
                savedParsed = JSON.parse(savedRaw);
            } catch (err) {
                savedParsed = null;
            }
        }
        var savedState = sanitizeState(savedParsed, cfg, catalogMap);

        var ctx = {
            cfg: cfg,
            catalogMap: catalogMap,
            widgetsById: widgetsById,
            grid: grid,
            storageKey: storageKey,
            defaultState: defaultState,
            savedState: savedState,
            draftState: cloneState(savedState),
            editing: false,
            triggerBtn: document.getElementById('gtCustomizeDashBtn'),
            customDot: document.getElementById('gtDashCustomDot'),
            editBar: document.getElementById('gtDashEditBar'),
            unsavedBadge: document.getElementById('gtDashUnsavedBadge'),
            draggedId: null
        };
        activeDash = ctx;

        // Render initial layout & charts
        applyLayoutToDom(ctx, ctx.savedState);

        // Toggle Edit Mode trigger
        if (ctx.triggerBtn) {
            ctx.triggerBtn.addEventListener('click', function () {
                if (ctx.editing) {
                    var cancelBtn = document.getElementById('gtDashCancelBtn');
                    if (cancelBtn) cancelBtn.click();
                } else {
                    enterEditMode(ctx);
                }
            });
        }

        // Toolbar Actions
        var addWidgetBtn = document.getElementById('gtDashAddWidgetBtn');
        var saveBtn = document.getElementById('gtDashSaveBtn');
        var cancelBtn = document.getElementById('gtDashCancelBtn');
        var resetBtn = document.getElementById('gtDashResetBtn');

        if (addWidgetBtn) {
            addWidgetBtn.addEventListener('click', function () {
                renderAddWidgetModal(ctx);
                var modalEl = document.getElementById('gtAddWidgetModal');
                if (modalEl && window.bootstrap && window.bootstrap.Modal) {
                    window.bootstrap.Modal.getOrCreateInstance(modalEl).show();
                }
            });
        }

        if (saveBtn) {
            saveBtn.addEventListener('click', function () {
                exitEditMode(ctx, true);
                notifyToast('Dashboard layout has been saved for your account.', 'success', 'Layout Saved');
            });
        }

        if (cancelBtn) {
            cancelBtn.addEventListener('click', function () {
                if (ctx.editing && !statesEqual(ctx.draftState, ctx.savedState)) {
                    askConfirm({
                        title: 'Discard Unsaved Changes?',
                        message: 'You have unsaved dashboard layout changes. Discard them and return to View Mode?',
                        confirmText: 'Discard Changes',
                        cancelText: 'Keep Editing',
                        type: 'danger'
                    }).then(function (confirmed) {
                        if (confirmed) {
                            exitEditMode(ctx, false);
                        }
                    });
                } else {
                    exitEditMode(ctx, false);
                }
            });
        }

        if (resetBtn) {
            resetBtn.addEventListener('click', function () {
                askConfirm({
                    title: 'Restore Default Dashboard?',
                    message: 'Restore the original approved GradTrack dashboard layout? Any custom widget arrangement or hidden cards will be reset.',
                    confirmText: 'Restore Default',
                    cancelText: 'Cancel',
                    type: 'danger'
                }).then(function (confirmed) {
                    if (!confirmed) return;
                    removeStorage(ctx.storageKey);
                    ctx.draftState = cloneState(ctx.defaultState);
                    ctx.savedState = cloneState(ctx.defaultState);
                    exitEditMode(ctx, false);
                    notifyToast('Default GradTrack dashboard layout restored.', 'success', 'Default Restored');
                });
            });
        }

        // Add Widget search box binding
        var searchInput = document.getElementById('gtAddWidgetSearch');
        if (searchInput) {
            searchInput.addEventListener('input', function () {
                modalSearch = searchInput.value || '';
                if (activeDash) renderAddWidgetModal(activeDash);
            });
        }

        // Widget Chrome Click & Select Delegated Handlers
        grid.addEventListener('click', function (e) {
            if (!ctx.editing) return;
            var actionBtn = e.target.closest('[data-gt-action]');
            if (!actionBtn) return;

            var widgetEl = actionBtn.closest('[data-gt-widget]');
            if (!widgetEl) return;
            var wid = widgetEl.getAttribute('data-gt-widget');
            var action = actionBtn.getAttribute('data-gt-action');

            if (action === 'up') {
                moveVisibleWidget(ctx, wid, -1);
            } else if (action === 'down') {
                moveVisibleWidget(ctx, wid, 1);
            } else if (action === 'remove') {
                var meta = ctx.catalogMap[wid];
                if (!meta || !meta.removable) return;
                if (ctx.draftState.hidden.indexOf(wid) === -1) {
                    ctx.draftState.hidden.push(wid);
                }
                applyLayoutToDom(ctx, ctx.draftState);
                notifyToast(meta.title + ' removed from view. Re-add anytime via Add Widget.', 'info', 'Widget Removed');
            }
        });

        grid.addEventListener('change', function (e) {
            if (!ctx.editing) return;
            var sel = e.target.closest('select[data-gt-action]');
            if (!sel) return;
            var widgetEl = sel.closest('[data-gt-widget]');
            if (!widgetEl) return;
            var wid = widgetEl.getAttribute('data-gt-widget');
            var action = sel.getAttribute('data-gt-action');

            if (action === 'span') {
                var newSpan = parseInt(sel.value, 10);
                var meta = ctx.catalogMap[wid];
                if (meta && meta.allowedSpans.indexOf(newSpan) !== -1) {
                    ctx.draftState.spans[wid] = newSpan;
                    applyLayoutToDom(ctx, ctx.draftState);
                }
            } else if (action === 'chart-type') {
                var newType = String(sel.value || '');
                var metaChart = ctx.catalogMap[wid];
                if (metaChart && metaChart.chartTypes && metaChart.chartTypes[newType]) {
                    ctx.draftState.chartTypes[wid] = newType;
                    var canvas = widgetEl.querySelector('canvas[data-gt-chart-canvas]');
                    if (canvas) {
                        renderSingleChart(canvas.id, newType);
                    }
                    if (ctx.unsavedBadge) {
                        ctx.unsavedBadge.classList.toggle('d-none', statesEqual(ctx.draftState, ctx.savedState));
                    }
                }
            }
        });

        // HTML5 Drag & Drop Reordering via Grip Handle (Desktop / Mouse)
        grid.addEventListener('dragstart', function (e) {
            if (!ctx.editing) {
                e.preventDefault();
                return;
            }
            var handle = e.target.closest('.gt-dash-drag-handle');
            var widgetEl = e.target.closest('[data-gt-widget]');
            if (!widgetEl || (!handle && e.target !== widgetEl)) {
                e.preventDefault();
                return;
            }
            ctx.draggedId = widgetEl.getAttribute('data-gt-widget');
            widgetEl.classList.add('is-dragging');
            if (e.dataTransfer) {
                e.dataTransfer.effectAllowed = 'move';
                try {
                    e.dataTransfer.setData('text/plain', ctx.draggedId);
                } catch (err) {}
            }
        });

        grid.addEventListener('dragover', function (e) {
            if (!ctx.editing || !ctx.draggedId) return;
            var targetWidget = e.target.closest('[data-gt-widget]');
            if (!targetWidget || targetWidget.getAttribute('data-gt-widget') === ctx.draggedId) return;
            e.preventDefault();
            if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
            targetWidget.classList.add('is-drop-target');
        });

        grid.addEventListener('dragleave', function (e) {
            var targetWidget = e.target.closest('[data-gt-widget]');
            if (targetWidget) {
                targetWidget.classList.remove('is-drop-target');
            }
        });

        grid.addEventListener('drop', function (e) {
            if (!ctx.editing || !ctx.draggedId) return;
            var targetWidget = e.target.closest('[data-gt-widget]');
            if (!targetWidget) return;
            e.preventDefault();
            targetWidget.classList.remove('is-drop-target');

            var targetId = targetWidget.getAttribute('data-gt-widget');
            if (targetId && targetId !== ctx.draggedId) {
                var rect = targetWidget.getBoundingClientRect();
                var after = (e.clientY - rect.top) > (rect.height / 2);
                reorderWidgetBefore(ctx, ctx.draggedId, targetId, after);
            }
        });

        grid.addEventListener('dragend', function () {
            ctx.draggedId = null;
            var items = grid.querySelectorAll('[data-gt-widget]');
            for (var k = 0; k < items.length; k++) {
                items[k].classList.remove('is-dragging', 'is-drop-target');
            }
        });
    }

    window.GradTrackDashboard = {
        renderChart: renderSingleChart,
        refreshCharts: function () {
            if (activeDash) renderAllVisibleCharts(activeDash);
        }
    };

    document.addEventListener('DOMContentLoaded', initDashboard);
})(window, document);

