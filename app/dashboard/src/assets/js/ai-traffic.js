/**
 * AI traffic: the pages assistants open to answer someone, the visits they
 * send, and what crawlers collect (AiTrafficReport). Until the website's
 * server reports a first robot, the page explains how to set it up.
 */
const AiTrafficPage = {
  data: null,
  setup: null,
  setupTab: "agent",
  requestId: 0,
  WAIT_MS: 15000,

  /** What the page is narrowed to: the name of an AI and the path of a page, or nothing. */
  agent: "",
  page: "",
  metric: "reads",
  view: "agents",

  /**
   * An AI keeps its color whatever is shown beside it. The others share the
   * gray of "Other AI": past eight colors, nobody can tell the curves apart.
   */
  COLORS: {
    "Gemini": "#257de0", "Claude": "#f47230", "ChatGPT": "#00b894", "Mistral Le Chat": "#f2a600",
    "Meta AI": "#ee7fac", "Perplexity": "#008a17", "Copilot": "#6a4ce2",
  },
  OTHER: "Other AI",
  OTHER_COLOR: "#94a3b8",

  init() {
    this.chart = new PetitstatsChart("aiTrendChart", "aiTrendTooltip", {
      activeSeries: [],
      seriesConfig: {},
      sortTooltipMetrics: true,
      hideZeroTooltipMetrics: true,
      markLastPoint: false,
    });
    const page = document.getElementById("page-ai-traffic");
    page.addEventListener("click", (e) => {
      const target = (name) => e.target.closest(`[data-ai-${name}]`);
      if (target("metric")) this.showChart({ metric: target("metric").dataset.aiMetric });
      else if (target("view")) this.showChart({ view: target("view").dataset.aiView });
      else if (target("agent")) this.select({ agent: target("agent").dataset.aiAgent });
      else if (target("page")) this.select({ page: target("page").dataset.aiPage });
    });
    document.getElementById("aiSetupToggle")?.addEventListener("click", () => this.toggleGuide());
    document.getElementById("aiShowSetup")?.addEventListener("click", () => {
      const section = document.getElementById("aiSetup");
      section.hidden = !section.hidden;
      this.toggleGuide(!section.hidden);
    });
    document.getElementById("aiSetupChoices")?.addEventListener("click", (e) => {
      const tab = e.target.closest("[data-ai-setup]");
      if (!tab) return;
      this.setupTab = tab.dataset.aiSetup;
      this.renderSetup();
      document.querySelector(`[data-ai-setup="${this.setupTab}"]`)?.focus();
    });
  },

  esc(v) { const n = document.createElement("span"); n.textContent = v ?? ""; return n.innerHTML.replace(/"/g, "&quot;"); },

  async load(range, siteId, customDates) {
    this.lastLoad = [range, siteId, customDates];
    clearTimeout(this.waitTimer);
    const requestId = ++this.requestId;
    const reports = document.getElementById("aiReports");
    // The key belongs to one website.
    if (this.setup && this.setup.site_id !== siteId) {
      this.setup = null;
      this.toggleGuide(false);
    }
    // So are the AI and the page being looked at.
    if (this.loadedSite !== siteId) this.agent = this.page = "";
    this.loadedSite = siteId;
    try {
      const data = await Api.getAiTraffic(range, siteId, customDates, { agent: this.agent, page: this.page });
      if (requestId !== this.requestId) return;
      const justConnected = data.connected && this.data && !this.data.connected && this.data.siteId === siteId;
      const siteChanged = this.data?.siteId !== siteId;
      this.data = { ...data, siteId };
      const section = document.getElementById("aiSetup");
      if (!data.connected) section.hidden = false;
      else if (justConnected || siteChanged) section.hidden = true;
      document.getElementById("aiMeasured").hidden = !data.connected;
      const button = document.getElementById("aiShowSetup");
      if (button) button.hidden = !data.connected;
      const wait = document.getElementById("aiSetupWait");
      if (wait) wait.hidden = data.connected;
      if (data.connected) {
        this.renderFilter();
        this.renderKpis(data.summary);
        this.renderChart();
      }
      this.renderImpostors(data.connected ? data.summary.impostors : 0);
      this.renderReports();
      this.waitForFirstRead();
    } catch (e) {
      if (requestId === this.requestId && reports) reports.innerHTML = `<p class="settings-error">${this.esc(e.message)}</p>`;
    }
  },

  // ── Setup ──────────────────────────────────────────────────────────────────

  async toggleGuide(open = document.getElementById("aiSetupToggle")?.getAttribute("aria-expanded") !== "true") {
    const toggle = document.getElementById("aiSetupToggle");
    if (!toggle) return;
    toggle.setAttribute("aria-expanded", String(open));
    toggle.textContent = open ? "Hide the setup" : "Set up AI traffic";
    document.getElementById("aiSetupGuide").hidden = !open;
    clearTimeout(this.waitTimer);
    if (!open) return;
    const siteId = window.App?.currentSiteId;
    try {
      const setup = this.setup || (await Api.getAiSetup(siteId));
      if (siteId !== window.App?.currentSiteId) return;
      this.setup = setup;
      this.renderSetup();
      this.waitForFirstRead();
    } catch (e) {
      document.getElementById("aiSetupSteps").innerHTML = `<p class="settings-error">${this.esc(e.message)}</p>`;
    }
  },

  /** While the guide is open, looks for the first read until it arrives. */
  waitForFirstRead() {
    clearTimeout(this.waitTimer);
    const guide = document.getElementById("aiSetupGuide");
    if (!guide || guide.hidden || !this.data || this.data.connected) return;
    this.waitTimer = setTimeout(() => {
      if (window.App?.currentPage !== "ai-traffic") return;
      if (document.hidden) this.waitForFirstRead();
      else this.load(...this.lastLoad);
    }, this.WAIT_MS);
  },

  codeBlock(title, code, isText = false) {
    const icon = '<svg class="copy-icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg><svg class="check-icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="display:none"><path d="M20 6 9 17l-5-5"/></svg>';
    return `
      <div class="code-block-wrapper ai-setup-guide-code">
        <div class="code-block-header">
          <span class="code-block-title" style="text-transform:none">${this.esc(title)}</span>
          <button type="button" class="btn-copy-code" data-copy-text="${this.esc(code)}">${icon}<span class="copy-text">Copy</span></button>
        </div>
        <pre${isText ? ' class="is-text"' : ""}>${this.esc(code)}</pre>
      </div>`;
  },

  renderChoices() {
    const choice = (id, icon, name) => `
      <button type="button" class="ai-choice" data-ai-setup="${id}" aria-pressed="${id === this.setupTab}">${icon}<span>${name}</span></button>`;
    document.getElementById("aiSetupChoices").innerHTML = choice("agent", Icons.get("bot", { size: 20 }), "AI agent")
      + AiSnippets.list().map(({ id, icon, name }) =>
        choice(id, `<img src="https://cdn.jsdelivr.net/npm/simple-icons@latest/icons/${icon}.svg" alt="" width="20" height="20" onerror="this.remove()">`, name)).join("");
  },

  renderSetup() {
    const box = document.getElementById("aiSetupSteps");
    if (!box || !this.setup) return;
    this.renderChoices();
    const setup = { ...this.setup, endpoint: `${window.location.origin}/ai.php` };
    const technology = AiSnippets.list().find(({ id }) => id === this.setupTab);
    if (!technology) {
      box.innerHTML = `
        <p class="ai-step">Give this to Claude Code, Codex, Cursor or another agent</p>
        <p class="ai-step-detail">Open it in the folder of your website. It works whatever your website is made with, as long as it has a server.</p>
        ${this.codeBlock("Prompt", AiSnippets.agentPrompt(setup), true)}`;
      return;
    }
    const steps = technology.steps(setup);
    box.innerHTML = `
      <p class="ai-setup-secret">The code holds a secret key. Keep it on your server, and out of public repositories.</p>
      ${steps.map(({ title, detail, file, code }, i) => `
        <p class="ai-step">${steps.length > 1 ? `${i + 1}. ` : ""}${title}</p>
        ${detail ? `<p class="ai-step-detail">${detail}</p>` : ""}
        ${code ? this.codeBlock(file, code) : ""}`).join("")}`;
  },

  // ── Figures ────────────────────────────────────────────────────────────────

  renderKpis(summary) {
    const previous = summary.previous;
    const delta = (key) => window.EventsPage ? EventsPage.deltaBadge(summary[key], previous ? previous[key] : null) : "";
    const metrics = [
      { label: "Pages read for an answer", key: "reads", title: "Times an assistant opened one of your pages while answering someone" },
      { label: "Different pages read", key: "pages_read" },
      { label: "Visits from AI", key: "visits", title: "People who came to your website from an AI assistant" },
      { label: "Pages crawled", key: "crawled", title: "Pages collected by AI crawlers for their search index or their models" },
      // Crawlers have a name of their own, so an assistant never has any, and a page is one page.
    ].filter(({ key }) => !(this.agent && key === "crawled") && !(this.page && key === "pages_read"));
    document.getElementById("aiKpis").innerHTML = metrics.map((metric) => `
      <div class="event-insight"${metric.title ? ` title="${this.esc(metric.title)}"` : ""}>
        <span class="event-insight-label">${metric.label}</span>
        <div class="event-insight-metric"><strong class="event-insight-value">${Number(summary[metric.key]).toLocaleString()}</strong>${delta(metric.key)}</div>
      </div>`).join("");
  },

  renderImpostors(count) {
    const note = document.getElementById("aiImpostors");
    note.hidden = !count;
    note.textContent = count
      ? `${count.toLocaleString()} ${count === 1 ? "request" : "requests"} left out, sent by other programs using the name of an AI.`
      : "";
  },

  // ── One AI, one page ───────────────────────────────────────────────────────

  /** Narrows the page to an AI or a page. The one already chosen is let go. */
  select({ agent, page }) {
    if (agent !== undefined) this.agent = agent === this.agent ? "" : agent;
    if (page !== undefined) this.page = page === this.page ? "" : page;
    if (this.lastLoad) this.load(...this.lastLoad);
  },

  /** The assistants as buttons, and the page being looked at. */
  renderFilter() {
    const { assistants = [] } = this.data;
    const shown = assistants.slice(0, 8);
    // The one chosen stays, even without anything in the period.
    if (this.agent && !shown.some(({ name }) => name === this.agent)) {
      shown.push(assistants.find(({ name }) => name === this.agent) || { name: this.agent, domain: "" });
    }
    const chip = (name, content) => `<button type="button" class="ai-chip" data-ai-agent="${this.esc(name)}" aria-pressed="${this.agent === name}">${content}</button>`;
    document.getElementById("aiFilter").innerHTML = chip("", "All AI")
      + shown.map((row) => chip(row.name, `${this.favicon(row)}${this.esc(row.name)}`)).join("")
      + (this.page ? `<button type="button" class="ai-chip is-page" data-ai-page="${this.esc(this.page)}" aria-label="Show every page again"><code>${this.esc(this.page)}</code>${Icons.get("x", { size: 13 })}</button>` : "");
  },

  // ── Chart ──────────────────────────────────────────────────────────────────

  showChart(change) {
    Object.assign(this, change);
    this.renderChart();
  },

  series(key, label, color, { filled = false } = {}) {
    const alpha = (value) => PetitstatsChart.withAlpha(color, value);
    return { key, label, color, lineWidth: 2.25, gradientStart: alpha(filled ? 0.2 : 0), gradientEnd: alpha(filled ? 0.02 : 0) };
  },

  /**
   * Seven days per point past two months: an AI reads a few pages a day, and
   * daily curves hide where it is heading. The last week ends today.
   */
  isWeekly() {
    const slots = this.data.timeseries || [];
    return slots.length > 60 && Number(slots[0].interval_hours) === 24;
  },

  /** Puts the slots of a week together, counted from the last one. */
  weeks(items, merge) {
    if (!this.isWeekly()) return items;
    const weeks = [];
    for (let end = items.length; end > 0; end -= 7) weeks.unshift(merge(items.slice(Math.max(0, end - 7), end)));
    return weeks;
  },

  mergeSlots(days) {
    const week = { ...days[0], interval_hours: 168, reads: 0, visits: 0, by: {} };
    week.full_label = days.length > 1 ? `${days[0].label} – ${days[days.length - 1].label}` : days[0].full_label;
    for (const day of days) {
      week.reads += day.reads;
      week.visits += day.visits;
      for (const [name, { reads, visits }] of Object.entries(day.by)) {
        const figures = (week.by[name] ??= { reads: 0, visits: 0 });
        figures.reads += reads;
        figures.visits += visits;
      }
    }
    return week;
  },

  /** One curve per AI, the total of all of them, or the reads and visits of the one chosen. */
  renderChart() {
    if (!this.chart || !this.data?.connected) return;
    const slots = this.weeks(this.data.timeseries || [], this.mergeSlots);
    const byAgent = !this.agent && this.view === "agents";
    const series = [];
    let points = slots;
    if (byAgent) {
      const totals = {};
      points = slots.map((slot) => {
        const point = { ...slot };
        for (const [name, figures] of Object.entries(slot.by)) {
          const key = this.COLORS[name] ? name : this.OTHER;
          point[key] = (point[key] || 0) + figures[this.metric];
          totals[key] = (totals[key] || 0) + figures[this.metric];
        }
        return point;
      });
      Object.keys(totals).filter((key) => totals[key] > 0).sort((a, b) => totals[b] - totals[a]).forEach((key) => {
        series.push({ ...this.series(key, key, this.COLORS[key] || this.OTHER_COLOR), total: totals[key] });
      });
    } else {
      const sum = (key) => slots.reduce((total, slot) => total + slot[key], 0);
      series.push({ ...this.series("reads", "Pages read", "#7c5cf6", { filled: true }), total: sum("reads") });
      series.push({ ...this.series("visits", "Visits", "#06b6d4", { filled: true }), total: sum("visits") });
    }
    this.chart.seriesConfig = Object.fromEntries(series.map((one) => [one.key, one]));
    this.chart.setData(points, series.map(({ key }) => key));

    const what = this.agent || (byAgent ? (this.metric === "reads" ? "Pages read by each AI" : "Visits sent by each AI") : "AI traffic over time");
    document.getElementById("aiTrendTitle").textContent = [what, this.page, this.isWeekly() ? "per week" : ""].filter(Boolean).join(" · ");
    document.getElementById("aiChartControls").hidden = Boolean(this.agent);
    document.querySelectorAll("[data-ai-view], [data-ai-metric]").forEach((button) => {
      const isActive = button.dataset.aiView ? button.dataset.aiView === this.view : button.dataset.aiMetric === this.metric;
      button.classList.toggle("active", isActive);
      button.setAttribute("aria-pressed", String(isActive));
      // The total shows both figures.
      if (button.dataset.aiMetric) button.parentElement.hidden = !byAgent;
    });
    document.getElementById("aiLegend").innerHTML = series.length ? series.map(({ key, label, color, total }) => {
      const content = `<i style="background:${color}"></i>${this.esc(label)}<b>${total.toLocaleString()}</b>`;
      return byAgent && key !== this.OTHER ? `<button type="button" data-ai-agent="${this.esc(key)}" title="Show only ${this.esc(label)}">${content}</button>` : `<span>${content}</span>`;
    }).join("") : '<span>Nothing in this period</span>';
  },

  /** A small curve of an AI, on its own scale. */
  sparkline(trend, color) {
    const values = this.weeks(trend, (days) => days.reduce((total, count) => total + count, 0));
    if (values.length < 2) return "";
    const top = Math.max(...values, 1);
    const points = values.map((value, i) => `${(i / (values.length - 1) * 110 + 1).toFixed(1)},${(23 - value / top * 20).toFixed(1)}`);
    return `<svg class="ai-spark" width="112" height="26" viewBox="0 0 112 26" role="img" aria-label="Up to ${top.toLocaleString()} at once"><polyline points="${points.join(" ")}" fill="none" stroke="${color}" stroke-width="1.75" stroke-linejoin="round" stroke-linecap="round"/></svg>`;
  },

  favicon(row) {
    return row.domain ? `<img class="revenue-favicon" src="https://www.google.com/s2/favicons?domain=${encodeURIComponent(row.domain)}&sz=32" alt="" loading="lazy" onerror="this.remove()">` : "";
  },

  who(row) {
    const mark = row.verified === false ? '<span class="ai-unverified" title="Its address could not be checked, so some of these may be impostors">not verified</span>' : "";
    return `<span class="revenue-who">${this.favicon(row)}${this.esc(row.name)}${mark}</span>`;
  },

  table(title, head, rows, empty, className = "") {
    return `
      <section class="acquisition-section">
        <h2 class="acq-section-title">${title}</h2>
        <div class="acq-card acq-table-card">
          <table class="acq-table ${className}">
            <thead><tr>${head.map((name) => `<th>${name}</th>`).join("")}</tr></thead>
            <tbody>${rows.length ? rows.join("") : `<tr><td colspan="${head.length}" class="acq-empty">${empty}</td></tr>`}</tbody>
          </table>
        </div>
      </section>`;
  },

  renderReports() {
    const box = document.getElementById("aiReports");
    if (!box || !this.data) return;
    const { connected, assistants = [], pages = [], crawlers = [], latest = [] } = this.data;
    const number = (value) => value ? Number(value).toLocaleString() : '<span class="acq-muted">–</span>';

    // Visits need no setup: they are shown while the rest is waiting for it.
    if (!connected) {
      box.innerHTML = assistants.length
        ? this.table("Visits AI already sends you", ["Assistant", "Visits"], assistants.map((row) => `<tr><td>${this.who(row)}</td><td>${number(row.visits)}</td></tr>`), "")
        : "";
      return;
    }

    const figure = (row, key) => `<span class="ai-figure">${number(row[key])}${row.previous && (row[key] || row.previous[key]) ? EventsPage.deltaBadge(row[key], row.previous[key]) : ""}</span>`;
    const color = (row) => this.COLORS[row.name] || this.OTHER_COLOR;
    box.innerHTML = [
      this.table("Assistants", ["Assistant", "Trend", "Pages read", "Visits"], assistants.map((row) => `
        <tr class="ai-row${row.name === this.agent ? " is-chosen" : ""}" data-ai-agent="${this.esc(row.name)}">
          <td><button type="button" class="ai-pick" aria-pressed="${row.name === this.agent}">${this.who(row)}</button></td>
          <td>${this.sparkline(row.trend, color(row))}</td><td>${figure(row, "reads")}</td><td>${figure(row, "visits")}</td>
        </tr>`), "No assistant read your pages in this period", "ai-robots"),
      this.pagesTable(pages, number),
      this.table("Latest reads", ["Time", "Assistant", "Page"], latest.map((row) => {
        const date = new Date(`${row.timestamp.replace(" ", "T")}Z`);
        return `<tr><td>${date.toLocaleDateString("en-US", { month: "short", day: "numeric" })} · ${TimeFormat.time(date)}</td><td>${this.who(row)}</td><td>${this.esc(row.path)}</td></tr>`;
      }), "No page read in this period", "ai-latest"),
      this.agent ? "" : this.table("Crawlers", ["Crawler", "Trend", "Pages crawled"], crawlers.map((row) => `
        <tr><td>${this.who(row)}</td><td>${this.sparkline(row.trend, this.OTHER_COLOR)}</td><td>${figure(row, "crawled")}</td></tr>`), "No crawler in this period", "ai-robots"),
    ].join("");
  },

  /** Pages in rows, AI in columns: the darker the cell, the more this AI reads the page. */
  pagesTable(pages, number) {
    const rows = pages.slice(0, 15);
    const byReads = this.agent ? [] : this.data.assistants.filter(({ reads }) => reads > 0);
    const columns = byReads.length > 7 ? byReads.slice(0, 6) : byReads;
    const others = byReads.length > columns.length;
    const cells = rows.map(({ by, reads }) => {
      const counts = columns.map(({ name }) => by[name] || 0);
      return others ? [...counts, reads - counts.reduce((a, b) => a + b, 0)] : counts;
    });
    const top = Math.max(1, ...cells.flat());
    const cell = (count) => `<td class="ai-heat"><span${count ? ` style="background:rgba(124,92,246,${(0.08 + 0.5 * count / top).toFixed(2)})"` : ""}>${count ? count.toLocaleString() : ""}</span></td>`;
    const head = ["Page",
      ...columns.map((row) => `<span class="ai-column" title="${this.esc(row.name)}">${this.favicon(row)}<span>${this.esc(row.name)}</span></span>`),
      ...(others ? ["Others"] : []), "Pages read", "Visits"];
    return this.table(this.agent ? `Pages ${this.esc(this.agent)} relies on` : "Pages each AI relies on", head, rows.map((row, i) => `
      <tr class="ai-row${row.path === this.page ? " is-chosen" : ""}" data-ai-page="${this.esc(row.path)}">
        <td class="acq-name is-mono"><button type="button" class="ai-pick" title="${this.esc(row.path)}" aria-pressed="${row.path === this.page}">${this.esc(row.path)}</button></td>
        ${cells[i].map(cell).join("")}<td>${number(row.reads)}</td><td>${number(row.visits)}</td>
      </tr>`), "No page read in this period", "ai-pages");
  },
};
window.AiTrafficPage = AiTrafficPage;
