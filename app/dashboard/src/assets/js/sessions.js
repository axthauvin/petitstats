/**
 * Petitstats Sessions Page Controller
 * Uses Lucide icons (no emojis), deterministic avatar SVGs, and real session data.
 */

const SessionsPage = {
  filters: {
    range: "7d",
    page: 1,
    limit: 25,
    search: "",
    date: "",
    // The first hour (UTC) of the filtered day to show, or null for the whole day, and how many hours from it
    hour: null,
    hourSpan: 1,
    // Visitors who did any (or all) of these events, at least `minEvents` times
    events: [],
    eventsMatch: "any",
    minEvents: 0,
  },
  // Events of the period, offered in the event filter: [{ name, count, sessions }]
  availableEvents: [],
  // Visitors per hour of the filtered day, drawn behind the hour slider
  hourly: null,
  rawSessions: [],
  searchDebounce: null,
  activeSession: null,
  eventSearch: "",
  eventOrder: "desc",
  // Page and device context sent with every event: not shown as its properties.
  CONTEXT_KEYS: new Set([
    "browser", "os", "device", "screen", "viewport", "language", "country", "country_code", "region", "city",
    "hostname", "site_id", "session_id", "path", "title", "url", "referrer", "search", "hash", "tracking_mode",
    "_ml_tracking_mode", "_ml_confirm", "_ml_revenue",
  ]),

  init() {
    this.datePicker = new PetitstatsCalendarPicker(document.getElementById("sessionDateFilter"));
    this.bindEvents();
    this.bindHourTimeline();
    // Opening a visitor adds a history entry: the browser's back button returns to the list.
    window.addEventListener("popstate", () => {
      const requestedId = new URLSearchParams(window.location.search).get("session_id");
      if (!requestedId && this.activeSession) this.showListView({ syncUrl: false });
    });
    Filters.onChange(() => {
      if (window.App?.currentPage !== "sessions") return;
      this.filters.page = 1;
      this.showListView();
      this.load();
    });
  },

  bindEvents() {
    const searchInput = document.getElementById("sessionSearch");
    if (searchInput) {
      searchInput.addEventListener("input", (e) => {
        clearTimeout(this.searchDebounce);
        this.searchDebounce = setTimeout(() => {
          this.filters.search = e.target.value.trim();
          this.filters.page = 1;
          this.load();
          this.loadSuggestions();
        }, 250);
      });
      searchInput.addEventListener("focus", () => this.loadSuggestions());
      searchInput.addEventListener("keydown", (e) => this.onSearchKeydown(e));
      document.getElementById("sessionSearchSuggestions")?.addEventListener("mousedown", (e) => {
        // mousedown, so the input keeps its focus until the choice is applied
        const option = e.target.closest("[data-suggest-dim]");
        if (!option) return;
        e.preventDefault();
        this.pickSuggestion(option);
      });
      document.addEventListener("click", (e) => {
        if (!e.target.closest("#page-sessions .search-input-wrapper")) this.hideSuggestions();
      });
    }

    const dateFilter = document.getElementById("sessionDateFilter");
    const clearDateBtn = document.getElementById("clearDateFilterBtn");
    if (dateFilter) {
      dateFilter.addEventListener("change", (e) => {
        this.filters.date = e.target.dataset.isoValue || e.target.value;
        this.filters.hour = null;
        this.filters.hourSpan = 1;
        if (clearDateBtn) {
          clearDateBtn.style.display = this.filters.date ? "inline-flex" : "none";
        }
        this.filters.page = 1;
        this.load();
      });
    }

    if (clearDateBtn) {
      clearDateBtn.addEventListener("click", () => {
        this.datePicker?.clear();
        this.filters.date = "";
        this.filters.hour = null;
        this.filters.hourSpan = 1;
        clearDateBtn.style.display = "none";
        this.filters.page = 1;
        this.load();
      });
    }

    this.bindEventFilter();

    const prevBtn = document.getElementById("sessionsPrevPage");
    if (prevBtn) {
      prevBtn.addEventListener("click", () => {
        if (this.filters.page > 1) {
          this.filters.page--;
          this.load();
        }
      });
    }

    const nextBtn = document.getElementById("sessionsNextPage");
    if (nextBtn) {
      nextBtn.addEventListener("click", () => {
        this.filters.page++;
        this.load();
      });
    }

    const backBtn = document.getElementById("btnBackToSessionsList");
    if (backBtn) {
      backBtn.addEventListener("click", () => {
        // Opened from the list: go back in history, so that "forward" reopens the visitor.
        if (window.history.state?.sessionDetail) window.history.back();
        else this.showListView();
      });
    }

    const deleteBtn = document.getElementById("btnDeleteSession");
    if (deleteBtn) {
      deleteBtn.addEventListener("click", () => this.deleteActiveSession());
    }

    const eventSearch = document.getElementById("sessionEventSearch");
    if (eventSearch) {
      eventSearch.addEventListener("input", (e) => {
        this.eventSearch = e.target.value;
        this.renderDetailView(this.activeSession);
      });
    }

    const eventOrder = document.getElementById("sessionEventOrder");
    if (eventOrder) {
      eventOrder.addEventListener("click", () => {
        this.eventOrder = this.eventOrder === "asc" ? "desc" : "asc";
        this.renderDetailView(this.activeSession);
      });
    }
  },

  /** Pages and events matching the search, each a precise filter to add. */
  async loadSuggestions() {
    const input = document.getElementById("sessionSearch");
    const box = document.getElementById("sessionSearchSuggestions");
    if (!input || !box || document.activeElement !== input) return;
    const query = input.value.trim();
    const token = (this._suggestToken = (this._suggestToken || 0) + 1);
    let data;
    try {
      data = await Api.getSessionSuggestions({
        query,
        range: this.filters.range,
        siteId: this.filters.siteId,
        customDates: this.filters.customDates,
        date: this.filters.date,
      });
    } catch (err) {
      console.error("Failed to load search suggestions:", err);
      return;
    }
    if (token !== this._suggestToken || document.activeElement !== input) return;

    const pages = (data.pages || []).filter((p) => !Filters.has("page", p.path));
    const events = (data.events || []).filter((e) => !Filters.has("event", e.name));
    const count = (n) => `${n.toLocaleString()} session${n === 1 ? "" : "s"}`;
    const option = (dim, value, label, sub, icon, sessions) => `
      <div class="search-suggestion" role="option" aria-selected="false" data-suggest-dim="${dim}" data-suggest-value="${this.escapeHtml(value)}" data-suggest-label="${this.escapeHtml(label)}">
        <span class="search-suggestion-icon">${Icons.get(icon, { size: 13 })}</span>
        <span class="search-suggestion-text">
          <span class="search-suggestion-label">${this.highlight(label, query)}</span>
          ${sub ? `<span class="search-suggestion-sub">${this.highlight(sub, query)}</span>` : ""}
        </span>
        <span class="search-suggestion-count">${count(sessions)}</span>
      </div>`;
    const section = (title, rows) =>
      rows.length ? `<div class="search-suggestions-title">${title}</div>${rows.join("")}` : "";

    const html =
      section(
        query ? "Pages" : "Top pages",
        pages.map((p) => option("page", p.path, p.path, p.title && p.title !== p.path ? p.title : "", "file-text", p.sessions)),
      ) +
      section(
        query ? "Events" : "Top events",
        events.map((e) => option("event", e.name, e.name, "", "zap", e.sessions)),
      );

    if (!html) {
      this.hideSuggestions();
      return;
    }
    box.innerHTML = `${html}<div class="search-suggestions-hint">Pick one to see only the visitors who viewed that page or triggered that event</div>`;
    box.hidden = false;
    input.setAttribute("aria-expanded", "true");
  },

  hideSuggestions() {
    const box = document.getElementById("sessionSearchSuggestions");
    if (box && !box.hidden) {
      box.hidden = true;
      box.innerHTML = "";
    }
    document.getElementById("sessionSearch")?.setAttribute("aria-expanded", "false");
  },

  onSearchKeydown(e) {
    const box = document.getElementById("sessionSearchSuggestions");
    const options = box && !box.hidden ? [...box.querySelectorAll("[data-suggest-dim]")] : [];
    if (e.key === "Escape") {
      this.hideSuggestions();
      return;
    }
    if (!options.length) return;
    const current = options.findIndex((o) => o.getAttribute("aria-selected") === "true");
    if (e.key === "ArrowDown" || e.key === "ArrowUp") {
      e.preventDefault();
      const next =
        e.key === "ArrowDown" ? (current + 1) % options.length : (current <= 0 ? options.length : current) - 1;
      options.forEach((o, i) => o.setAttribute("aria-selected", String(i === next)));
      options[next].scrollIntoView({ block: "nearest" });
    } else if (e.key === "Enter" && current >= 0) {
      e.preventDefault();
      this.pickSuggestion(options[current]);
    }
  },

  /** Turns the picked page or event into a filter, which replaces the text search. */
  pickSuggestion(option) {
    const { suggestDim: dim, suggestValue: value, suggestLabel: label } = option.dataset;
    const input = document.getElementById("sessionSearch");
    clearTimeout(this.searchDebounce);
    if (input) input.value = "";
    this.filters.search = "";
    this.filters.page = 1;
    this.hideSuggestions();
    // Filters.onChange reloads the list
    Filters.add(dim, value, { label });
  },

  highlight(text, query) {
    const safe = this.escapeHtml(text);
    if (!query) return safe;
    const index = String(text).toLocaleLowerCase().indexOf(query.toLocaleLowerCase());
    if (index < 0) return safe;
    const t = String(text);
    return `${this.escapeHtml(t.slice(0, index))}<mark>${this.escapeHtml(t.slice(index, index + query.length))}</mark>${this.escapeHtml(t.slice(index + query.length))}`;
  },

  filterByDay(dayKey) {
    const dateInput = document.getElementById("sessionDateFilter");
    const clearBtn = document.getElementById("clearDateFilterBtn");
    if (dateInput) this.datePicker?.setValue(dayKey);
    if (clearBtn) {
      clearBtn.style.display = "inline-flex";
    }
    this.filters.date = dayKey;
    this.filters.hour = null;
    this.filters.hourSpan = 1;
    this.filters.page = 1;
    this.load();
  },

  /**
   * Filters on the slot of a chart point, before opening the page: its day,
   * and its hour on an hourly chart.
   */
  showSlot(item, { eventName = "all" } = {}) {
    const timestamp = Number(item?.timestamp);
    if (!Number.isFinite(timestamp)) return false;
    const start = new Date(timestamp * 1000);
    const day = start.toISOString().slice(0, 10);
    this.filters.date = day;
    this.filters.hour = Number(item?.interval_hours) <= 1 ? start.getUTCHours() : null;
    this.filters.hourSpan = 1;
    this.setEvents(eventName && eventName !== "all" ? [eventName] : [], { silent: true });
    this.filters.page = 1;
    this.hourly = null;
    this.datePicker?.setValue(day);
    const clearButton = document.getElementById("clearDateFilterBtn");
    if (clearButton) clearButton.style.display = "inline-flex";
    return true;
  },

  // ── Hour slider ──────────────────────────────────────────────────────────

  bindHourTimeline() {
    const timeline = document.getElementById("sessionsHourTimeline");
    const track = document.getElementById("hourTimelineTrack");
    if (!timeline || !track) return;

    timeline.addEventListener("click", (e) => {
      const step = e.target.closest("[data-hour-step]");
      if (step) this.stepHour(Number(step.dataset.hourStep));
      if (e.target.closest("#hourTimelineAll")) this.setHour(null);
    });

    // On the day's graph: dragging across it picks the hours under the pointer, dragging the
    // window moves it, dragging one of its edges stretches it. The list follows, hour by hour.
    const hourAt = (e) => {
      const rect = track.getBoundingClientRect();
      return Math.max(0, Math.min(23, Math.floor(((e.clientX - rect.left) / rect.width) * 24)));
    };
    let drag = null;
    track.addEventListener("pointerdown", (e) => {
      if (e.button !== 0) return;
      e.preventDefault();
      track.focus({ preventScroll: true });
      track.setPointerCapture(e.pointerId);
      const h = hourAt(e);
      const { hour, hourSpan } = this.filters;
      const edge = e.target.closest("[data-edge]")?.dataset.edge;
      const end = hour === null ? h : hour + hourSpan - 1;
      if (edge && hour !== null) drag = { mode: edge, start: hour, end };
      else if (hour !== null && h >= hour && h <= end) drag = { mode: "move", offset: h - hour, span: hourSpan };
      else {
        drag = { mode: "select", anchor: h };
        this.setHour(h, { span: 1, delay: 0 });
      }
      track.classList.add("is-dragging");
    });
    track.addEventListener("pointermove", (e) => {
      if (!drag) return;
      const h = hourAt(e);
      if (drag.mode === "select") this.setHour(Math.min(drag.anchor, h), { span: Math.abs(h - drag.anchor) + 1 });
      else if (drag.mode === "move") this.setHour(Math.max(0, Math.min(24 - drag.span, h - drag.offset)), { span: drag.span });
      else if (drag.mode === "start") this.setHour(Math.min(h, drag.end), { span: drag.end - Math.min(h, drag.end) + 1 });
      else if (drag.mode === "end") this.setHour(drag.start, { span: Math.max(h, drag.start) - drag.start + 1 });
    });
    const drop = () => {
      drag = null;
      track.classList.remove("is-dragging");
    };
    track.addEventListener("pointerup", drop);
    track.addEventListener("pointercancel", drop);

    track.addEventListener("keydown", (e) => {
      const keys = { ArrowLeft: -1, ArrowDown: -1, ArrowRight: 1, ArrowUp: 1 };
      if (keys[e.key] && e.shiftKey && this.filters.hour !== null) {
        // Shift + arrows: one hour more or less in the window.
        this.setHour(this.filters.hour, { span: this.filters.hourSpan + keys[e.key] });
      } else if (keys[e.key]) this.stepHour(keys[e.key]);
      else if (e.key === "Home") this.setHour(0);
      else if (e.key === "End") this.setHour(24 - this.filters.hourSpan);
      else if (e.key === "Escape" && this.filters.hour !== null) this.setHour(null);
      else return;
      e.preventDefault();
    });
  },

  /**
   * Picks the first hour of the filtered day to show (null for the whole day) and how many
   * hours from it (the current number by default), and reloads the list shortly after.
   */
  setHour(hour, { span = this.filters.hourSpan, delay = 120 } = {}) {
    if (!this.filters.date) return;
    const next = Number.isInteger(hour) ? Math.max(0, Math.min(23, hour)) : null;
    const nextSpan = next === null ? 1 : Math.max(1, Math.min(24 - next, span));
    const changed = next !== this.filters.hour || nextSpan !== this.filters.hourSpan;
    this.filters.hour = next;
    this.filters.hourSpan = nextSpan;
    this.renderHourTimeline();
    if (changed) this.hourChanged = true;
    this.scheduleHourLoad(delay);
  },

  scheduleHourLoad(delay) {
    clearTimeout(this.hourLoadTimer);
    if (!this.hourChanged) return;
    this.hourLoadTimer = setTimeout(() => {
      this.hourChanged = false;
      this.filters.page = 1;
      this.load(undefined, undefined, undefined, { quiet: true });
    }, delay);
  },

  /** The window moved by its own length, back or forward, across midnight into the previous or next day. */
  stepHour(delta) {
    if (!this.filters.date) return;
    const span = this.filters.hourSpan;
    if (this.filters.hour === null) {
      this.setHour(delta > 0 ? 0 : 24 - span);
      return;
    }
    const hour = this.filters.hour + delta * span;
    if (hour >= 0 && hour + span <= 24) {
      this.setHour(hour);
      return;
    }
    // Not a whole window left in the day: up to its edge, then over to the next day.
    if (delta > 0 && this.filters.hour + span < 24) {
      this.setHour(24 - span);
      return;
    }
    if (delta < 0 && this.filters.hour > 0) {
      this.setHour(0);
      return;
    }
    const target = new Date(`${this.filters.date}T00:00:00Z`);
    target.setUTCDate(target.getUTCDate() + (delta > 0 ? 1 : -1));
    if (target.getTime() > Date.now()) return;
    const day = target.toISOString().slice(0, 10);
    clearTimeout(this.hourLoadTimer);
    this.hourChanged = false;
    this.filters.date = day;
    this.filters.hour = delta > 0 ? 0 : 24 - span;
    this.filters.page = 1;
    this.hourly = null;
    this.datePicker?.setValue(day);
    this.renderHourTimeline();
    this.load(undefined, undefined, undefined, { quiet: true });
  },

  /**
   * A smooth SVG path through the points that never overshoots them (monotone
   * cubic), like the Overview chart: a curve between two counts stays between them.
   */
  smoothPath(points) {
    const n = points.length;
    const slopes = [];
    for (let i = 0; i < n - 1; i++) {
      slopes.push((points[i + 1][1] - points[i][1]) / (points[i + 1][0] - points[i][0]));
    }
    const tangents = points.map((_, i) => {
      if (i === 0) return slopes[0];
      if (i === n - 1) return slopes[n - 2];
      return slopes[i - 1] * slopes[i] <= 0 ? 0 : (slopes[i - 1] + slopes[i]) / 2;
    });
    for (let i = 0; i < n - 1; i++) {
      if (slopes[i] === 0) {
        tangents[i] = 0;
        tangents[i + 1] = 0;
        continue;
      }
      const a = tangents[i] / slopes[i];
      const b = tangents[i + 1] / slopes[i];
      const h = a * a + b * b;
      if (h > 9) {
        const t = 3 / Math.sqrt(h);
        tangents[i] = t * a * slopes[i];
        tangents[i + 1] = t * b * slopes[i];
      }
    }
    const f = (v) => v.toFixed(2);
    let d = `M${f(points[0][0])},${f(points[0][1])}`;
    for (let i = 0; i < n - 1; i++) {
      const [x0, y0] = points[i];
      const [x1, y1] = points[i + 1];
      const dx = (x1 - x0) / 3;
      d += ` C${f(x0 + dx)},${f(y0 + tangents[i] * dx)} ${f(x1 - dx)},${f(y1 - tangents[i + 1] * dx)} ${f(x1)},${f(y1)}`;
    }
    return d;
  },

  /** Start of an hour of the filtered day, as a Date. */
  hourStart(hour) {
    return new Date(Date.parse(`${this.filters.date}T00:00:00Z`) + hour * 3600 * 1000);
  },

  /** The day's graph in transparency, with the chosen hour drawn through a window over it. */
  renderHourTimeline() {
    const timeline = document.getElementById("sessionsHourTimeline");
    if (!timeline) return;
    const day = this.filters.date;
    if (!day) {
      timeline.hidden = true;
      return;
    }
    timeline.hidden = false;
    const hour = this.filters.hour;
    const span = this.filters.hourSpan || 1;
    const hourly = Array.isArray(this.hourly) && this.hourly.length === 24 ? this.hourly : null;
    timeline.classList.toggle("is-whole-day", hour === null);
    timeline.classList.toggle("is-loading", !hourly);

    // Graph: the Visitors curve of the Overview, one point in the middle of each hour.
    const graph = document.getElementById("hourTimelineGraph");
    if (graph) {
      const values = hourly || new Array(24).fill(0);
      const max = Math.max(1, ...values);
      const points = [[0, values[0]], ...values.map((v, h) => [h * 10 + 5, v]), [240, values[23]]]
        .map(([x, v]) => [x, 56 - 3 - (v / max) * 47]);
      const line = this.smoothPath(points);
      const area = `${line} L240,56 L0,56 Z`;
      const clip = hour === null ? "" : `<clipPath id="hourTimelineClip"><rect x="${hour * 10}" y="0" width="${span * 10}" height="56"></rect></clipPath>`;
      const curve = (extra = "") => `
        <path class="hour-timeline-area${extra}" d="${area}" fill="url(#hourTimelineGradient)"></path>
        <path class="hour-timeline-line${extra}" d="${line}" vector-effect="non-scaling-stroke"></path>`;
      graph.innerHTML = `
        <defs>
          <linearGradient id="hourTimelineGradient" x1="0" y1="0" x2="0" y2="1">
            <stop offset="0" stop-color="rgb(196, 181, 253)" stop-opacity="0.42"></stop>
            <stop offset="0.7" stop-color="rgb(221, 214, 254)" stop-opacity="0.05"></stop>
            <stop offset="1" stop-color="#ffffff" stop-opacity="0"></stop>
          </linearGradient>
          ${clip}
        </defs>
        ${curve()}
        ${hour === null ? "" : `<g clip-path="url(#hourTimelineClip)">${curve(" is-selected")}</g>`}`;
    }

    const win = document.getElementById("hourTimelineWindow");
    if (win) {
      win.hidden = hour === null;
      if (hour !== null) {
        win.style.left = `${(hour / 24) * 100}%`;
        win.style.width = `${(span / 24) * 100}%`;
      }
    }

    // Axis: local hours that fall on a multiple of 6, where the browser's time zone allows.
    const axis = document.getElementById("hourTimelineAxis");
    if (axis) {
      let ticks = [];
      for (let h = 0; h <= 24; h++) {
        const local = this.hourStart(h);
        if (local.getMinutes() === 0 && local.getHours() % 6 === 0) ticks.push(h);
      }
      if (ticks.length < 3) ticks = [0, 6, 12, 18, 24];
      axis.innerHTML = ticks
        .map((h) => `<span style="left:${(h / 24) * 100}%;transform:translateX(${h === 0 ? 0 : h === 24 ? -100 : -50}%)">${this.escapeHtml(TimeFormat.hour(this.hourStart(h)))}</span>`)
        .join("");
    }

    const label = document.getElementById("hourTimelineLabel");
    const track = document.getElementById("hourTimelineTrack");
    const count = (n) => `${n.toLocaleString()} visitor${n === 1 ? "" : "s"}`;
    if (hour === null) {
      const total = hourly ? `<span class="hour-timeline-count">Drag across the graph to pick one hour or more</span>` : "";
      if (label) label.innerHTML = `<strong>Whole day</strong>${total}`;
      track?.setAttribute("aria-valuetext", "Whole day");
      track?.removeAttribute("aria-valuenow");
    } else {
      const range = `${TimeFormat.hour(this.hourStart(hour))} – ${TimeFormat.hour(this.hourStart(hour + span))}`;
      // A visitor active in two of the hours counts in both: the list gives the exact number.
      const visitors = hourly && span === 1 ? `<span class="hour-timeline-count">${count(hourly[hour])}</span>` : `<span class="hour-timeline-count">${span} hours</span>`;
      if (label) label.innerHTML = `<strong>${this.escapeHtml(range)}</strong>${visitors}`;
      track?.setAttribute("aria-valuenow", String(hour));
      track?.setAttribute("aria-valuetext", range);
    }

    const allButton = document.getElementById("hourTimelineAll");
    if (allButton) allButton.disabled = hour === null;
    const next = timeline.querySelector('[data-hour-step="1"]');
    if (next) next.disabled = hour !== null && this.hourStart(hour + span).getTime() > Date.now();
    timeline.querySelectorAll("[data-hour-step]").forEach((button) => {
      const back = button.dataset.hourStep === "-1";
      button.setAttribute("aria-label", `${back ? "Previous" : "Next"} ${span === 1 ? "hour" : `${span} hours`}`);
    });
  },

  filterByEvent(eventName) {
    this.setEvents(eventName && eventName !== "all" ? [eventName] : []);
  },

  // ── Event filter ─────────────────────────────────────────────────────────

  bindEventFilter() {
    const box = document.getElementById("sessionEventFilter");
    const trigger = document.getElementById("sessionEventFilterBtn");
    const popover = document.getElementById("sessionEventFilterPopover");
    const list = document.getElementById("sessionEventFilterList");
    const search = document.getElementById("sessionEventFilterSearch");
    const min = document.getElementById("sessionMinEvents");
    if (!box || !trigger || !popover || !list) return;

    trigger.addEventListener("click", () => this.toggleEventFilter(popover.hidden));
    document.getElementById("sessionEventFilterClear")?.addEventListener("click", () => {
      this.filters.minEvents = 0;
      this.filters.eventsMatch = "any";
      this.setEvents([]);
    });
    document.addEventListener("mousedown", (e) => {
      if (!popover.hidden && !box.contains(e.target)) this.toggleEventFilter(false);
    });
    box.addEventListener("keydown", (e) => {
      if (e.key === "Escape" && !popover.hidden) {
        this.toggleEventFilter(false);
        trigger.focus();
      }
    });
    list.addEventListener("click", (e) => {
      const option = e.target.closest("[data-event-name]");
      if (option) this.toggleEvent(option.dataset.eventName);
    });
    list.addEventListener("keydown", (e) => {
      const option = e.target.closest("[data-event-name]");
      if (option && (e.key === "Enter" || e.key === " ")) {
        e.preventDefault();
        this.toggleEvent(option.dataset.eventName);
      }
    });
    search?.addEventListener("input", () => this.renderEventFilter());
    document.getElementById("sessionEventMatch")?.addEventListener("click", (e) => {
      const button = e.target.closest("[data-match]");
      if (!button || button.dataset.match === this.filters.eventsMatch) return;
      this.filters.eventsMatch = button.dataset.match;
      this.renderEventFilter();
      if (this.filters.events.length > 1) this.scheduleEventFilterLoad();
    });
    popover.querySelectorAll("[data-min-step]").forEach((button) => {
      button.addEventListener("click", () => this.setMinEvents(this.filters.minEvents + Number(button.dataset.minStep)));
    });
    min?.addEventListener("input", () => this.setMinEvents(min.value, { keepInput: true }));
    this.renderEventFilter();
  },

  toggleEventFilter(open) {
    const popover = document.getElementById("sessionEventFilterPopover");
    const trigger = document.getElementById("sessionEventFilterBtn");
    if (!popover) return;
    popover.hidden = !open;
    trigger?.setAttribute("aria-expanded", String(open));
    if (open) {
      // The chosen events come first, in the order they had on opening: rows do not move while picking.
      this.pinnedEvents = [...this.filters.events];
      const search = document.getElementById("sessionEventFilterSearch");
      if (search) search.value = "";
      this.renderEventFilter();
      search?.focus();
    }
  },

  toggleEvent(name) {
    const events = this.filters.events.includes(name)
      ? this.filters.events.filter((event) => event !== name)
      : [...this.filters.events, name];
    this.setEvents(events, { debounce: true });
  },

  /** Picks the events to filter on, then reloads the list (after a pause while picking several). */
  setEvents(events, { silent = false, debounce = false } = {}) {
    this.filters.events = [...new Set(events)];
    this.filters.page = 1;
    this.renderEventFilter();
    if (silent) return;
    if (debounce) this.scheduleEventFilterLoad();
    else this.load();
  },

  setMinEvents(value, { keepInput = false } = {}) {
    const next = Math.max(0, Math.min(10000, Math.round(Number(value)) || 0));
    if (next === this.filters.minEvents && !keepInput) return;
    this.filters.minEvents = next;
    this.filters.page = 1;
    this.renderEventFilter({ keepInput });
    this.scheduleEventFilterLoad();
  },

  scheduleEventFilterLoad() {
    clearTimeout(this.eventFilterTimer);
    this.eventFilterTimer = setTimeout(() => this.load(), 280);
  },

  /** The filter's key (what is filtered) and its list of events, with the chosen ones ticked. */
  renderEventFilter({ keepInput = false } = {}) {
    const { events, eventsMatch, minEvents } = this.filters;
    const active = events.length > 0 || minEvents > 0;
    document.getElementById("sessionEventFilter")?.classList.toggle("is-active", active);
    const clear = document.getElementById("sessionEventFilterClear");
    if (clear) clear.hidden = !active;

    const joiner = eventsMatch === "all" ? " + " : " or ";
    let label = events.length === 0 ? "All events" : events.length <= 2 ? events.join(joiner) : `${events.length} events (${eventsMatch === "all" ? "all" : "any"})`;
    if (minEvents > 0) label = events.length ? `${label} · ${minEvents}+ times` : `${minEvents}+ events`;
    const labelEl = document.getElementById("sessionEventFilterLabel");
    if (labelEl) labelEl.textContent = label;
    document.getElementById("sessionEventFilterBtn")?.setAttribute("title", active ? `Visitors who did ${label}` : "Filter visitors by the events they did");

    document.querySelectorAll("#sessionEventMatch [data-match]").forEach((button) => {
      button.classList.toggle("active", button.dataset.match === eventsMatch);
    });
    document.getElementById("sessionEventMatch")?.classList.toggle("is-disabled", events.length < 2);
    const min = document.getElementById("sessionMinEvents");
    if (min && !keepInput) min.value = String(minEvents);
    const unit = document.getElementById("sessionMinEventsUnit");
    if (unit) unit.textContent = events.length ? `time${minEvents === 1 ? "" : "s"} in all` : `event${minEvents === 1 ? "" : "s"}`;

    const list = document.getElementById("sessionEventFilterList");
    if (!list) return;
    const query = (document.getElementById("sessionEventFilterSearch")?.value || "").trim().toLocaleLowerCase();
    // The chosen events stay listed even when the period has none of them.
    const known = new Map(this.availableEvents.map((event) => [event.name, event]));
    events.forEach((name) => { if (!known.has(name)) known.set(name, { name, sessions: 0, count: 0 }); });
    const rows = [...known.values()]
      .filter((event) => !query || event.name.toLocaleLowerCase().includes(query))
      .sort((a, b) => {
        const pinned = this.pinnedEvents || events;
        return Number(pinned.includes(b.name)) - Number(pinned.includes(a.name)) || (b.sessions || 0) - (a.sessions || 0);
      });
    const check = Icons.get("check", { size: 12 });
    list.innerHTML = rows.length
      ? rows.map((event) => {
          const visitors = Number(event.sessions) || 0;
          return `
            <li class="event-filter-option" role="option" tabindex="0" aria-selected="${events.includes(event.name)}" data-event-name="${this.escapeHtml(event.name)}">
              <span class="event-filter-check">${check}</span>
              <span class="event-filter-name">${this.highlight(event.name, query)}</span>
              <span class="event-filter-meta" title="${(Number(event.count) || 0).toLocaleString()} times">${visitors.toLocaleString()} visit${visitors === 1 ? "" : "s"}</span>
            </li>`;
        }).join("")
      : `<li class="event-filter-empty">${query ? "No event matches this search" : "No custom event in this period"}</li>`;
  },

  /** Loads the list; `quiet` keeps the page usable meanwhile, for the hour slider. */
  async load(range, siteId, customDates, { quiet = false } = {}) {
    if (range) this.filters.range = range;
    if (customDates !== undefined) this.filters.customDates = customDates;
    const activeSite =
      siteId || window.App?.currentSiteId || this.filters.siteId || "";
    if (activeSite) this.filters.siteId = activeSite;
    Filters.useSite(activeSite);
    Filters.renderBar(document.getElementById("sessionsFilterBar"));

    // Only the latest request is shown, as the slider sends one per hour it crosses.
    const token = (this.loadToken = (this.loadToken || 0) + 1);
    const list = document.getElementById("sessionsListContainer");
    try {
      if (quiet) list?.classList.add("is-updating");
      else if (window.App && typeof window.App.setLoading === "function") {
        window.App.setLoading(true, "Loading user sessions...");
      }

      const data = await Api.getSessions(this.filters);
      if (token !== this.loadToken) return;
      this.rawSessions = data.sessions || [];
      this.hourly = Array.isArray(data.hourly) ? data.hourly : null;
      this.renderHourTimeline();
      if (data.available_events) {
        this.availableEvents = data.available_events;
        this.renderEventFilter();
      }
      this.renderSessions(this.rawSessions, data.total);
      this.renderPagination(data);
      this.restoreSelectedSession(activeSite);
    } catch (err) {
      if (token !== this.loadToken) return;
      window.App?.displayNoDataMessage(siteId);
      console.error("Error loading sessions:", err);
    } finally {
      if (token === this.loadToken) list?.classList.remove("is-updating");
      if (!quiet && window.App && typeof window.App.setLoading === "function") {
        window.App.setLoading(false);
      }
    }
  },

  extractDayKey(timestamp) {
    if (!timestamp) return "";
    try {
      const clean = String(timestamp).trim();
      const match = clean.match(/^(\d{4}-\d{2}-\d{2})/);
      return match ? match[1] : clean.substring(0, 10);
    } catch (e) {
      return String(timestamp).substring(0, 10);
    }
  },

  formatDayLabel(dayKey) {
    if (!dayKey) return "";
    try {
      const parts = dayKey.split("-");
      if (parts.length < 3) return dayKey;
      const d = new Date(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10));
      const now = new Date();
      const todayKey = `${now.getFullYear()}-${String(now.getMonth() + 1).padStart(2, "0")}-${String(now.getDate()).padStart(2, "0")}`;

      const yesterday = new Date(now);
      yesterday.setDate(yesterday.getDate() - 1);
      const yesterdayKey = `${yesterday.getFullYear()}-${String(yesterday.getMonth() + 1).padStart(2, "0")}-${String(yesterday.getDate()).padStart(2, "0")}`;

      const options = {
        weekday: "long",
        day: "numeric",
        month: "long",
      };
      if (d.getFullYear() !== now.getFullYear()) {
        options.year = "numeric";
      }

      const formatted = d.toLocaleDateString("en-US", options);
      const cap = formatted.charAt(0).toUpperCase() + formatted.slice(1);

      if (dayKey === todayKey) {
        return `Today · ${cap}`;
      } else if (dayKey === yesterdayKey) {
        return `Yesterday · ${cap}`;
      }
      return cap;
    } catch (e) {
      return dayKey;
    }
  },

  renderSessions(sessions, totalCount) {
    const container = document.getElementById("sessionsListContainer");
    const countBadge = document.getElementById("sessionsTotalCount");
    if (!container) return;

    const total = typeof totalCount === "number" ? totalCount : sessions.length;
    if (countBadge) {
      countBadge.textContent = `${total} visitor${total === 1 ? "" : "s"}`;
    }

    if (sessions.length === 0) {
      container.innerHTML = `
                <div class="data-table-card" style="padding: 48px; text-align: center;">
                    <h3 style="font-size: 15px; font-weight: 600; margin-bottom: 4px;">No sessions found</h3>
                    <p style="font-size: 13px; color: var(--text-muted);">No activity was recorded for these filters.</p>
                </div>
            `;
      return;
    }

    // A visitor who comes back moves to the top: sort by latest activity.
    const sorted = [...sessions].sort((a, b) => {
      const ta = a.last_active_at || a.started_at || "";
      const tb = b.last_active_at || b.started_at || "";
      return tb.localeCompare(ta);
    });

    // Group sessions by day to guarantee each day delimiter appears exactly once
    const daysMap = new Map();
    sorted.forEach((s) => {
      const dayKey = this.extractDayKey(s.last_active_at || s.started_at);
      if (!daysMap.has(dayKey)) {
        daysMap.set(dayKey, []);
      }
      daysMap.get(dayKey).push(s);
    });

    // The revenue column only shows on websites whose visitors bought something here.
    const hasRevenue = sorted.some((s) => s.revenue > 0);
    container.classList.toggle("has-revenue", hasRevenue);
    // The column titles sit right above the rows, under the first day.
    let head = `
      <div class="session-row session-row--head" aria-hidden="true">
        <span>Visitor</span><span>Source</span><span>Activity</span>${hasRevenue ? "<span>Revenue</span>" : ""}<span>Duration</span><span>Last seen</span><span></span>
      </div>`;
    let html = "";
    daysMap.forEach((daySessions, dayKey) => {
      if (dayKey) {
        const dayLabel = this.formatDayLabel(dayKey);
        html += `
          <div class="session-day-delimiter">
            <div class="session-day-line"></div>
            <div class="session-day-badge" onclick="SessionsPage.filterByDay('${dayKey}')" title="Filter to ${this.escapeHtml(dayLabel)}">
              ${Icons.get("calendar", { size: 13, color: "var(--text-muted)" })}
              <span>${this.escapeHtml(dayLabel)}</span>
            </div>
            <div class="session-day-line"></div>
          </div>
        `;
      }
      html += head;
      head = "";
      daySessions.forEach((s) => { html += this.sessionRow(s, hasRevenue); });
    });

    container.innerHTML = html;
  },

  /**
   * One visitor in the list: who they are (place, device, system, browser),
   * where they came from and landed, what they did, what they spent, and when.
   */
  sessionRow(s, hasRevenue) {
    // Seeded by the visitor, so that the visits of one person share their avatar.
    const visitorId = s.visitor_id || s.session_id;
    const avatarUrl = s.avatar_url || Icons.getDiceBearGlyphUrl(visitorId);
    const fallbackSvg = Icons.getIdenticonSvgDataUri(visitorId, 40);
    const shortId = String(visitorId).replace(/^vid_/, "").slice(0, 6);
    const place = [s.city, s.country || "Unknown"].filter(Boolean).join(", ");
    const device = s.device || "Desktop";
    const os = s.os || "Unknown OS";
    const browser = s.browser || "Unknown browser";
    const pages = Number(s.pageview_count) || 0;
    const events = Number(s.event_count) || 0;
    const lastSeen = this.parseTimestamp(s.last_active_at || s.started_at);
    const isLive = lastSeen && Date.now() - lastSeen.getTime() < 5 * 60 * 1000;
    const siteId = window.App?.currentSiteId || "";
    const revenue = s.revenue > 0 ? RevenuePage.money(s.revenue, s.currency) : "";

    return `
      <div class="session-row" role="button" tabindex="0" onclick="SessionsPage.inspectSession('${s.session_id}', '${siteId}')"
           onkeydown="if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); this.click(); }" title="Open this visitor's journey">
        <div class="session-cell session-cell--visitor">
          <div class="session-avatar-wrap">
            <img src="${avatarUrl}" alt="" class="session-avatar-img" onerror="this.onerror=null; this.src='${fallbackSvg}';">
            ${isLive ? '<span class="session-status-dot" title="Active in the last 5 minutes"></span>' : ""}
          </div>
          <div class="session-visitor">
            <div class="session-visitor-top">
              <span class="session-visitor-name" title="Visitor ${this.escapeHtml(visitorId)}">Visitor ${this.escapeHtml(shortId)}</span>
              ${revenue ? '<span class="session-tag session-tag--customer">Customer</span>' : ""}
              ${this.visitsBadge(s)}
            </div>
            <div class="session-visitor-meta">
              <span class="session-chip session-chip--place" title="${this.escapeHtml(place)}">${Icons.getCountryFlag(s.country_code || "UN", { size: 12 })}<span>${this.escapeHtml(place)}</span></span>
              <span class="session-chip session-chip--tech" title="${this.escapeHtml(device)}">${Icons.getDeviceIcon(device, 13)}<span>${this.escapeHtml(device)}</span></span>
              <span class="session-chip session-chip--tech" title="${this.escapeHtml(os)}">${Icons.getOsIcon(os, 13)}<span>${this.escapeHtml(os)}</span></span>
              <span class="session-chip session-chip--tech" title="${this.escapeHtml(browser)}">${Icons.getBrowserIcon(browser, 13)}<span>${this.escapeHtml(browser)}</span></span>
            </div>
          </div>
        </div>
        <div class="session-cell session-cell--source">
          ${this.sourceIcon(s.source)}
          <div class="session-source-text">
            <span class="session-source-name">${this.escapeHtml(s.source?.name || s.referrer || "Direct / None")}</span>
            <span class="session-sub" title="Landed on ${this.escapeHtml(s.entry_page || "/")}">${this.escapeHtml(s.entry_page || "/")}</span>
          </div>
        </div>
        <div class="session-cell session-cell--activity">
          <span class="session-activity-counts"><strong>${pages}</strong> ${pages === 1 ? "page" : "pages"}<span class="session-dot-sep">·</span><strong>${events}</strong> ${events === 1 ? "event" : "events"}</span>
        </div>
        ${hasRevenue ? `<div class="session-cell session-cell--revenue">${revenue ? `<strong>${this.escapeHtml(revenue)}</strong>` : '<span class="session-muted">—</span>'}</div>` : ""}
        <div class="session-cell session-cell--duration">${this.escapeHtml(s.duration_label || "0s")}</div>
        <div class="session-cell session-cell--time">
          <span>${this.escapeHtml(s.time_ago || "")}</span>
          ${lastSeen ? `<small>${this.escapeHtml(TimeFormat.time(lastSeen))}</small>` : ""}
        </div>
        <span class="session-row-chevron" aria-hidden="true">${Icons.get("chevron-right", { size: 16 })}</span>
      </div>`;
  },

  /** The logo of where a visitor came from: its favicon, or a sign for direct visits and AI assistants. */
  sourceIcon(source) {
    if (!source || source.category === "direct") return `<span class="session-source-icon is-glyph">${Icons.get("compass", { size: 15 })}</span>`;
    if (!source.domain) return `<span class="session-source-icon is-glyph">${Icons.get(source.category === "ai" ? "bot" : "link", { size: 14 })}</span>`;
    return `<span class="session-source-icon"><img src="https://www.google.com/s2/favicons?domain=${encodeURIComponent(source.domain)}&sz=32" alt="" loading="lazy"
      onerror="this.parentElement.classList.add('is-glyph');"><span class="session-source-fallback">${Icons.get("globe", { size: 14 })}</span></span>`;
  },

  renderPagination(data) {
    const info = document.getElementById("sessionsPageInfo");
    const prev = document.getElementById("sessionsPrevPage");
    const next = document.getElementById("sessionsNextPage");

    if (info) {
      info.textContent = `Page ${data.page} of ${data.total_pages} (${data.total} visitor${data.total === 1 ? "" : "s"})`;
    }

    if (prev) prev.disabled = data.page <= 1;
    if (next) next.disabled = data.page >= data.total_pages;
  },

  restoreSelectedSession(siteId) {
    const requestedId = new URLSearchParams(window.location.search).get("session_id");
    if (!requestedId || this.activeSession?.session_id === requestedId || this.restoredSessionId === requestedId) return;
    this.restoredSessionId = requestedId;
    this.inspectSession(requestedId, siteId, false);
  },

  /** Keeps the opened visitor in the URL; `push` adds a history entry for it. */
  syncSelectedSession(sessionId, { push = false } = {}) {
    const url = new URL(window.location);
    if (sessionId) url.searchParams.set("session_id", sessionId);
    else url.searchParams.delete("session_id");
    if (url.href === window.location.href) return;
    if (push) window.history.pushState({ sessionDetail: true }, "", url);
    else window.history.replaceState({}, "", url);
  },

  async inspectSession(sessionId, siteId, syncUrl = true) {
    try {
      const data = await Api.getSessionDetails(sessionId, siteId);
      this.activeSession = data.session;
      // Opened from a search: start on the pages and events that matched it, when some did
      // (a search can also match the visitor's country or browser, which the journey doesn't list).
      const listQuery = (this.filters.search || "").trim().toLocaleLowerCase();
      const journeyMatches = listQuery && (data.session.events || []).some((evt) => this.eventMatchesSearch(evt, listQuery));
      this.eventSearch = journeyMatches ? this.filters.search.trim() : "";
      this.eventOrder = "desc";
      if (syncUrl) this.syncSelectedSession(data.session.session_id, { push: true });
      this.renderDetailView(data.session);
      this.showDetailView();
    } catch (err) {
      console.error("Failed to inspect session:", err);
    }
  },

  async deleteActiveSession() {
    const sessionId = this.activeSession?.session_id;
    const siteId = this.filters.siteId || window.App?.currentSiteId || "";
    if (!sessionId) return;
    const visits = Number(this.activeSession?.visit_count) || 1;
    if (!window.confirm(`Delete this visitor and all of their visits (${visits}) and events? This cannot be undone.`)) return;

    const button = document.getElementById("btnDeleteSession");
    if (button) {
      button.disabled = true;
      button.textContent = "Deleting…";
    }
    try {
      await Api.deleteSession(sessionId, siteId);
      this.showListView();
      this.filters.page = 1;
      await this.load();
    } catch (err) {
      window.alert(`Could not delete this session: ${err.message}`);
    } finally {
      if (button) {
        button.disabled = false;
        button.textContent = "Delete visitor";
      }
    }
  },

  showDetailView() {
    const list = document.getElementById("sessionsListView");
    const detail = document.getElementById("sessionDetailView");
    // Where the list was scrolled, to come back to the same visitor.
    if (list && list.style.display !== "none") this.listScroll = window.scrollY;
    if (list) list.style.display = "none";
    if (detail) {
      detail.style.display = "block";
      window.scrollTo({ top: 0, behavior: "smooth" });
    }
  },

  showListView({ syncUrl = true } = {}) {
    const list = document.getElementById("sessionsListView");
    const detail = document.getElementById("sessionDetailView");
    const wasDetail = detail && detail.style.display !== "none";
    if (detail) detail.style.display = "none";
    if (list) list.style.display = "block";
    this.activeSession = null;
    this.restoredSessionId = null;
    if (syncUrl) this.syncSelectedSession(null);
    if (wasDetail && this.listScroll) {
      const top = this.listScroll;
      requestAnimationFrame(() => window.scrollTo({ top }));
    }
  },

  renderDetailView(session) {
    if (!session) return;

    const sId = session.session_id || "";
    const countryCode = session.country_code || "UN";

    // Header and metadata
    const setTxt = (id, val) => {
      const el = document.getElementById(id);
      if (el) el.textContent = val;
    };

    const visitorId = session.visitor_id || sId;
    const idEl = document.getElementById("detailSessionId");
    if (idEl) idEl.textContent = visitorId || "Unknown";
    setTxt("detailVisitorName", `Visitor ${String(visitorId).replace(/^vid_/, "").slice(0, 6)}`);

    const avatarUrl = session.avatar_url || Icons.getDiceBearGlyphUrl(visitorId);
    const fallbackSvg = Icons.getIdenticonSvgDataUri(visitorId, 64);
    const avatarImg = document.getElementById("detailAvatarImg");
    if (avatarImg) {
      avatarImg.src = avatarUrl;
      avatarImg.onerror = () => {
        avatarImg.onerror = null;
        avatarImg.src = fallbackSvg;
      };
    }
    const lastSeen = this.parseTimestamp(session.ended_at || session.started_at);
    const liveDot = document.getElementById("detailLiveDot");
    if (liveDot) liveDot.hidden = !(lastSeen && Date.now() - lastSeen.getTime() < 5 * 60 * 1000);

    const place = [session.city, session.country || "Unknown"].filter(Boolean).join(", ");
    const placeEl = document.getElementById("detailPlace");
    if (placeEl) placeEl.innerHTML = `<span class="session-fact-icon">${Icons.getCountryFlag(countryCode, { size: 16 })}</span><span>${this.escapeHtml(place)}</span>`;

    // What the visitor bought: the orders sent with petitstats.revenue() during these visits.
    const orders = (session.events || []).filter((evt) => Number(evt.data?._ml_revenue) > 0);
    const spent = orders.reduce((sum, evt) => sum + Number(evt.data._ml_revenue), 0);
    const currency = orders.find((evt) => evt.data?.currency)?.data.currency || null;
    const visitCount = Number(session.visit_count) || 1;
    const badges = document.getElementById("detailBadges");
    if (badges) {
      badges.innerHTML = (spent > 0 ? '<span class="session-tag session-tag--customer">Customer</span>' : "")
        + (visitCount > 1 ? `<span class="session-badge-returning">${Icons.get("repeat", { size: 11 })}<span>Returning</span></span>` : "");
    }
    const spentEl = document.getElementById("detailSpent");
    if (spentEl) {
      spentEl.hidden = spent <= 0;
      spentEl.innerHTML = spent > 0
        ? `<span>Spent · ${orders.length} ${orders.length === 1 ? "order" : "orders"}</span><strong>${this.escapeHtml(RevenuePage.money(spent, currency))}</strong>`
        : "";
    }

    setTxt("detailVisitCount", String(visitCount));
    setTxt("detailDuration", session.duration_label || "0s");
    setTxt("detailPageviews", String(session.pageview_count || 0));
    setTxt("detailEventCount", String(session.custom_event_count || 0));
    setTxt("detailStartedAt", this.formatEventTime(session.started_at));
    setTxt("detailLastActivity", this.formatEventTime(session.ended_at));

    const sourceEl = document.getElementById("detailSource");
    const source = session.source || { name: session.referrer || "Direct / None", url: null, category: "direct" };
    if (sourceEl) {
      const name = this.escapeHtml(source.name || "Direct / None");
      sourceEl.innerHTML = `
        ${this.sourceIcon(source)}
        <div class="session-source-text">
          ${source.url ? `<a class="session-source-name" href="${this.escapeHtml(source.url)}" target="_blank" rel="noopener noreferrer">${name}</a>` : `<span class="session-source-name">${name}</span>`}
          <span class="session-landing" title="Landing page">Landed on <code>${this.escapeHtml(session.entry_page || "/")}</code></span>
        </div>`;
    }

    // Screen and language come from the first event, which the tracker sends them with.
    const firstEvt = session.events && session.events[0] ? session.events[0].data : {};
    const notCollected = '<span class="session-env-missing">Not collected</span>';
    const device = session.device || firstEvt.device || "Desktop";
    const setHtml = (id, html) => {
      const el = document.getElementById(id);
      if (el) el.innerHTML = html;
    };
    const fact = (icon, label, detail = "") => `<span class="session-fact-icon">${icon}</span><span>${this.escapeHtml(label)}</span>${detail ? `<small>${this.escapeHtml(detail)}</small>` : ""}`;
    setHtml("detailDevice", fact(Icons.getDeviceArt(device, 18), device, firstEvt.screen ? `(${firstEvt.screen})` : ""));
    setHtml("detailOs", fact(Icons.getOsIcon(session.os, 16), session.os || "Unknown system"));
    setHtml("detailBrowser", fact(Icons.getBrowserIcon(session.browser, 16), session.browser || "Unknown browser"));
    setHtml("detailLocale", firstEvt.language ? this.escapeHtml(firstEvt.language) : notCollected);
    setHtml("detailScreen", firstEvt.screen ? this.escapeHtml(firstEvt.screen) : notCollected);
    setHtml("detailViewport", firstEvt.viewport ? this.escapeHtml(firstEvt.viewport) : notCollected);
    const consentNotice = document.getElementById("detailConsentNotice");
    if (consentNotice) {
      const hasDetailedEnvironment = Boolean(firstEvt.screen && firstEvt.viewport);
      consentNotice.hidden = hasDetailedEnvironment;
      if (session.tracking_mode === "strict") {
        consentNotice.textContent = firstEvt.screen
          ? "Screen resolution is collected in strict mode, but viewport data requires enriched analytics and visitor consent."
          : "This historical session did not include screen resolution. Reload the tracked site so it receives the latest tracker; existing sessions cannot be updated.";
      } else {
        consentNotice.textContent = "Detailed environment data was not collected for this session. Analytics consent may not have been granted.";
      }
    }

    // Render the journey: every visit of the visitor, each one under its date and time.
    const journeyContainer = document.getElementById("journeyStepsList");
    if (!journeyContainer) return;

    const chronologicalEvents = session.events || [];
    const visits = session.visits?.length
      ? session.visits
      : [{ session_id: sId, visit_number: 1, started_at: session.started_at, duration_seconds: session.duration_seconds, referrer: session.referrer }];
    const query = this.eventSearch.trim().toLocaleLowerCase();
    const matchingCount = chronologicalEvents.filter((evt) => this.eventMatchesSearch(evt, query)).length;
    this.renderJourneyControls(matchingCount, chronologicalEvents.length);

    const newestFirst = this.eventOrder === "desc";
    let html = "";
    (newestFirst ? [...visits].reverse() : visits).forEach((visit) => {
      const visitEvents = chronologicalEvents.filter((evt) => (evt.session_id || sId) === visit.session_id);
      const shown = visitEvents.filter((evt) => this.eventMatchesSearch(evt, query));
      if (shown.length === 0) return;
      // Steps are numbered in the order they happened, whichever order they are listed in.
      const ordered = (newestFirst ? [...shown].reverse() : shown).map((evt) => this.journeyStep(evt, visitEvents, visit, visitEvents.indexOf(evt) + 2));
      const arrival = query ? "" : this.arrivalStep(visit, visitEvents[0]);
      const steps = (newestFirst ? [...ordered, arrival] : [arrival, ...ordered]).join("");
      html += `<section class="visit-block">${this.visitHeader(visit)}<div class="journey-steps-container visit-steps">${steps}</div></section>`;
    });

    if (html === "") {
      html = `
        <div class="journey-no-results">
          Nothing matches “${this.escapeHtml(this.eventSearch.trim())}”.
        </div>
      `;
    }

    journeyContainer.innerHTML = html;
  },

  /** The date a visit started, as a band across the log, with its length and counts. */
  visitHeader(visit) {
    const date = this.parseTimestamp(visit.started_at);
    const when = date ? date.toLocaleDateString("en-US", { weekday: "long", month: "short", day: "numeric", year: "numeric" }) : "";
    const pages = Number(visit.pageview_count) || 0;
    const events = Number(visit.event_count) || 0;
    const details = [
      visit.duration_label,
      `${pages} page${pages === 1 ? "" : "s"}`,
      `${events} event${events === 1 ? "" : "s"}`,
    ].filter(Boolean);
    return `
      <header class="visit-head">
        <span class="visit-head-date">${this.escapeHtml(when)}</span>
        <span class="visit-head-details">${details.map((d) => this.escapeHtml(d)).join('<span aria-hidden="true"> · </span>')}</span>
      </header>
    `;
  },

  /**
   * One step of a visit, laid out like the Events stream: its number on a rail, its icon,
   * name and page, the time on the right, then what came with it and its properties.
   */
  stepMarkup({ kind, number, verb = "", title, subtitle = "", amount = "", time = "", timeTitle = "", meta = [], properties = [] }) {
    const id = `stepProps_${kind}_${number}_${Math.random().toString(36).slice(2, 8)}`;
    const toggle = properties.length
      ? `<button type="button" class="btn-step-props" aria-expanded="false" aria-controls="${id}" onclick="SessionsPage.toggleStepProps(this)">
          <span class="props-text">Properties (${properties.length})</span>
          <span class="props-chevron">${Icons.get("chevron-down", { size: 12 })}</span>
        </button>`
      : "";
    const metaRow = meta.length || toggle ? `<div class="journey-step-meta-row">${meta.join("")}${toggle}</div>` : "";
    const table = properties.length
      ? `<div class="step-props-card" id="${id}" hidden><div class="props-table">${properties.map(([key, value]) => `
          <div class="props-row"><span class="props-key font-mono">${this.escapeHtml(key)}</span><span class="props-val font-mono">${this.escapeHtml(value)}</span></div>`).join("")}
        </div></div>`
      : "";
    return `
      <div class="journey-step-item is-${kind}">
        <div class="journey-step-left">
          <div class="journey-step-circle" aria-hidden="true">${Icons.stepIcon(kind, 14)}</div>
          <div class="journey-step-line"></div>
        </div>
        <div class="journey-step-content">
          <div class="journey-step-top">
            <div class="journey-step-title-wrap">
              ${verb ? `<span class="journey-step-verb">${verb}</span>` : ""}<span class="journey-step-path">${title}</span>
              ${amount ? `<span class="journey-step-amount">${this.escapeHtml(amount)}</span>` : ""}
              ${subtitle ? `<span class="journey-step-subtitle font-mono">${subtitle}</span>` : ""}
            </div>
            <span class="journey-step-time" title="${this.escapeHtml(timeTitle)}">${this.escapeHtml(time)}</span>
          </div>
          ${metaRow}
          ${table}
        </div>
      </div>`;
  },

  metaItem(icon, text, title = "") {
    return `<span class="journey-step-dur"${title ? ` title="${this.escapeHtml(title)}"` : ""}>${icon}<span>${text}</span></span>`;
  },

  /** How a visit began: the source the visitor came from and the page they landed on. */
  arrivalStep(visit, firstEvent) {
    const source = visit.source || {};
    const data = firstEvent?.data || {};
    const date = this.parseTimestamp(visit.started_at);
    const direct = source.category === "direct" || !source.name;
    const utm = { campaign: data.utm_campaign || data.utm?.utm_campaign, medium: data.utm_medium || data.utm?.utm_medium };
    const meta = [
      direct ? "" : this.metaItem(Icons.get("link", { size: 12, color: "#64748b" }), this.escapeHtml(source.domain || source.name)),
      utm.medium ? this.metaItem(Icons.get("tag", { size: 12, color: "#64748b" }), this.escapeHtml(utm.medium), "UTM medium") : "",
      utm.campaign ? this.metaItem(Icons.get("tag", { size: 12, color: "#64748b" }), this.escapeHtml(utm.campaign), "UTM campaign") : "",
    ].filter(Boolean);
    return this.stepMarkup({
      kind: "arrival",
      number: 1,
      title: direct ? "Came directly" : `Came from ${this.escapeHtml(source.name)}`,
      subtitle: this.escapeHtml(visit.entry_page || "/"),
      time: date ? TimeFormat.time(date) : "",
      timeTitle: date ? TimeFormat.time(date, { seconds: true }) : "",
      meta,
    });
  },

  /** A page seen, an event or a purchase, with the time spent until the next step. */
  journeyStep(evt, visitEvents, visit, number) {
    const isPageview = evt.name === "pageview";
    const data = evt.data && typeof evt.data === "object" ? evt.data : {};
    const amount = Number(data._ml_revenue);
    const isPurchase = !isPageview && amount > 0;
    const date = this.parseTimestamp(evt.timestamp);
    const duration = this.formatStepDuration(visitEvents, visitEvents.indexOf(evt), visit);

    const properties = isPageview
      ? []
      : Object.keys(data)
          .filter((key) => !this.CONTEXT_KEYS.has(key) && data[key] !== null && data[key] !== undefined && data[key] !== "")
          .map((key) => [key, typeof data[key] === "object" ? JSON.stringify(data[key]) : String(data[key])]);
    const title = isPageview
      ? this.pageLink(data, data.path || "/", "journey-step-link")
      : this.escapeHtml(evt.name);
    const subtitle = isPageview
      ? this.escapeHtml(data.title || "")
      : data.path ? this.pageLink(data, data.path, "journey-step-link") : "";
    const meta = [this.metaItem(Icons.get("clock", { size: 12, color: "#64748b" }), this.escapeHtml(duration), "Time until the next step")];

    return this.stepMarkup({
      kind: isPageview ? "pageview" : isPurchase ? "purchase" : "event",
      number,
      verb: isPageview ? "Viewed page" : isPurchase ? "Paid with" : "Triggered event",
      title,
      subtitle,
      amount: isPurchase ? RevenuePage.money(amount, typeof data.currency === "string" ? data.currency.toUpperCase() : null) : "",
      time: date ? TimeFormat.time(date) : evt.timestamp,
      timeTitle: date ? TimeFormat.time(date, { seconds: true }) : "",
      meta,
      properties,
    });
  },

  /** "2 visits" on a visitor's card, when they came more than once. */
  visitsBadge(session) {
    const inPeriod = Number(session.visit_count) || 1;
    const visits = Math.max(Number(session.total_visit_count) || 0, inPeriod);
    if (visits < 2) return "";
    const title = visits > inPeriod ? `Returning visitor: ${visits} visits, ${inPeriod} in this period` : `Returning visitor: ${visits} visits in this period`;
    return `<span class="session-badge-returning" title="${title}">${Icons.get("repeat", { size: 11 })}<span>${visits} visits</span></span>`;
  },

  parseTimestamp(ts) {
    if (!ts) return null;
    const d = new Date(ts.includes("T") ? ts : ts.replace(" ", "T") + "Z");
    return isNaN(d.getTime()) ? null : d;
  },

  /** Matches pages (path, title, "page view") and events (name, path, property names and values). */
  eventMatchesSearch(evt, query) {
    if (!query) return true;
    const data = evt?.data || {};
    const isPageview = evt?.name === "pageview";
    const properties = isPageview
      ? []
      : Object.keys(data)
          .filter((key) => !this.CONTEXT_KEYS.has(key))
          .flatMap((key) => [key, typeof data[key] === "object" ? JSON.stringify(data[key]) : data[key]]);
    const searchable = [isPageview ? "page view" : evt?.name, data.path, data.title, data.url, ...properties]
      .filter((value) => value !== null && value !== undefined && value !== "")
      .join(" ")
      .toLocaleLowerCase();
    return searchable.includes(query);
  },

  renderJourneyControls(matchingCount, totalCount) {
    const input = document.getElementById("sessionEventSearch");
    if (input && input.value !== this.eventSearch) input.value = this.eventSearch;

    const button = document.getElementById("sessionEventOrder");
    const label = document.getElementById("sessionEventOrderLabel");
    if (!button || !label) return;
    const newestFirst = this.eventOrder === "desc";
    label.textContent = newestFirst ? "Newest first" : "Oldest first";
    button.setAttribute("aria-pressed", String(newestFirst));
    button.title = newestFirst ? "Show oldest events first" : "Show newest events first";
    button.setAttribute(
      "aria-label",
      `${label.textContent}; ${matchingCount} of ${totalCount} events shown. Toggle event order`,
    );
  },

  formatEventTime(ts) {
    if (!ts) return "";
    try {
      const d = new Date(ts.includes("T") ? ts : ts.replace(" ", "T") + "Z");
      if (isNaN(d.getTime())) return ts;
      const dayMonth = d.toLocaleDateString("en-US", {
        day: "numeric",
        month: "short",
      });
      const timeStr = TimeFormat.time(d, { seconds: true });
      return `${dayMonth}, ${timeStr}`;
    } catch (e) {
      return ts;
    }
  },

  formatStepDuration(events, idx, session) {
    if (!events || events.length === 0) return "0s";
    const current = events[idx];
    const parseTs = (ts) =>
      new Date(ts.includes("T") ? ts : ts.replace(" ", "T") + "Z").getTime();

    let diffSec = 0;
    if (idx + 1 < events.length) {
      const t1 = parseTs(current.timestamp);
      const t2 = parseTs(events[idx + 1].timestamp);
      diffSec = Math.max(0, Math.round((t2 - t1) / 1000));
    } else {
      const totalDur =
        session && session.duration_seconds ? session.duration_seconds : 0;
      const curOffset = current.offset_seconds || 0;
      diffSec = Math.max(0, totalDur - curOffset);
    }

    if (diffSec === 0) {
      return "0s";
    }
    const days = Math.floor(diffSec / 86400);
    diffSec %= 86400;
    const hours = Math.floor(diffSec / 3600);
    diffSec %= 3600;
    const mins = Math.floor(diffSec / 60);
    const secs = diffSec % 60;
    const parts = [];
    if (days > 0) parts.push(`${days}d`);
    if (hours > 0 || days > 0) parts.push(`${hours}h`);
    if (mins > 0 || hours > 0 || days > 0) parts.push(`${mins}m`);
    if (secs > 0 || parts.length === 0) parts.push(`${secs}s`);
    return parts.join(" ");
  },

  /** The page as a link that opens it on the website, when its address is known. */
  pageLink(data, label, className) {
    const host = String(data.hostname || "");
    const path = String(data.path || "");
    if (!/^[a-z0-9.-]+$/i.test(host) || !path.startsWith("/")) {
      return `<span class="${className}">${this.escapeHtml(label)}</span>`;
    }
    // The tracker only sends the hostname: a page on the dashboard's own host keeps its port.
    const local = /^(localhost|127\.)/.test(host) || host.endsWith(".localhost");
    const origin = host === window.location.hostname ? window.location.origin : `${local ? "http" : "https"}://${host}`;
    const url = `${origin}${path}`;
    return `<a class="${className} visit-step-link" href="${this.escapeHtml(url)}" target="_blank" rel="noopener noreferrer" title="Open ${this.escapeHtml(url)}">${this.escapeHtml(label)}</a>`;
  },

  toggleStepProps(button) {
    const card = document.getElementById(button.getAttribute("aria-controls"));
    if (!card) return;
    card.hidden = !card.hidden;
    button.classList.toggle("active", !card.hidden);
    button.setAttribute("aria-expanded", String(!card.hidden));
  },

  escapeHtml(str) {
    if (!str) return "";
    return String(str).replace(
      /[&<>"']/g,
      (m) =>
        ({
          "&": "&amp;",
          "<": "&lt;",
          ">": "&gt;",
          '"': "&quot;",
          "'": "&#39;",
        })[m],
    );
  },
};

window.SessionsPage = SessionsPage;
