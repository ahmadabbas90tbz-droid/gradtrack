<!-- GradTrack Reusable Table Column Customization Modal -->
<div class="modal fade gt-mc-modal" id="gtManageColumnsModal" tabindex="-1" aria-labelledby="gtManageColumnsModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content gt-mc-content border-0 shadow-lg">
            <div class="modal-header gt-mc-header border-bottom">
                <div class="d-flex align-items-start gap-2 flex-grow-1 pe-2">
                    <div class="gt-mc-icon-badge flex-shrink-0" aria-hidden="true">
                        <i class="bi bi-layout-three-columns"></i>
                    </div>
                    <div class="min-w-0">
                        <h5 class="modal-title fw-bold text-dark mb-0" id="gtManageColumnsModalTitle">Manage Columns</h5>
                        <p class="text-secondary small mb-0 mt-1" id="gtManageColumnsSubtitle">Choose which columns you want to display in this table.</p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body gt-mc-body p-3 p-sm-4">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <span class="gt-mc-table-chip" id="gtMcTableTitle">Table Columns</span>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle fw-semibold" id="gtMcVisibleSummary">0 of 0 visible</span>
                </div>

                <div class="gt-mc-options-list" id="gtMcChecklist" role="group" aria-labelledby="gtMcTableTitle"></div>

                <div class="gt-mc-note mt-3">
                    <i class="bi bi-lock-fill text-secondary me-1" aria-hidden="true"></i>
                    <span>Required columns remain locked so primary records and row actions stay accessible.</span>
                </div>
            </div>

            <div class="modal-footer gt-mc-footer border-top d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-outline-secondary btn-sm gt-mc-action-btn" id="gtMcShowAllBtn">
                        <i class="bi bi-eye me-1" aria-hidden="true"></i> Show All
                    </button>
                    <button type="button" class="btn btn-outline-secondary btn-sm gt-mc-action-btn" id="gtMcRestoreDefaultBtn">
                        <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i> Restore Default
                    </button>
                </div>
                <button type="button" class="btn btn-primary btn-sm px-4 fw-semibold" id="gtMcDoneBtn" data-bs-dismiss="modal"><i class="bi bi-check-lg me-1" aria-hidden="true"></i>Done</button>
            </div>
        </div>
    </div>
</div>

