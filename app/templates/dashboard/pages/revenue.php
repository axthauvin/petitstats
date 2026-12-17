<div class="page-view" id="page-revenue">
  <div class="acquisition-hero">
    <div><h1>Revenue</h1><p>How much you earn, where your buyers come from, and where they pay.</p></div>
  </div>

  <!-- Shown until the website sends an event with petitstats.revenue() -->
  <section class="revenue-empty" id="revenueSetup" hidden>
    <ol class="revenue-flow" aria-label="How revenue is measured">
      <li class="revenue-flow-step">
        <div class="revenue-flow-art revenue-flow-art--sources" aria-hidden="true">
          <span class="revenue-chip"><img src="https://www.google.com/s2/favicons?domain=google.com&amp;sz=32" alt="" width="12" height="12" loading="lazy">Google</span>
          <span class="revenue-chip"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="#f59e0b" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/></svg>Newsletter</span>
          <span class="revenue-chip"><svg width="11" height="11" viewBox="0 0 24 24" fill="#0f172a"><path d="M18.244 2.25h3.308l-7.227 8.26 8.502 11.24H16.17l-5.214-6.817L4.99 21.75H1.68l7.73-8.835L1.254 2.25H8.08l4.713 6.231zm-1.161 17.52h1.833L7.084 4.126H5.117z"/></svg>X</span>
        </div>
        <strong>A visitor arrives</strong>
        <span>from a search, a newsletter or a post</span>
      </li>
      <li class="revenue-flow-step">
        <div class="revenue-flow-art revenue-flow-art--order" aria-hidden="true">
          <div class="revenue-receipt">
            <span class="revenue-receipt-check"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span>
            <span class="revenue-receipt-text"><small>Order #1042</small><b>€49.90</b></span>
          </div>
        </div>
        <strong>They pay</strong>
        <span>your page sends the order to Petitstats</span>
      </li>
      <li class="revenue-flow-step">
        <div class="revenue-flow-art revenue-flow-art--chart" aria-hidden="true">
          <span style="height:38%"></span><span style="height:62%"></span><span style="height:30%"></span><span style="height:84%"></span><span style="height:55%"></span>
        </div>
        <strong>You see what earns</strong>
        <span>by channel, campaign, page and country</span>
      </li>
    </ol>

    <div class="revenue-empty-text">
      <h2>No revenue in this period</h2>
      <p>Send your orders to Petitstats, and this page shows how much your website earns and where the money comes from.</p>
    </div>
    <div class="revenue-empty-actions">
      <button type="button" class="btn-primary" id="revenueSetupToggle" aria-expanded="false" aria-controls="revenueSetupGuide">Set up revenue tracking</button>
      <a class="revenue-empty-link" href="<?= \Petitstats\Http\Docs::url('tracking', 'measure-revenue') ?>" target="_blank" rel="noopener">How it works ↗</a>
    </div>
    <div class="revenue-setup-guide" id="revenueSetupGuide" hidden>
      <p>Call <code>petitstats.revenue</code> when someone pays. Give it an <code>order_id</code> so that reloading the confirmation page does not count the order twice.</p>
      <pre><code>petitstats.revenue("purchase", 49.90, { currency: "EUR", order_id: "1042" });</code></pre>
    </div>
  </section>

  <div id="revenueContent">
    <div class="event-insights-strip revenue-kpis" id="revenueKpis" aria-live="polite"></div>
    <p class="revenue-note" id="revenueCurrencyNote" hidden></p>
    <div class="chart-container-card full-width-chart revenue-trend-card">
      <div class="acq-section-row">
        <h2 class="acq-section-title">Revenue over time</h2>
        <div class="chart-metric-toggles" id="revenueChartMode">
          <button type="button" class="chart-toggle-btn active" data-revenue-mode="period">Per day</button>
          <button type="button" class="chart-toggle-btn" data-revenue-mode="cumulative">Cumulative</button>
        </div>
      </div>
      <div class="canvas-wrapper">
        <div id="revenueTrendChart" class="chart-canvas"></div>
        <div id="revenueTrendTooltip" class="chart-tooltip"></div>
      </div>
    </div>
    <div id="revenueReports"></div>
    <section class="acquisition-section">
      <h2 class="acq-section-title">Latest orders</h2>
      <div class="acq-card acq-table-card revenue-latest-card">
        <table class="acq-table revenue-latest">
          <thead><tr><th>Time</th><th>Event</th><th>Order</th><th>Page</th><th>Amount</th><th class="revenue-actions-col" aria-label="Actions"></th></tr></thead>
          <tbody id="revenueLatestBody"><tr><td colspan="6" class="acq-empty">Loading orders…</td></tr></tbody>
        </table>
      </div>
    </section>
  </div>
</div>
