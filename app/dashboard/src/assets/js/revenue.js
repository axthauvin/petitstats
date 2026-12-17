const RevenuePage = {
  labels: { sources: "Sources", channels: "Channels", campaigns: "Campaigns", landing_pages: "Landing pages", countries: "Countries" },
  singular: { sources: "Source", channels: "Channel", campaigns: "Campaign", landing_pages: "Landing page", countries: "Country" },
  sourceTab: "sources",
  chartMode: "period",
  data: null,
  currency: null,
  requestId: 0,

  init() {
    this.chart = new PetitstatsChart("revenueTrendChart", "revenueTrendTooltip", {
      // Money comes in lumps: bars read it better than a curve between orders.
      chartType: "bar",
      activeSeries: ["revenue"],
      seriesConfig: {
        revenue: {
          key: "revenue", label: "Revenue", singular: "revenue", color: "#10b981",
          gradientStart: "rgba(16, 185, 129, 0.22)", gradientEnd: "rgba(16, 185, 129, 0.02)", lineWidth: 2.75,
          format: (value) => this.money(value),
        },
      },
    });
    document.getElementById("revenueChartMode")?.addEventListener("click", (e) => {
      const button = e.target.closest("[data-revenue-mode]");
      if (!button) return;
      this.chartMode = button.dataset.revenueMode;
      document.querySelectorAll("#revenueChartMode [data-revenue-mode]").forEach((b) => b.classList.toggle("active", b === button));
      this.renderChart();
    });
    document.getElementById("revenueReports")?.addEventListener("click", (e) => {
      const tab = e.target.closest("[data-revenue-tab]");
      if (tab) {
        this.sourceTab = tab.dataset.revenueTab;
        this.renderReports();
        return;
      }
      const customer = e.target.closest("[data-customer-session]");
      if (customer) this.openSession(customer.dataset.customerSession);
    });
    const toggle = document.getElementById("revenueSetupToggle");
    toggle?.addEventListener("click", () => {
      const open = toggle.getAttribute("aria-expanded") !== "true";
      toggle.setAttribute("aria-expanded", String(open));
      toggle.textContent = open ? "Hide the setup" : "Set up revenue tracking";
      document.getElementById("revenueSetupGuide").hidden = !open;
    });
  },

  esc(v) { const n = document.createElement("span"); n.textContent = v ?? ""; return n.innerHTML; },

  /** Amount in a currency (the website's by default), or a plain number without one. */
  money(value, currency = this.currency) {
    const options = { minimumFractionDigits: 2, maximumFractionDigits: 2 };
    try {
      if (currency) return Number(value).toLocaleString("en-US", { style: "currency", currency, ...options });
    } catch (e) {}
    return Number(value).toLocaleString("en-US", options);
  },

  async load(range, siteId, customDates) {
    this.lastLoad = [range, siteId, customDates];
    const requestId = ++this.requestId;
    const reports = document.getElementById("revenueReports");
    try {
      const data = await Api.getRevenue(range, siteId, customDates);
      if (requestId !== this.requestId) return;
      this.currency = data.currency;
      const summary = data.summary || {};
      const empty = !summary.orders && !summary.previous?.orders;
      document.getElementById("revenueSetup").hidden = !empty;
      document.getElementById("revenueContent").hidden = empty;
      if (empty) return;
      this.data = data;
      this.renderKpis(summary);
      this.renderCurrencyNote(data.other_currencies || []);
      this.renderChart();
      this.renderReports();
      this.renderLatest(data.latest || []);
    } catch (e) {
      if (requestId === this.requestId && reports) reports.innerHTML = `<p class="settings-error">${this.esc(e.message)}</p>`;
    }
  },

  renderKpis(summary) {
    const previous = summary.previous;
    const delta = (key) => window.EventsPage ? EventsPage.deltaBadge(summary[key], previous ? previous[key] : null) : "";
    const metrics = [
      { label: "Revenue", value: this.money(summary.revenue), key: "revenue" },
      { label: "Orders", value: Number(summary.orders).toLocaleString(), key: "orders" },
      { label: "Average order", value: this.money(summary.average_order), key: "average_order" },
      { label: "Conversion rate", value: `${Number(summary.conversion_rate).toLocaleString("en-US")}%`, key: "conversion_rate", title: `${summary.buyers} of ${summary.visitors} visitors bought something` },
      { label: "Revenue per visitor", value: this.money(summary.revenue_per_visitor), key: "revenue_per_visitor" },
      { label: "Customers", value: Number(summary.buyers).toLocaleString(), key: "buyers", title: "Visitors who bought something" },
    ];
    document.getElementById("revenueKpis").innerHTML = metrics.map((metric) => `
      <div class="event-insight"${metric.title ? ` title="${this.esc(metric.title)}"` : ""}>
        <span class="event-insight-label">${metric.label}</span>
        <div class="event-insight-metric"><strong class="event-insight-value">${this.esc(metric.value)}</strong>${delta(metric.key)}</div>
      </div>`).join("");
  },

  renderCurrencyNote(others) {
    const note = document.getElementById("revenueCurrencyNote");
    note.hidden = !others.length;
    note.textContent = others.length
      ? `Amounts are in ${this.currency}. Not counted: ${others.map((other) => `${other.orders.toLocaleString()} ${other.orders === 1 ? "order" : "orders"} in ${other.currency}`).join(", ")}.`
      : "";
  },

  /** Revenue per day, or added up since the start of the period. */
  renderChart() {
    const points = this.data?.timeseries || [];
    if (this.chartMode === "cumulative") {
      let total = 0;
      this.chart?.setChartType("line");
      this.chart?.setData(points.map((point) => ({ ...point, revenue: (total = Math.round((total + (Number(point.revenue) || 0)) * 100) / 100) })));
    } else {
      this.chart?.setChartType("bar");
      this.chart?.setData(points);
    }
  },

  share(value, total) {
    return total ? `${Math.round((value / total) * 100)} %` : "–";
  },

  favicon(domain) {
    return domain ? `<img class="revenue-favicon" src="https://www.google.com/s2/favicons?domain=${encodeURIComponent(domain)}&sz=32" alt="" loading="lazy" onerror="this.remove()">` : "";
  },

  /** Where buyers come from, where they paid, and who they are. */
  renderReports() {
    const box = document.getElementById("revenueReports");
    if (!box || !this.data) return;
    const breakdowns = this.data.breakdowns || {};
    const total = Number(this.data.summary?.revenue) || 0;

    const key = this.sourceTab;
    const rows = (breakdowns[key] || []).slice(0, 10);
    const tabs = Object.keys(this.labels).map((k) => `
      <button type="button" class="chart-toggle-btn${k === key ? " active" : ""}" data-revenue-tab="${k}">${this.labels[k]}</button>`).join("");
    const sources = `
      <section class="acquisition-section">
        <div class="acq-section-row">
          <h2 class="acq-section-title">Where buyers come from</h2>
          <div class="chart-metric-toggles acq-tabs">${tabs}</div>
        </div>
        <div class="acq-card acq-table-card">
          <table class="acq-table">
            <thead><tr><th>${this.singular[key]}</th><th>Revenue</th><th>Orders</th><th>Share of revenue</th></tr></thead>
            <tbody>${rows.length ? rows.map((row) => `
              <tr>
                <td class="acq-name${key === "landing_pages" || key === "campaigns" ? " is-mono" : ""}" title="${this.esc(row.name)}">${this.esc(row.name)}</td>
                <td class="acq-money">${this.money(row.revenue)}</td>
                <td>${row.orders.toLocaleString()}</td>
                <td><span class="revenue-share"><span class="revenue-share-bar"><i style="width:${total ? Math.max(2, (row.revenue / total) * 100) : 0}%"></i></span><span class="acq-muted">${this.share(row.revenue, total)}</span></span></td>
              </tr>`).join("") : '<tr><td colspan="4" class="acq-empty">No order in this period</td></tr>'}
            </tbody>
          </table>
        </div>
      </section>`;

    const stepIcon = (row) => (row.type === "none" ? "" : Icons.stepIcon(row.type === "pageview" ? "pageview" : "event", 14));
    const row = (icon) => (item) => `
      <li>
        <span class="revenue-step">${icon(item)}<span class="acq-page" title="${this.esc(item.name)}">${this.esc(item.name)}</span></span>
        <span class="acq-figures"><span class="acq-muted">${item.orders.toLocaleString()} ${item.orders === 1 ? "order" : "orders"}</span><span class="acq-money">${this.money(item.revenue)}</span></span>
      </li>`;
    const empty = '<p class="acq-empty">No order in this period</p>';
    const checkout = `
      <section class="acquisition-section">
        <h2 class="acq-section-title">Where they paid</h2>
        <div class="acq-two">
          ${AcquisitionPage.listCard("revenue-paid", "Page they paid on", breakdowns.paid_pages || [], row(() => Icons.stepIcon("pageview", 14)), { empty })}
          ${AcquisitionPage.listCard("revenue-before", "Just before paying", breakdowns.before || [], row(stepIcon), { empty })}
        </div>
      </section>`;

    const customers = this.data.customers || [];
    const customerRows = customers.slice(0, 15).map((c) => {
      const id = String(c.visitor_id || "").replace(/^vid_/, "").slice(0, 6);
      const place = [c.city, c.country].filter(Boolean).join(", ");
      const source = c.source || {};
      const last = new Date(`${String(c.last_order).replace(" ", "T")}Z`);
      return `
        <tr class="revenue-customer" data-customer-session="${this.esc(c.session_id)}" tabindex="0" title="Open this visitor">
          <td><span class="revenue-who"><span class="session-avatar-wrap revenue-avatar"><img src="${Icons.getDiceBearGlyphUrl(c.visitor_id)}" alt="" class="session-avatar-img" loading="lazy" onerror="this.onerror=null; this.src='${Icons.getIdenticonSvgDataUri(c.visitor_id, 40)}'"></span>Visitor ${this.esc(id)}</span></td>
          <td class="acq-money">${this.money(c.revenue)}</td>
          <td>${c.orders.toLocaleString()}</td>
          <td><span class="revenue-who">${source.category === "direct" || !source.name ? Icons.get("compass", { size: 14, color: "#8a93a3" }) : this.favicon(source.domain)}${this.esc(source.name || "Direct / None")}</span></td>
          <td><span class="revenue-who">${Icons.getCountryFlag(c.country_code || "UN", { size: 14 })}<span class="revenue-place">${this.esc(place || "Unknown")}</span></span></td>
          <td><span class="revenue-tech">
            <span class="session-chip">${Icons.getDeviceIcon(c.device, 13)}<span>${this.esc(c.device || "Desktop")}</span></span>
            <span class="session-chip">${Icons.getOsIcon(c.os, 14)}<span>${this.esc(c.os || "Unknown")}</span></span>
            <span class="session-chip">${Icons.getBrowserIcon(c.browser, 14)}<span>${this.esc(c.browser || "Unknown")}</span></span>
          </span></td>
          <td class="acq-muted">${isNaN(last) ? "" : `${last.toLocaleDateString("en-US", { month: "short", day: "numeric" })} · ${TimeFormat.time(last)}`}</td>
        </tr>`;
    }).join("");
    const customersSection = `
      <section class="acquisition-section">
        <h2 class="acq-section-title">Customers</h2>
        <div class="acq-card acq-table-card">
          <table class="acq-table revenue-customers">
            <thead><tr><th>Visitor</th><th>Spent</th><th>Orders</th><th>Came from</th><th>Location</th><th>Device, system, browser</th><th>Last order</th></tr></thead>
            <tbody>${customerRows || '<tr><td colspan="7" class="acq-empty">No customer in this period</td></tr>'}</tbody>
          </table>
        </div>
      </section>`;

    box.innerHTML = sources + checkout + customersSection;
  },

  renderLatest(orders) {
    const body = document.getElementById("revenueLatestBody");
    body.innerHTML = orders.length
      ? orders.map((order) => {
        const date = new Date(`${order.timestamp.replace(" ", "T")}Z`);
        const when = `${date.toLocaleDateString("en-US", { month: "short", day: "numeric" })} · ${TimeFormat.time(date)}`;
        const remove = window.PETITSTATS_ADMIN
          ? `<button type="button" class="revenue-delete-btn" data-delete-order="${order.id}" title="Delete this order" aria-label="Delete this order"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18"/><path d="M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><path d="M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6"/></svg></button>`
          : "";
        return `<tr data-session="${this.esc(order.session_id)}" title="Open this visit"><td>${this.esc(when)}</td><td>${this.esc(order.event)}</td><td>${order.order_id ? this.esc(order.order_id) : '<span class="revenue-muted">—</span>'}</td><td>${this.esc(order.path)}</td><td class="acq-money">${this.money(order.revenue)}</td><td>${remove}</td></tr>`;
      }).join("")
      : '<tr><td colspan="6" class="acq-empty">No orders in this period</td></tr>';
    body.querySelectorAll("tr[data-session]").forEach((row) => row.addEventListener("click", (event) => {
      const button = event.target.closest("[data-delete-order]");
      if (button) {
        const order = orders.find((item) => String(item.id) === button.dataset.deleteOrder);
        if (order) this.deleteOrder(order, button);
        return;
      }
      this.openSession(row.dataset.session);
    }));
  },

  /** Takes an order back (a test purchase, a refund), with its copies sent under the same order_id. */
  async deleteOrder(order, button) {
    const name = order.order_id ? `order ${order.order_id}` : "this order";
    if (!window.confirm(`Delete ${name} (${this.money(order.revenue)})? It no longer counts in the revenue; the visit it was made in stays. This cannot be undone.`)) return;
    button.disabled = true;
    try {
      await Api.deleteOrder(order.id);
      await this.load(...(this.lastLoad || []));
    } catch (e) {
      button.disabled = false;
      window.alert(`The order could not be deleted: ${e.message}`);
    }
  },

  /** Opens the visit an order was made in, on the Sessions page. */
  openSession(sessionId) {
    const url = new URL(window.location);
    url.searchParams.set("session_id", sessionId);
    url.hash = "sessions";
    window.history.pushState({}, "", url);
    window.App?.handleRoute();
  },
};
window.RevenuePage = RevenuePage;
