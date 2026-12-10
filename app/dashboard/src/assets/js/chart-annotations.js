/**
 * Notes on the Overview chart: a LinkedIn post, a newsletter, a release…
 * Each one sits on the slot it happened in, with the icon of where it was
 * published, an optional link to the post and a short text.
 */

const ChartAnnotations = {
  /** Where a note was published: its name, colour, icon and the hosts that give it away. */
  NETWORKS: {
    linkedin: {
      label: "LinkedIn", color: "#0a66c2", hosts: ["linkedin.com", "lnkd.in"],
      icon: '<path d="M16 8a6 6 0 0 1 6 6v7h-4v-7a2 2 0 0 0-2-2 2 2 0 0 0-2 2v7h-4v-7a6 6 0 0 1 6-6z"/><rect width="4" height="12" x="2" y="9"/><circle cx="4" cy="4" r="2"/>',
    },
    instagram: {
      label: "Instagram", color: "#d62976", background: "linear-gradient(45deg, #feda75 0%, #fa7e1e 25%, #d62976 50%, #962fbf 75%, #4f5bd5 100%)", hosts: ["instagram.com", "instagr.am"],
      icon: '<rect width="20" height="20" x="2" y="2" rx="5" ry="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" x2="17.51" y1="6.5" y2="6.5"/>',
    },
    x: {
      label: "X", color: "#0f172a", hosts: ["x.com", "twitter.com", "t.co"],
      icon: '<path d="M4 4l11.7 16H20L8.3 4z"/><path d="M4 20l6.8-6.8M20 4l-6.8 6.8"/>',
    },
    facebook: {
      label: "Facebook", color: "#1877f2", hosts: ["facebook.com", "fb.com", "fb.watch", "fb.me"],
      icon: '<path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/>',
    },
    youtube: {
      label: "YouTube", color: "#ff0000", hosts: ["youtube.com", "youtu.be"],
      icon: '<path d="M2.5 17a24.12 24.12 0 0 1 0-10 2 2 0 0 1 1.4-1.4 49.56 49.56 0 0 1 16.2 0A2 2 0 0 1 21.5 7a24.12 24.12 0 0 1 0 10 2 2 0 0 1-1.4 1.4 49.55 49.55 0 0 1-16.2 0A2 2 0 0 1 2.5 17"/><path d="m10 15 5-3-5-3z"/>',
    },
    tiktok: {
      label: "TikTok", color: "#111827", hosts: ["tiktok.com"],
      icon: '<path d="M9 12a4 4 0 1 0 4 4V3a5 5 0 0 0 5 5"/>',
    },
    bluesky: {
      label: "Bluesky", color: "#1185fe", hosts: ["bsky.app", "bsky.social"],
      icon: '<path d="M12 11.5C10.5 8 6.5 3.5 4 3.5c-1.5 0-2 1-2 2.5 0 2 .8 5.5 4.5 5.8-3 .6-4.2 3.2-1.6 5.4C7.8 19.6 10.3 16 12 12.5c1.7 3.5 4.2 7.1 7.1 4.7 2.6-2.2 1.4-4.8-1.6-5.4 3.7-.3 4.5-3.8 4.5-5.8 0-1.5-.5-2.5-2-2.5-2.5 0-6.5 4.5-8 8z"/>',
    },
    threads: {
      label: "Threads", color: "#111827", hosts: ["threads.net", "threads.com"],
      icon: '<circle cx="12" cy="12" r="4"/><path d="M16 8v5a3 3 0 0 0 6 0v-1a10 10 0 1 0-4 8"/>',
    },
    reddit: {
      label: "Reddit", color: "#ff4500", hosts: ["reddit.com", "redd.it"],
      icon: '<ellipse cx="12" cy="15" rx="8.5" ry="6"/><path d="M12 9l1.5-5.5 4.5 1"/><circle cx="19" cy="4.5" r="1.5"/><path d="M9 17.5c1.8 1.2 4.2 1.2 6 0"/><circle cx="9" cy="14" r=".6"/><circle cx="15" cy="14" r=".6"/>',
    },
    newsletter: {
      label: "Newsletter", color: "#f59e0b", hosts: ["substack.com", "beehiiv.com", "mailchi.mp", "buttondown.email", "buttondown.com", "kit.com", "convertkit.com"],
      icon: '<rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>',
    },
    blog: {
      label: "Blog post", color: "#10b981", hosts: ["medium.com", "dev.to", "hashnode.dev", "hashnode.com", "ghost.io", "wordpress.com"],
      icon: '<path d="M12 20h9"/><path d="M16.376 3.622a1 1 0 0 1 3.002 3.002L7.368 18.635a2 2 0 0 1-.855.506l-2.872.838a.5.5 0 0 1-.62-.62l.838-2.872a2 2 0 0 1 .506-.854z"/>',
    },
    other: {
      label: "Other", color: "#64748b", hosts: [],
      icon: '<path d="m3 11 18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/>',
    },
  },
  MAX_NOTE: 280,

  chart: null,
  siteId: null,
  notes: [],
  popover: null,
  state: null,

  isReadOnly() {
    return window.App?.isGuest === true;
  },

  /** Options for PetitstatsChart: how markers look and what clicking them does. */
  chartOptions() {
    return {
      icon: (note) => this.badge(note.network),
      bubble: (notes, item) => this.bubble(notes, item),
      onOpen: (notes, item, index, anchor) => this.openList(item, anchor),
      onAdd: this.isReadOnly() ? null : (item, index, anchor) => this.openForm({ item, anchor }),
    };
  },

  attach(chart) {
    this.chart = chart;
    document.getElementById("btnAddChartNote")?.addEventListener("click", (event) => {
      event.stopPropagation();
      this.openForm({ anchor: event.currentTarget });
    });
    document.addEventListener("mousedown", (event) => {
      if (!this.popover?.classList.contains("visible")) return;
      if (event.target.closest(".annotation-popover, .chart-annotation-marker, .chart-annotation-add, #btnAddChartNote")) return;
      this.close();
    });
    document.addEventListener("keydown", (event) => {
      if (event.key === "Escape" && this.popover?.classList.contains("visible")) this.close();
    });
  },

  /** Loads the notes of a website and shows them on the chart. */
  async load(siteId) {
    if (!this.chart || !siteId) return;
    if (siteId !== this.siteId) {
      this.siteId = siteId;
      this.notes = [];
      this.close();
      this.chart.setAnnotations([]);
    }
    try {
      const notes = await Api.getAnnotations(siteId);
      if (siteId !== this.siteId) return;
      this.notes = notes;
      this.chart.setAnnotations(notes);
    } catch (error) {
      console.error("Could not load the chart notes:", error);
    }
  },

  network(key) {
    return this.NETWORKS[key] || this.NETWORKS.other;
  },

  /** The network a link was published on, from its host name. */
  detectNetwork(url) {
    let host = "";
    try {
      host = new URL(/^https?:\/\//i.test(url) ? url : `https://${url}`).hostname.toLowerCase();
    } catch (error) {
      return null;
    }
    for (const [key, network] of Object.entries(this.NETWORKS)) {
      if (network.hosts.some((h) => host === h || host.endsWith(`.${h}`))) return key;
    }
    return null;
  },

  svg(key, size) {
    return `<svg width="${size}" height="${size}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${this.network(key).icon}</svg>`;
  },

  /** The network's icon on its colour, as on the chart. */
  badge(key, size = 22) {
    const network = this.network(key);
    return `<span class="annotation-badge" style="--badge-size:${size}px;background:${network.background || network.color}">${this.svg(key, Math.round(size * 0.55))}</span>`;
  },

  escape(value) {
    return String(value ?? "").replace(/[&<>"']/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c]);
  },

  /** Only web links are ever put in an href. */
  safeUrl(url) {
    return /^https?:\/\//i.test(url || "") ? url : "";
  },

  host(url) {
    try {
      return new URL(url).hostname.replace(/^www\./, "");
    } catch (error) {
      return "";
    }
  },

  /** When a note was published: its time, and its day too when the slot spans several. */
  time(note, item) {
    const date = new Date(note.timestamp * 1000);
    const time = TimeFormat.time(date);
    return Number(item?.interval_hours) > 24
      ? `${date.toLocaleDateString(undefined, { weekday: "short", day: "numeric", month: "short" })} · ${time}`
      : time;
  },

  bubble(notes, item) {
    const rows = notes.slice(0, 3).map((note) => {
      const network = this.network(note.network);
      const text = note.note || this.host(note.url) || network.label;
      return `<div class="chart-annotation-bubble-row">${this.badge(note.network, 16)}<span><strong>${this.escape(network.label)}</strong> ${this.escape(text)}</span></div>`;
    }).join("");
    const more = notes.length > 3 ? `<div class="chart-annotation-bubble-more">+${notes.length - 3} more</div>` : "";
    return `${rows}${more}<div class="chart-annotation-bubble-hint">Click to ${this.isReadOnly() ? "see" : "see or edit"}</div>`;
  },

  /* ── Popover ─────────────────────────────────────────────────────── */

  ensurePopover() {
    if (this.popover) return this.popover;
    this.popover = document.createElement("div");
    this.popover.className = "annotation-popover";
    this.popover.setAttribute("role", "dialog");
    this.popover.addEventListener("click", (event) => this.onPopoverClick(event));
    this.popover.addEventListener("input", (event) => this.onPopoverInput(event));
    this.popover.addEventListener("submit", (event) => {
      event.preventDefault();
      this.save();
    });
    document.querySelector("#page-overview .canvas-wrapper")?.appendChild(this.popover);
    return this.popover;
  },

  /** Notes of the slot a marker stands for. */
  slotNotes(item) {
    const start = Number(item?.timestamp);
    const end = start + (Number(item?.interval_hours) || 24) * 3600;
    return this.notes.filter((note) => note.timestamp >= start && note.timestamp < end);
  },

  openList(item, anchor) {
    const notes = this.slotNotes(item);
    if (!notes.length) return this.openForm({ item, anchor });
    this.state = { mode: "list", item, anchor };
    const readOnly = this.isReadOnly();
    const rows = notes.map((note) => {
      const network = this.network(note.network);
      const url = this.safeUrl(note.url);
      return `
        <li class="annotation-item">
          ${this.badge(note.network, 28)}
          <div class="annotation-item-body">
            <div class="annotation-item-head"><strong>${this.escape(network.label)}</strong><span>${this.escape(this.time(note, item))}</span></div>
            ${note.note ? `<p class="annotation-item-note">${this.escape(note.note)}</p>` : ""}
            ${url ? `<a class="annotation-item-link" href="${this.escape(url)}" target="_blank" rel="noopener noreferrer">${this.escape(this.host(url) || "Open link")}${Icons.get("external-link", { size: 12 })}</a>` : ""}
          </div>
          ${readOnly ? "" : `<button type="button" class="annotation-icon-btn" data-action="edit" data-id="${note.id}" aria-label="Edit this note" title="Edit">${Icons.get("pencil", { size: 14 })}</button>`}
        </li>`;
    }).join("");
    this.render(`
      ${this.header(item?.date_label || item?.full_label || item?.label || "")}
      <ul class="annotation-list">${rows}</ul>
      ${readOnly ? "" : `<button type="button" class="annotation-add-more" data-action="add">${Icons.get("plus", { size: 14 })} Add a note</button>`}
    `);
  },

  /**
   * The form to add a note (on a slot, or now) or edit one. A new note on a
   * slot starts in the middle of it, or now if that is earlier.
   */
  openForm({ item = null, anchor = null, note = null } = {}) {
    if (this.isReadOnly()) return;
    let when = new Date();
    if (note) {
      when = new Date(note.timestamp * 1000);
    } else if (item && Number.isFinite(Number(item.timestamp))) {
      const hours = Number(item.interval_hours) || 24;
      const middle = (Number(item.timestamp) + (hours <= 1 ? 0 : hours * 1800)) * 1000;
      when = new Date(Math.min(middle, Date.now()));
    }
    const network = note?.network || "linkedin";
    this.state = { mode: "form", item, anchor: anchor || this.state?.anchor, note, network, networkTouched: Boolean(note) };
    const chips = Object.entries(this.NETWORKS).map(([key, n]) => `
      <button type="button" class="annotation-network${key === network ? " active" : ""}" data-network="${key}" aria-pressed="${key === network}" aria-label="${this.escape(n.label)}" title="${this.escape(n.label)}">
        ${this.badge(key, 20)}
      </button>`).join("");
    this.render(`
      ${this.header(note ? "Edit note" : "New note")}
      <form class="annotation-form" novalidate>
        <div class="annotation-field">
          <span>Published on <strong class="annotation-network-name">${this.escape(this.network(network).label)}</strong></span>
          <div class="annotation-networks" role="group" aria-label="Where was it published?">${chips}</div>
        </div>
        <label class="annotation-field">
          <span>Link to the post</span>
          <input type="text" name="url" inputmode="url" autocomplete="off" spellcheck="false" placeholder="https://www.linkedin.com/posts/…" value="${this.escape(note?.url || "")}">
        </label>
        <label class="annotation-field">
          <span>When</span>
          <input type="datetime-local" name="when" required value="${this.localInputValue(when)}">
        </label>
        <label class="annotation-field">
          <span>Note <em class="annotation-counter">${(note?.note || "").length}/${this.MAX_NOTE}</em></span>
          <textarea name="note" rows="3" maxlength="${this.MAX_NOTE}" placeholder="What was it? e.g. Launch post for the new pricing">${this.escape(note?.note || "")}</textarea>
        </label>
        <p class="annotation-error" hidden></p>
        <div class="annotation-actions">
          ${note ? `<button type="button" class="annotation-delete" data-action="delete">Delete</button>` : ""}
          <button type="button" class="annotation-secondary" data-action="cancel">Cancel</button>
          <button type="submit" class="annotation-primary">${note ? "Save" : "Add note"}</button>
        </div>
      </form>
    `);
    // Not on touch screens, where it would pop the keyboard over the form.
    if (!matchMedia("(hover: none)").matches) this.popover.querySelector('[name="url"]')?.focus({ preventScroll: true });
  },

  header(title) {
    return `<div class="annotation-popover-header"><strong>${this.escape(title)}</strong><button type="button" class="annotation-icon-btn" data-action="close" aria-label="Close">${Icons.get("x", { size: 14 })}</button></div>`;
  },

  render(html) {
    this.chart?.hideAddButton(true);
    const popover = this.ensurePopover();
    popover.innerHTML = html;
    popover.classList.add("visible");
    this.position();
  },

  /** Above the marker or button it was opened from, kept inside the chart's width. */
  position() {
    const popover = this.popover;
    const wrapper = popover?.parentElement;
    if (!popover || !wrapper) return;
    const anchor = this.state?.anchor;
    const box = wrapper.getBoundingClientRect();
    const width = popover.offsetWidth;
    let x = box.width - width / 2;
    let y = 0;
    if (anchor?.isConnected) {
      const rect = anchor.getBoundingClientRect();
      x = rect.left + rect.width / 2 - box.left;
      y = rect.top - box.top;
    } else {
      const last = this.chart?.data?.findLastIndex((item) => !item.is_forecast) ?? -1;
      const position = last >= 0 ? this.chart.slotPosition(last) : null;
      if (position) [x, y] = [position.x, position.y];
    }
    const fromButton = anchor?.id === "btnAddChartNote";
    popover.style.left = `${Math.max(0, Math.min(x - width / 2, box.width - width))}px`;
    popover.style.top = fromButton ? `${y + anchor.offsetHeight + 8}px` : `${y - popover.offsetHeight - 14}px`;
  },

  close() {
    this.popover?.classList.remove("visible");
    this.state = null;
  },

  localInputValue(date) {
    const pad = (n) => String(n).padStart(2, "0");
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
  },

  selectNetwork(key) {
    if (!this.state) return;
    this.state.network = key;
    this.popover.querySelectorAll(".annotation-network").forEach((button) => {
      const active = button.dataset.network === key;
      button.classList.toggle("active", active);
      button.setAttribute("aria-pressed", String(active));
    });
    this.popover.querySelector(".annotation-network-name").textContent = this.network(key).label;
  },

  onPopoverInput(event) {
    const field = event.target;
    if (field.name === "url" && !this.state?.networkTouched) {
      const detected = this.detectNetwork(field.value.trim());
      if (detected) this.selectNetwork(detected);
    }
    if (field.name === "note") {
      this.popover.querySelector(".annotation-counter").textContent = `${field.value.length}/${this.MAX_NOTE}`;
    }
  },

  onPopoverClick(event) {
    const network = event.target.closest("[data-network]");
    if (network) {
      this.state.networkTouched = true;
      this.selectNetwork(network.dataset.network);
      return;
    }
    const button = event.target.closest("[data-action]");
    if (!button) return;
    const { action } = button.dataset;
    if (action === "close") this.close();
    if (action === "add") this.openForm({ item: this.state?.item, anchor: this.state?.anchor });
    if (action === "edit") {
      const note = this.notes.find((n) => n.id === Number(button.dataset.id));
      if (note) this.openForm({ item: this.state?.item, anchor: this.state?.anchor, note });
    }
    if (action === "cancel") {
      const { item, anchor, note } = this.state || {};
      if (note || (item && this.slotNotes(item).length)) this.openList(item, anchor);
      else this.close();
    }
    if (action === "delete") this.remove();
  },

  showError(message) {
    const error = this.popover.querySelector(".annotation-error");
    if (!error) return;
    error.textContent = message;
    error.hidden = !message;
  },

  async save() {
    const form = this.popover.querySelector(".annotation-form");
    if (!form || !this.state) return;
    const url = form.url.value.trim();
    const note = form.note.value.trim();
    const when = form.when.value ? new Date(form.when.value) : null;
    if (!when || Number.isNaN(when.getTime())) return this.showError("Choose when it happened.");
    if (!url && !note) return this.showError("Add a link or a short note.");
    const submit = form.querySelector('[type="submit"]');
    submit.disabled = true;
    this.showError("");
    try {
      await Api.saveAnnotation({
        id: this.state.note?.id || 0,
        occurred_at: when.toISOString().slice(0, 19).replace("T", " "),
        network: this.state.network,
        url,
        note,
      }, this.siteId);
      this.close();
      await this.load(this.siteId);
    } catch (error) {
      this.showError(error.message || "The note could not be saved.");
      submit.disabled = false;
    }
  },

  async remove() {
    const note = this.state?.note;
    if (!note || !confirm("Delete this note from the chart?")) return;
    try {
      await Api.deleteAnnotation(note.id, this.siteId);
      this.close();
      await this.load(this.siteId);
    } catch (error) {
      this.showError(error.message || "The note could not be deleted.");
    }
  },
};

window.ChartAnnotations = ChartAnnotations;
