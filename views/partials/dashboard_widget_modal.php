<!-- GradTrack Reusable Add Dashboard Widget Modal -->
<div class="modal fade gt-dash-modal" id="gtAddWidgetModal" tabindex="-1" aria-labelledby="gtAddWidgetModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content gt-dash-modal-content border-0 shadow-lg">
            <div class="modal-header gt-dash-modal-header border-bottom">
                <div class="d-flex align-items-start gap-2 flex-grow-1 pe-2">
                    <div class="gt-dash-modal-icon flex-shrink-0" aria-hidden="true">
                        <i class="bi bi-grid-3x3-gap-fill"></i>
                    </div>
                    <div class="min-w-0">
                        <h5 class="modal-title fw-bold text-dark mb-0" id="gtAddWidgetModalTitle">Add Dashboard Widget</h5>
                        <p class="text-secondary small mb-0 mt-1" id="gtAddWidgetModalSubtitle">
                            Choose authorized statistics, charts, academic monitors, or quick-action shortcuts to display on your dashboard.
                        </p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>

            <div class="modal-body gt-dash-modal-body p-3 p-sm-4">
                <div class="d-flex flex-column flex-md-row align-items-stretch align-items-md-center justify-content-between gap-2 mb-3">
                    <div class="gt-dash-cat-pills d-flex flex-wrap gap-1" id="gtAddWidgetCategories" role="tablist" aria-label="Widget categories"></div>
                    <div class="input-group input-group-sm gt-dash-modal-search">
                        <span class="input-group-text bg-white border-end-0 text-secondary">
                            <i class="bi bi-search" aria-hidden="true"></i>
                        </span>
                        <input type="search" class="form-control border-start-0" id="gtAddWidgetSearch" placeholder="Search widgets..." aria-label="Search available dashboard widgets">
                    </div>
                </div>

                <div class="gt-dash-catalog-summary d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <span class="small text-secondary fw-medium" id="gtAddWidgetCountInfo">Showing 0 widgets</span>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle fw-semibold" id="gtAddWidgetActiveCount">0 active on dashboard</span>
                </div>

                <div class="gt-dash-catalog-grid" id="gtAddWidgetCatalogGrid" role="list"></div>

                <div class="text-center py-4 d-none" id="gtAddWidgetEmptyState">
                    <i class="bi bi-inbox fs-2 text-secondary opacity-50 d-block mb-2" aria-hidden="true"></i>
                    <p class="text-secondary small mb-0">No authorized widgets match the current filter.</p>
                </div>
            </div>

            <div class="modal-footer gt-dash-modal-footer border-top d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="small text-secondary">
                    <i class="bi bi-shield-lock me-1 text-primary" aria-hidden="true"></i>
                    Only widgets permitted for your active role and academic assignments are listed.
                </span>
                <button type="button" class="btn btn-primary btn-sm px-4 fw-semibold" id="gtAddWidgetDoneBtn" data-bs-dismiss="modal"><i class="bi bi-check-lg me-1" aria-hidden="true"></i>Done</button>
            </div>
        </div>
    </div>
</div>

