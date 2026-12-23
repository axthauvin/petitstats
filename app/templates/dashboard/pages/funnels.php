<!-- Funnel analysis: simple, ordered journeys assembled from existing events and page views. -->
<div class="page-view" id="page-funnels">
    <div class="funnel-page-head">
        <div class="page-intro">
            <h1 id="analysisPageTitle">Funnels</h1>
            <p id="analysisPageDescription">Build a funnel from the page views and events you already track. Steps are counted in the order visitors complete them.</p>
        </div>
        <button class="btn-funnel-create" id="btnCreateFunnel" type="button">
            <span>+</span> Create funnel
        </button>
    </div>

    <!-- The kind of analysis, then each saved one as a shortcut to its card -->
    <div class="funnel-toolbar">
        <div class="analysis-tabs chart-metric-toggles" role="tablist" aria-label="Analysis type">
            <button class="analysis-tab chart-toggle-btn active" type="button" data-analysis-kind="funnel" role="tab">Funnels</button>
            <button class="analysis-tab chart-toggle-btn" type="button" data-analysis-kind="goal" role="tab">Goals</button>
            <button class="analysis-tab chart-toggle-btn" type="button" data-analysis-kind="journey" role="tab">Journeys</button>
        </div>
        <nav class="funnel-list-panel" aria-labelledby="analysisListTitle">
            <span class="funnel-list-heading"><span id="analysisListTitle">Your funnels</span><span id="funnelsCount" class="funnel-count">0</span></span>
            <div id="funnelsList" class="funnels-list">
                <div class="funnel-list-empty">Loading your funnels…</div>
            </div>
        </nav>
    </div>

    <div class="funnel-layout">
        <section id="funnelWorkspace" class="funnel-workspace">
            <div class="analysis-card">
                <div class="funnel-page-loader" role="status" aria-live="polite">
                    <span class="funnel-loader-ring" aria-hidden="true"></span>
                    <span>Loading funnels…</span>
                </div>
            </div>
        </section>
    </div>

    <div id="funnelBuilder" class="funnel-builder-overlay" aria-hidden="true">
        <div class="funnel-builder" role="dialog" aria-modal="true" aria-labelledby="builderTitle">
            <div class="funnel-builder-header">
                <div>
                    <h2 id="builderTitle">Create a funnel</h2>
                    <p class="funnel-builder-help">Add the actions visitors should take, in order. You can use page views or any event already recorded.</p>
                </div>
                <button id="btnCloseFunnelBuilder" class="funnel-close" type="button" aria-label="Close">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="funnel-builder-body">
                <label class="funnel-field-label" for="funnelName">Name</label>
                <input id="funnelName" class="funnel-name-input" maxlength="80" placeholder="e.g. Checkout completion">
                <div class="funnel-builder-steps-head"><span id="builderStepsLabel">Steps</span><span class="builder-pattern-help">Use <code>*</code> to group pages, e.g. <code>/blog/*</code></span></div>
                <div id="funnelBuilderSteps" class="funnel-builder-steps"></div>
                <div id="funnelDuplicateNotice" class="funnel-duplicate-notice" role="status" hidden></div>
            </div>
            <div class="funnel-builder-footer"><button id="btnCancelFunnel" type="button" class="btn-secondary-funnel">Cancel</button><button id="btnSaveFunnel" type="button" class="btn-funnel-create">Save funnel</button></div>
        </div>
    </div>
</div>
