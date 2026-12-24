<div class="page-view" id="page-ai-traffic">
  <div class="acquisition-hero">
    <div><h1>AI traffic</h1><p>The pages AI assistants read to answer people, and the visits they send you.</p></div>
    <?php if (($authUser['role'] ?? '') === 'admin'): ?>
    <button type="button" class="btn-outline" id="aiShowSetup" hidden>Setup code</button>
    <?php endif; ?>
  </div>

  <!-- Shown until the website's server reports a first AI robot -->
  <section class="revenue-empty" id="aiSetup" hidden>
    <ol class="revenue-flow" aria-label="How AI traffic is measured">
      <li class="revenue-flow-step">
        <div class="revenue-flow-art ai-art--chat" aria-hidden="true">
          <span class="ai-bubble ai-bubble--ask">Which tool should I pick?</span>
          <span class="ai-bubble ai-bubble--think"><svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9z"/><path d="M19 16v4M17 18h4"/></svg><i></i><i></i><i></i></span>
        </div>
        <strong>Someone asks an AI</strong>
        <span>ChatGPT, Claude, Perplexity and others</span>
      </li>
      <li class="revenue-flow-step">
        <div class="revenue-flow-art ai-art--page" aria-hidden="true">
          <div class="ai-page">
            <span class="ai-page-bar"><i></i><i></i><i></i></span>
            <span class="ai-page-line" style="width:70%"></span>
            <span class="ai-page-line is-read" style="width:92%"></span>
            <span class="ai-page-line" style="width:56%"></span>
          </div>
          <span class="ai-page-eye"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg></span>
        </div>
        <strong>It reads your page</strong>
        <span>your server tells Petitstats</span>
      </li>
      <li class="revenue-flow-step">
        <div class="revenue-flow-art ai-art--list" aria-hidden="true">
          <span><code>/pricing</code><b style="width:44px"></b></span>
          <span><code>/blog</code><b style="width:30px"></b></span>
          <span><code>/about</code><b style="width:15px"></b></span>
        </div>
        <strong>You see what it uses</strong>
        <span>even when nobody clicks the link</span>
      </li>
    </ol>

    <div class="revenue-empty-text">
      <h2>See when AI reads your website</h2>
      <p>AI assistants do not run the tracking script. To count the pages they read, add a small piece of code to your server.</p>
    </div>
    <div class="revenue-empty-actions">
      <?php if (($authUser['role'] ?? '') === 'admin'): ?>
      <button type="button" class="btn-primary" id="aiSetupToggle" aria-expanded="false" aria-controls="aiSetupGuide">Set up AI traffic</button>
      <?php else: ?>
      <span class="ai-setup-admin">Ask an administrator of this Petitstats to set it up.</span>
      <?php endif; ?>
      <a class="revenue-empty-link" href="<?= \Petitstats\Http\Docs::url('ai-traffic') ?>" target="_blank" rel="noopener">How it works ↗</a>
    </div>
    <?php if (($authUser['role'] ?? '') === 'admin'): ?>
    <div class="revenue-setup-guide" id="aiSetupGuide" hidden>
      <p class="ai-step" id="aiSetupQuestion">Let your AI agent do it, or choose what your website is made with</p>
      <div class="ai-choices" id="aiSetupChoices" role="group" aria-labelledby="aiSetupQuestion"></div>
      <div id="aiSetupSteps"></div>
      <p class="ai-setup-wait" id="aiSetupWait" role="status"><span class="ai-setup-dot" aria-hidden="true"></span><span>Once it is online, ask ChatGPT to read one of your pages. It shows up here within a minute.</span></p>
    </div>
    <?php endif; ?>
  </section>

  <div id="aiContent">
    <div id="aiMeasured">
      <div class="ai-filter" id="aiFilter" role="group" aria-label="Show one AI"></div>
      <div class="event-insights-strip ai-kpis" id="aiKpis" aria-live="polite"></div>
      <div class="chart-container-card full-width-chart revenue-trend-card">
        <div class="acq-section-row ai-chart-head">
          <h2 class="acq-section-title" id="aiTrendTitle">AI traffic over time</h2>
          <div class="ai-chart-controls" id="aiChartControls">
            <div class="chart-metric-toggles" role="group" aria-label="Figure shown">
              <button type="button" class="chart-toggle-btn" data-ai-metric="reads">Pages read</button>
              <button type="button" class="chart-toggle-btn" data-ai-metric="visits">Visits</button>
            </div>
            <div class="chart-metric-toggles" role="group" aria-label="Curves">
              <button type="button" class="chart-toggle-btn" data-ai-view="agents">By AI</button>
              <button type="button" class="chart-toggle-btn" data-ai-view="total">Total</button>
            </div>
          </div>
        </div>
        <div class="ai-legend" id="aiLegend"></div>
        <div class="canvas-wrapper">
          <div id="aiTrendChart" class="chart-canvas"></div>
          <div id="aiTrendTooltip" class="chart-tooltip"></div>
        </div>
      </div>
    </div>
    <div id="aiReports"></div>
    <p class="ai-impostors" id="aiImpostors" hidden></p>
  </div>
</div>
