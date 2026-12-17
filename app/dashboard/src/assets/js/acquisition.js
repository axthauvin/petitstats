/**
 * Acquisition, kept to three plain answers:
 *  1. which pages bring more (or fewer) visitors than usual, in %;
 *  2. which pages and sources bring visitors and money;
 *  3. what each UTM campaign brought.
 * "Usual" is the previous period of the same length (AcquisitionReport's previous_sessions).
 */
const AcquisitionPage = {
  data: null,
  currency: null,
  range: "7d",
  moneyTab: "landing_pages",
  // Below these, a change is noise: 1 visit to 2 is +100% but means nothing.
  MIN_VISITS: 3,
  MIN_CHANGE: 0.1,

  init() {
    document.getElementById("acquisitionReports")?.addEventListener("click", (e) => {
      const tab = e.target.closest("[data-acq-tab]");
      if (!tab) return;
      this.moneyTab = tab.dataset.acqTab;
      this.render();
    });
  },

  esc(v) { const n = document.createElement("span"); n.textContent = v ?? ""; return n.innerHTML; },

  async load(range, siteId, customDates) {
    const box = document.getElementById("acquisitionReports");
    if (!box) return;
    try {
      const data = await Api.getAcquisition(range, siteId, customDates);
      this.data = data.reports || {};
      this.currency = data.currency || null;
      this.range = range;
      this.render();
    } catch (e) {
      box.innerHTML = `<p class="settings-error">${this.esc(e.message)}</p>`;
    }
  },

  money(value) {
    const amount = Number(value) || 0;
    const options = { minimumFractionDigits: amount >= 100 ? 0 : 2, maximumFractionDigits: amount >= 100 ? 0 : 2 };
    try {
      if (this.currency) return amount.toLocaleString("en-US", { style: "currency", currency: this.currency, ...options });
    } catch (e) {}
    return amount.toLocaleString("en-US", options);
  },

  /** What the period is compared with, said plainly. */
  usual() {
    return {
      today: "yesterday", "24h": "the day before", "7d": "the previous 7 days", "30d": "the previous 30 days",
      "90d": "the previous 90 days", "6m": "the previous 6 months", "180d": "the previous 6 months",
    }[this.range] || "the previous period";
  },

  /** Change of visits against the previous period, as a ratio, or null when it cannot be said. */
  change(row) {
    const before = row.previous_sessions;
    if (before === null || before === undefined) return null;
    if (before === 0) return row.sessions > 0 ? Infinity : null;
    return (row.sessions - before) / before;
  },

  /** "↑ 40 %", "↓ 66 %" or "New", coloured. */
  changeLabel(row) {
    const ratio = this.change(row);
    if (ratio === null) return '<span class="acq-change">–</span>';
    if (ratio === Infinity) return '<span class="acq-change is-up">New</span>';
    const pct = Math.round(Math.abs(ratio) * 100);
    if (pct === 0) return '<span class="acq-change">0 %</span>';
    return `<span class="acq-change ${ratio > 0 ? "is-up" : "is-down"}">${ratio > 0 ? "↑" : "↓"} ${pct} %</span>`;
  },

  render() {
    const box = document.getElementById("acquisitionReports");
    if (!box || !this.data) return;
    box.innerHTML = `${this.trendsMarkup()}${this.moneyMarkup()}${this.campaignsMarkup()}`;
  },

  // ── 1. Pages doing better or worse than usual ──────────────────────────────

  trendsMarkup() {
    if (this.range === "all") return "";
    const pages = (this.data.landing_pages || []).filter((r) => Math.max(r.sessions, r.previous_sessions || 0) >= this.MIN_VISITS);
    const moving = (sign) => pages
      .filter((r) => { const c = this.change(r); return c !== null && (sign > 0 ? c >= this.MIN_CHANGE : c <= -this.MIN_CHANGE); })
      .sort((a, b) => sign * ((b.sessions - b.previous_sessions) - (a.sessions - a.previous_sessions)))
      .slice(0, 5);
    const card = (rows, sign) => {
      const count = rows.length;
      const title = count
        ? `${count} page${count === 1 ? "" : "s"} got ${sign > 0 ? "more" : "fewer"} visitors than ${this.usual()}`
        : `No page got ${sign > 0 ? "more" : "fewer"} visitors than ${this.usual()}`;
      return `
        <article class="acq-card">
          <header class="acq-card-head">
            <span class="acq-card-icon ${sign > 0 ? "is-up" : "is-down"}">${Icons.get(sign > 0 ? "arrow-up" : "arrow-down", { size: 16 })}</span>
            <h3>${title}</h3>
          </header>
          ${count ? `<ul class="acq-change-list">${rows.map((r) => `
            <li>
              <span class="acq-page" title="${this.esc(r.name)}">${this.esc(r.name)}</span>
              <span class="acq-figures"><span class="acq-muted">${(r.previous_sessions || 0).toLocaleString()} → ${r.sessions.toLocaleString()}</span>${this.changeLabel(r)}</span>
            </li>`).join("")}</ul>` : ""}
        </article>`;
    };
    return `
      <section class="acquisition-section">
        <h2 class="acq-section-title">Compared with ${this.usual()}</h2>
        <div class="acq-two">${card(moving(1), 1)}${card(moving(-1), -1)}</div>
      </section>`;
  },

  // ── 2. What brings visitors and money ──────────────────────────────────────

  moneyMarkup() {
    const key = this.moneyTab;
    const hasMoney = (this.data.sources || []).some((r) => r.revenue > 0);
    const rows = (this.data[key] || [])
      .filter((r) => r.sessions > 0)
      .sort((a, b) => b.revenue - a.revenue || b.sessions - a.sessions)
      .slice(0, 10);
    const label = { landing_pages: "Page", sources: "Source", channels: "Channel" }[key];
    const tabs = ["landing_pages", "sources", "channels"].map((k) => `
      <button type="button" class="chart-toggle-btn${k === key ? " active" : ""}" data-acq-tab="${k}">${{ landing_pages: "Pages", sources: "Sources", channels: "Channels" }[k]}</button>`).join("");
    return `
      <section class="acquisition-section">
        <div class="acq-section-row">
          <h2 class="acq-section-title">What brings visitors${hasMoney ? " and money" : ""}</h2>
          <div class="chart-metric-toggles acq-tabs">${tabs}</div>
        </div>
        <div class="acq-card acq-table-card">
          <table class="acq-table">
            <thead><tr>
              <th>${label}</th><th>Visitors</th><th>vs ${this.usual().replace(/^the /, "")}</th>
              ${hasMoney ? "<th>Revenue</th><th>Per visitor</th>" : ""}
            </tr></thead>
            <tbody>${rows.length ? rows.map((r) => `
              <tr>
                <td class="acq-name${key === "landing_pages" ? " is-mono" : ""}" title="${this.esc(r.name)}">${this.esc(r.name)}</td>
                <td>${r.sessions.toLocaleString()}</td>
                <td>${this.changeLabel(r)}</td>
                ${hasMoney ? `<td class="${r.revenue ? "acq-money" : "acq-muted"}">${r.revenue ? this.money(r.revenue) : "–"}</td>
                <td class="acq-muted">${r.revenue ? this.money(r.revenue / r.sessions) : "–"}</td>` : ""}
              </tr>`).join("") : `<tr><td colspan="5" class="acq-empty">No visitor in this period</td></tr>`}
            </tbody>
          </table>
        </div>
        ${hasMoney ? "" : '<p class="acq-note">No sale recorded yet: send them with <code>petitstats.revenue()</code> to see which pages bring money.</p>'}
      </section>`;
  },

  // ── 3. UTM campaigns ───────────────────────────────────────────────────────

  campaignsMarkup() {
    const rows = (this.data.campaigns || []).filter((r) => r.name !== "(not set)" && (r.sessions > 0 || r.previous_sessions > 0));
    const hasMoney = rows.some((r) => r.revenue > 0);
    const body = rows.length
      ? `<table class="acq-table">
          <thead><tr>
            <th>Campaign</th><th>Visitors</th><th>vs ${this.usual().replace(/^the /, "")}</th><th>Buyers</th>
            ${hasMoney ? "<th>Revenue</th>" : ""}
          </tr></thead>
          <tbody>${rows.map((r) => `
            <tr>
              <td class="acq-name is-mono" title="${this.esc(r.name)}">${this.esc(r.name)}</td>
              <td>${r.sessions.toLocaleString()}</td>
              <td>${this.changeLabel(r)}</td>
              <td class="acq-muted">${r.sessions ? `${r.paying_sessions.toLocaleString()} (${Math.round((r.paying_sessions / r.sessions) * 100)} %)` : "–"}</td>
              ${hasMoney ? `<td class="${r.revenue ? "acq-money" : "acq-muted"}">${r.revenue ? this.money(r.revenue) : "–"}</td>` : ""}
            </tr>`).join("")}
          </tbody>
        </table>`
      : `<p class="acq-empty">No campaign yet. Add <code>?utm_campaign=your-name</code> to a link you share, and its visitors and sales show here.</p>`;
    return `
      <section class="acquisition-section">
        <h2 class="acq-section-title">Campaigns</h2>
        <div class="acq-card acq-table-card">${body}</div>
      </section>`;
  },
};
window.AcquisitionPage = AcquisitionPage;
