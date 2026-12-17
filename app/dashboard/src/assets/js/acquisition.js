/**
 * Acquisition: where visitors come from, which of them pay, and what is growing.
 *
 * Every row of the reports has its visits, the visits of the previous period and
 * the money its visits brought in (AcquisitionReport), so the page answers three
 * questions before listing everything: where the paying visitors come from, which
 * pages, campaigns and sources bring more (or fewer) visitors than before, and how
 * each channel converts.
 */
const AcquisitionPage = {
  labels: {
    sources: "Sources", mediums: "Mediums", campaigns: "Campaigns", contents: "Campaign content", terms: "Campaign terms",
    channels: "Channels", landing_pages: "Landing pages", exit_pages: "Exit pages",
  },
  singular: { sources: "source", campaigns: "campaign", channels: "channel", landing_pages: "landing page" },
  data: null,
  currency: null,
  moneyTab: "sources",
  trendTab: "landing_pages",

  init() {
    const box = document.getElementById("acquisitionReports");
    box?.addEventListener("click", (e) => {
      const tab = e.target.closest("[data-acq-tab]");
      if (!tab) return;
      this[tab.dataset.acqGroup] = tab.dataset.acqTab;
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
      this.hasPrevious = range !== "all";
      this.render();
    } catch (e) {
      box.innerHTML = `<p class="settings-error">${this.esc(e.message)}</p>`;
    }
  },

  rows(key) { return (this.data?.[key] || []).filter((r) => r.name !== "(not set)" || key !== "campaigns"); },
  total(key) { return (this.data?.[key] || []).reduce((n, r) => n + (Number(r.sessions) || 0), 0); },
  revenueTotal(key) { return (this.data?.[key] || []).reduce((n, r) => n + (Number(r.revenue) || 0), 0); },

  money(value, { compact = false } = {}) {
    const amount = Number(value) || 0;
    const options = compact
      ? { maximumFractionDigits: amount >= 1000 ? 1 : 0, notation: amount >= 10000 ? "compact" : "standard" }
      : { minimumFractionDigits: amount >= 100 ? 0 : 2, maximumFractionDigits: amount >= 100 ? 0 : 2 };
    try {
      if (this.currency) return amount.toLocaleString("en-US", { style: "currency", currency: this.currency, ...options });
    } catch (e) {}
    return amount.toLocaleString("en-US", options);
  },

  pct(value, digits = 1) { return `${(Number(value) || 0).toFixed(digits)}%`; },

  /** Visits now against the previous period: { delta, ratio (null for a newcomer), label, tone }. */
  trend(row) {
    const now = Number(row.sessions) || 0;
    const before = row.previous_sessions;
    if (before === null || before === undefined) return null;
    const delta = now - before;
    if (before === 0) return { delta, ratio: null, label: now ? "New" : "–", tone: now ? "up" : "flat" };
    const ratio = delta / before;
    const tone = Math.abs(ratio) < 0.05 ? "flat" : delta > 0 ? "up" : "down";
    return { delta, ratio, label: `${delta > 0 ? "+" : ""}${Math.round(ratio * 100)}%`, tone };
  },

  trendBadge(row) {
    const t = this.trend(row);
    if (!t) return "";
    const arrow = t.tone === "up" ? "↑" : t.tone === "down" ? "↓" : "";
    const before = Number(row.previous_sessions) || 0;
    return `<span class="acq-trend is-${t.tone}" title="${before.toLocaleString()} visits in the previous period">${arrow}${t.ratio === null ? t.label : t.label.replace(/^[+-]/, "")}</span>`;
  },

  tabs(group, keys) {
    return `<div class="chart-metric-toggles acq-tabs" role="tablist">${keys.map((key) => `
      <button type="button" class="chart-toggle-btn${this[group] === key ? " active" : ""}" data-acq-group="${group}" data-acq-tab="${key}" role="tab" aria-selected="${this[group] === key}">${this.labels[key]}</button>`).join("")}</div>`;
  },

  render() {
    const box = document.getElementById("acquisitionReports");
    if (!box || !this.data) return;
    box.innerHTML = `
      ${this.insightsMarkup()}
      ${this.moneyMarkup()}
      ${this.hasPrevious ? this.trendsMarkup() : ""}
      <section class="acquisition-section">
        <div class="acquisition-section-title"><h2>Every breakdown</h2><p>Visits per value, against the previous period</p></div>
        <div class="acquisition-grid acquisition-grid--three">${this.card("channels")}${this.card("sources")}${this.card("mediums")}</div>
        <div class="acquisition-grid acquisition-grid--three">${this.card("campaigns")}${this.card("contents")}${this.card("terms")}</div>
        <div class="acquisition-grid acquisition-grid--two">${this.card("landing_pages")}${this.card("exit_pages")}</div>
      </section>`;
  },

  // ── Insights: the four things worth knowing first ─────────────────────────

  insightsMarkup() {
    const cards = [];
    const revenue = this.revenueTotal("sources");
    const visits = this.total("sources");

    // 1. Where the money comes from (or, without any order, the visits).
    const bySource = [...(this.data.sources || [])].sort((a, b) => b.revenue - a.revenue || b.sessions - a.sessions);
    const topMoney = bySource[0];
    if (topMoney && revenue > 0) {
      cards.push(this.insight("money", "Most revenue from", topMoney.name, `${this.money(topMoney.revenue)} · ${this.pct((topMoney.revenue / revenue) * 100, 0)} of revenue`, this.favicon(topMoney.name)));
    } else if (topMoney) {
      cards.push(this.insight("visits", "Most visits from", topMoney.name, `${topMoney.sessions.toLocaleString()} visits · ${this.pct((topMoney.sessions / Math.max(1, visits)) * 100, 0)} of all`, this.favicon(topMoney.name)));
    }

    // 2. The page bringing the most new visitors compared with before.
    if (this.hasPrevious) {
      const rising = this.rising("landing_pages")[0];
      if (rising) {
        const t = this.trend(rising);
        cards.push(this.insight("up", "Rising landing page", rising.name, `+${t.delta.toLocaleString()} visits${t.ratio === null ? " · new" : ` · ${t.label}`}`, "", "is-mono"));
      }
    }

    // 3. The channel whose visits pay most often.
    const converting = (this.data.channels || [])
      .filter((r) => r.sessions >= 5 && r.paying_sessions > 0)
      .sort((a, b) => b.paying_sessions / b.sessions - a.paying_sessions / a.sessions)[0];
    if (converting) {
      cards.push(this.insight("convert", "Best converting channel", converting.name, `${this.pct((converting.paying_sessions / converting.sessions) * 100)} of visits buy · ${this.money(converting.revenue / converting.sessions)} per visit`));
    }

    // 4. The campaign of the period.
    const campaign = this.rows("campaigns").filter((r) => r.sessions > 0)[0];
    if (campaign) {
      const t = this.trend(campaign);
      const extra = campaign.revenue > 0 ? ` · ${this.money(campaign.revenue)}` : t ? ` · ${t.ratio === null ? "new" : t.label}` : "";
      cards.push(this.insight("campaign", "Top campaign", campaign.name, `${campaign.sessions.toLocaleString()} visits${extra}`, "", "is-mono"));
    }

    return cards.length ? `<div class="acq-insights">${cards.join("")}</div>` : "";
  },

  insight(kind, label, value, detail, icon = "", valueClass = "") {
    const glyphs = { money: "banknote", visits: "users", up: "arrow-up-right", convert: "check-circle", campaign: "link" };
    return `
      <article class="acq-insight is-${kind}">
        <span class="acq-insight-label"><span class="acq-insight-glyph">${Icons.get(glyphs[kind] || "activity", { size: 13 })}</span>${label}</span>
        <strong class="acq-insight-value ${valueClass}" title="${this.esc(value)}">${icon}<span>${this.esc(value)}</span></strong>
        <span class="acq-insight-detail">${this.esc(detail)}</span>
      </article>`;
  },

  favicon(name) {
    const domain = /\./.test(name) ? name : { Google: "google.com", Bing: "bing.com", DuckDuckGo: "duckduckgo.com", GitHub: "github.com", X: "x.com", Reddit: "reddit.com", LinkedIn: "linkedin.com" }[name];
    return domain ? `<img src="https://www.google.com/s2/favicons?domain=${encodeURIComponent(domain)}&sz=32" alt="" loading="lazy" onerror="this.remove()">` : "";
  },

  // ── Where the money comes from ─────────────────────────────────────────────

  moneyMarkup() {
    const key = this.moneyTab;
    const hasMoney = this.revenueTotal("sources") > 0;
    const rows = this.rows(key).filter((r) => r.sessions > 0)
      .sort((a, b) => (hasMoney ? b.revenue - a.revenue : 0) || b.sessions - a.sessions)
      .slice(0, 10);
    const topVisits = Math.max(1, ...rows.map((r) => r.sessions));
    const topMoney = Math.max(1, ...rows.map((r) => r.revenue));
    const body = rows.length ? rows.map((r) => {
      const conversion = r.sessions ? (r.paying_sessions / r.sessions) * 100 : 0;
      return `
        <div class="acq-money-row">
          <span class="acq-money-name" title="${this.esc(r.name)}">${this.favicon(r.name)}<span>${this.esc(r.name)}</span></span>
          <span class="acq-money-visits">
            <span class="acq-meter is-visits"><i style="width:${Math.max(3, (r.sessions / topVisits) * 100)}%"></i></span>
            <strong>${r.sessions.toLocaleString()}</strong>${this.trendBadge(r)}
          </span>
          ${hasMoney ? `
          <span class="acq-money-rate${r.paying_sessions ? "" : " is-zero"}">${r.paying_sessions ? this.pct(conversion) : "–"}</span>
          <span class="acq-money-revenue">
            <span class="acq-meter is-money"><i style="width:${r.revenue ? Math.max(3, (r.revenue / topMoney) * 100) : 0}%"></i></span>
            <strong${r.revenue ? "" : ' class="is-zero"'}>${r.revenue ? this.money(r.revenue) : "–"}</strong>
          </span>
          <span class="acq-money-per">${r.revenue ? this.money(r.revenue / r.sessions) : "–"}</span>` : ""}
        </div>`;
    }).join("") : '<p class="acq-empty">No visit in this period</p>';
    const head = `
      <div class="acq-money-row is-head">
        <span>${this.labels[key].replace(/s$/, "")}</span><span>Visits</span>
        ${hasMoney ? "<span>Conversion</span><span>Revenue</span><span>Per visit</span>" : ""}
      </div>`;
    return `
      <section class="acquisition-section">
        <div class="acquisition-section-title acq-title-row">
          <div><h2>${hasMoney ? "Where paying visitors come from" : "Where visitors come from"}</h2>
          <p>${hasMoney ? "Revenue of the orders made during each visit, by what brought the visit" : "No order in this period: send them with petitstats.revenue() to see which sources bring money"}</p></div>
          ${this.tabs("moneyTab", ["channels", "sources", "campaigns", "landing_pages"])}
        </div>
        <div class="acq-panel acq-money${hasMoney ? "" : " is-visits-only"}">${head}${body}</div>
      </section>`;
  },

  // ── Trends: what brings more, or fewer, visitors than before ───────────────

  rising(key) {
    return this.rows(key)
      .filter((r) => r.sessions >= 2 && r.sessions - r.previous_sessions > 0)
      .sort((a, b) => (b.sessions - b.previous_sessions) - (a.sessions - a.previous_sessions));
  },

  falling(key) {
    return this.rows(key)
      .filter((r) => r.previous_sessions >= 2 && r.sessions - r.previous_sessions < 0)
      .sort((a, b) => (a.sessions - a.previous_sessions) - (b.sessions - b.previous_sessions));
  },

  trendsMarkup() {
    const key = this.trendTab;
    const list = (rows, tone) => {
      const top = Math.max(1, ...rows.map((r) => Math.max(r.sessions, r.previous_sessions)));
      return rows.length ? rows.slice(0, 6).map((r) => {
        const t = this.trend(r);
        return `
          <li class="acq-trend-row">
            <span class="acq-trend-name ${key === "landing_pages" || key === "campaigns" ? "is-mono" : ""}" title="${this.esc(r.name)}">${key === "sources" ? this.favicon(r.name) : ""}<span>${this.esc(r.name)}</span></span>
            <span class="acq-compare" title="${r.previous_sessions.toLocaleString()} before → ${r.sessions.toLocaleString()} now">
              <i class="is-before" style="width:${(r.previous_sessions / top) * 100}%"></i>
              <i class="is-now is-${tone}" style="width:${(r.sessions / top) * 100}%"></i>
            </span>
            <span class="acq-trend-figures"><strong>${t.delta > 0 ? "+" : ""}${t.delta.toLocaleString()}</strong><span class="acq-trend is-${tone}">${t.ratio === null ? "New" : `${t.delta > 0 ? "+" : ""}${Math.round(t.ratio * 100)}%`}</span></span>
          </li>`;
      }).join("") : `<li class="acq-empty">${tone === "up" ? "Nothing grew" : "Nothing dropped"} compared with the previous period</li>`;
    };
    return `
      <section class="acquisition-section">
        <div class="acquisition-section-title acq-title-row">
          <div><h2>Trending</h2><p>Visits compared with the previous period of the same length</p></div>
          ${this.tabs("trendTab", ["landing_pages", "campaigns", "sources", "channels"])}
        </div>
        <div class="acq-trends">
          <div class="acq-panel"><h3 class="acq-panel-title"><span class="acq-dot is-up"></span>Bringing more visitors</h3><ul class="acq-trend-list">${list(this.rising(key), "up")}</ul></div>
          <div class="acq-panel"><h3 class="acq-panel-title"><span class="acq-dot is-down"></span>Bringing fewer visitors</h3><ul class="acq-trend-list">${list(this.falling(key), "down")}</ul></div>
        </div>
        <p class="acq-legend"><span><i class="is-before"></i>Previous period</span><span><i class="is-now"></i>This period</span></p>
      </section>`;
  },

  // ── Every breakdown ────────────────────────────────────────────────────────

  card(key) {
    const rows = (this.data[key] || []).filter((r) => r.sessions > 0).slice(0, 8);
    const total = this.total(key);
    const top = Math.max(1, ...rows.map((r) => Number(r.sessions || 0)));
    return `
      <section class="acquisition-card acquisition-card--${key}">
        <div class="acquisition-card-head"><div><h3>${this.labels[key]}</h3></div><span class="acquisition-total">${total.toLocaleString()}<small>visits</small></span></div>
        <ul class="acquisition-list">${rows.length ? rows.map((r) => `
          <li class="acquisition-row">
            <div class="acquisition-row-main"><span class="acquisition-bar" style="--bar:${Math.max(4, Math.round((Number(r.sessions) / top) * 100))}%"></span><span class="acquisition-name" title="${this.esc(r.name)}">${this.esc(r.name)}</span></div>
            <span class="acquisition-row-figures">${this.trendBadge(r)}<strong>${Number(r.sessions).toLocaleString()}</strong></span>
          </li>`).join("") : '<li class="acquisition-empty">No data for this period</li>'}</ul>
      </section>`;
  },
};
window.AcquisitionPage = AcquisitionPage;
