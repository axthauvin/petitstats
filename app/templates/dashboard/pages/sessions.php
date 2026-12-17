<!-- Page: User Sessions -->
<div class="page-view" id="page-sessions">
    <!-- View 1: Sessions List View -->
    <div id="sessionsListView">
        <div class="acquisition-hero">
            <div><h1>Sessions</h1><p>Every visitor, where they came from, what they did and what they used.</p></div>
        </div>

        <!-- Active filters coming from the Overview -->
        <div class="active-filters-bar" id="sessionsFilterBar" hidden></div>

        <!-- Filter & Search Toolbar -->
        <div class="filter-toolbar sessions-toolbar">
            <div class="search-input-wrapper">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="11" cy="11" r="8"></circle>
                    <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                </svg>
                <input type="text" class="search-input" id="sessionSearch" placeholder="Search pages, events, countries…"
                       autocomplete="off" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="sessionSearchSuggestions">
                <div class="search-suggestions" id="sessionSearchSuggestions" role="listbox" hidden></div>
            </div>

            <!-- Date Filter (Specific day) -->
            <div class="date-filter-wrapper">
                <svg class="date-filter-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect width="18" height="18" x="3" y="4" rx="2" ry="2"></rect>
                    <line x1="16" y1="2" x2="16" y2="6"></line>
                    <line x1="8" y1="2" x2="8" y2="6"></line>
                    <line x1="3" y1="10" x2="21" y2="10"></line>
                </svg>
                <input type="text" class="date-filter-input calendar-input" id="sessionDateFilter" title="Filter by specific day" placeholder="Select a day" readonly>
                <button type="button" class="btn-clear-date" id="clearDateFilterBtn" title="Clear day filter" style="display: none;">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                </button>
            </div>

            <!-- Events the visitors did: several, any or all of them, at least so many -->
            <div class="event-filter" id="sessionEventFilter">
                <button type="button" class="event-filter-trigger" id="sessionEventFilterBtn" aria-expanded="false" aria-controls="sessionEventFilterPopover">
                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/></svg>
                    <span class="event-filter-label" id="sessionEventFilterLabel">All events</span>
                    <svg class="event-filter-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                </button>
                <button type="button" class="event-filter-clear" id="sessionEventFilterClear" title="Remove the event filter" aria-label="Remove the event filter" hidden>
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>
                </button>
                <div class="event-filter-popover" id="sessionEventFilterPopover" role="dialog" aria-label="Filter visitors by the events they did" hidden>
                    <div class="event-filter-head">
                        <span>Visitors who did</span>
                        <div class="chart-metric-toggles event-filter-match" id="sessionEventMatch">
                            <button type="button" class="chart-toggle-btn active" data-match="any" title="At least one of the chosen events">Any of</button>
                            <button type="button" class="chart-toggle-btn" data-match="all" title="Every one of the chosen events">All of</button>
                        </div>
                    </div>
                    <label class="event-filter-search">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.35-4.35"/></svg>
                        <input type="search" id="sessionEventFilterSearch" placeholder="Find an event" autocomplete="off">
                    </label>
                    <ul class="event-filter-list" id="sessionEventFilterList" role="listbox" aria-multiselectable="true"></ul>
                    <div class="event-filter-min">
                        <span id="sessionMinEventsText">At least</span>
                        <div class="event-filter-stepper">
                            <button type="button" data-min-step="-1" aria-label="Fewer events">−</button>
                            <input type="number" id="sessionMinEvents" min="0" max="10000" value="0" inputmode="numeric" aria-label="Minimum number of events">
                            <button type="button" data-min-step="1" aria-label="More events">+</button>
                        </div>
                        <span id="sessionMinEventsUnit">events</span>
                    </div>
                </div>
            </div>

            <!-- Total Sessions Count Badge -->
            <div class="sessions-count-wrapper">
                <span id="sessionsTotalCount" class="sessions-count-badge">
                    0 sessions
                </span>
            </div>
        </div>

        <!-- Hour slider over the day's graph, shown with a day filter -->
        <div class="hour-timeline" id="sessionsHourTimeline" hidden>
            <div class="hour-timeline-head">
                <div class="hour-timeline-nav">
                    <button type="button" class="hour-timeline-step" data-hour-step="-1" aria-label="Previous hour">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="15 18 9 12 15 6"></polyline></svg>
                    </button>
                    <div class="hour-timeline-label" id="hourTimelineLabel" aria-live="polite"></div>
                    <button type="button" class="hour-timeline-step" data-hour-step="1" aria-label="Next hour">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 18 15 12 9 6"></polyline></svg>
                    </button>
                </div>
                <button type="button" class="hour-timeline-all" id="hourTimelineAll">Whole day</button>
            </div>
            <div class="hour-timeline-track" id="hourTimelineTrack" role="slider" tabindex="0"
                 aria-label="Hours of the day (Shift + arrows to change how many)" aria-valuemin="0" aria-valuemax="23">
                <svg class="hour-timeline-graph" id="hourTimelineGraph" viewBox="0 0 240 56" preserveAspectRatio="none" aria-hidden="true"></svg>
                <div class="hour-timeline-window" id="hourTimelineWindow" hidden>
                    <span class="hour-timeline-handle is-start" data-edge="start" title="Drag to start earlier or later"></span>
                    <span class="hour-timeline-handle is-end" data-edge="end" title="Drag to end earlier or later"></span>
                </div>
            </div>
            <div class="hour-timeline-axis" id="hourTimelineAxis" aria-hidden="true"></div>
        </div>

        <!-- Sessions Cards List -->
        <div class="sessions-cards-container" id="sessionsListContainer">
            <div class="data-table-card" style="padding: 32px; text-align: center; color: var(--text-muted);">
                Loading sessions...
            </div>
        </div>

        <!-- Pagination Controls -->
        <div class="pagination-footer" style="margin-top: 16px; background: #ffffff; border: 1px solid var(--border); border-radius: var(--radius-md);">
            <span id="sessionsPageInfo">Page 1 of 1</span>
            <div class="pagination-controls">
                <button type="button" class="btn-page" id="sessionsPrevPage">Previous</button>
                <button type="button" class="btn-page" id="sessionsNextPage">Next</button>
            </div>
        </div>
    </div>

    <!-- View 2: one visitor: who, what they did, where from, on what -->
    <div id="sessionDetailView" class="session-detail" style="display: none;">
        <div class="session-detail-toolbar">
            <button type="button" class="btn-outline" id="btnBackToSessionsList">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 19-7-7 7-7"/><path d="M19 12H5"/></svg>
                <span>Sessions</span>
            </button>
            <button type="button" class="btn-delete-session" id="btnDeleteSession">Delete visitor</button>
        </div>

        <!-- Who the visitor is, on what, and their figures -->
        <section class="session-hero">
            <div class="session-profile">
                <div class="session-detail-avatar-wrap">
                    <img id="detailAvatarImg" src="" alt="" class="session-detail-avatar-img">
                    <span class="session-status-dot" id="detailLiveDot" hidden></span>
                </div>
                <div class="session-profile-text">
                    <div class="session-profile-name-row">
                        <h2 class="session-profile-name" id="detailVisitorName">Visitor</h2>
                        <span id="detailBadges" class="session-profile-badges"></span>
                    </div>
                    <ul class="session-facts">
                        <li id="detailPlace"></li>
                        <li id="detailDevice"></li>
                        <li id="detailOs"></li>
                        <li id="detailBrowser"></li>
                    </ul>
                    <span class="session-meta-id-title font-mono" id="detailSessionId" title="Visitor identifier">...</span>
                </div>
            </div>
            <div class="session-stats-strip">
                <div class="session-spent" id="detailSpent" hidden></div>
                <div><span>Visits</span><strong id="detailVisitCount">1</strong></div>
                <div title="Time on site"><span>Duration</span><strong id="detailDuration">0s</strong></div>
                <div><span>Pages</span><strong id="detailPageviews">0</strong></div>
                <div><span>Events</span><strong id="detailEventCount">0</strong></div>
            </div>
        </section>

        <div class="session-detail-grid">
            <!-- Left: every visit, as a log of what the visitor did -->
            <div class="session-journey-card">
                <div class="journey-header">
                    <label class="journey-search" for="sessionEventSearch">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <circle cx="11" cy="11" r="8"></circle>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                        </svg>
                        <input type="search" id="sessionEventSearch" placeholder="Search pages and events" autocomplete="off">
                    </label>
                    <button type="button" class="btn-journey-order" id="sessionEventOrder" aria-pressed="true" title="Show oldest events first">
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="m3 16 4 4 4-4"></path>
                            <path d="M7 20V4"></path>
                            <path d="m21 8-4-4-4 4"></path>
                            <path d="M17 4v16"></path>
                        </svg>
                        <span id="sessionEventOrderLabel">Newest first</span>
                    </button>
                </div>
                <div class="journey-steps-container" id="journeyStepsList">
                    <!-- Populated dynamically by SessionsPage.renderDetailView -->
                </div>
            </div>

            <!-- Right: where they came from, and the rest of what is known -->
            <aside class="session-side-card">
                <section class="session-profile-section">
                    <h4 class="meta-section-title">Came from</h4>
                    <div class="session-origin" id="detailSource"></div>
                </section>
                <section class="session-profile-section">
                    <h4 class="meta-section-title">Details</h4>
                    <dl class="session-env-list">
                        <div><dt>First seen</dt><dd class="session-env-val" id="detailStartedAt">–</dd></div>
                        <div><dt>Last seen</dt><dd class="session-env-val" id="detailLastActivity">–</dd></div>
                        <div><dt>Language</dt><dd class="session-env-val" id="detailLocale">–</dd></div>
                        <div><dt>Screen</dt><dd class="session-env-val" id="detailScreen">–</dd></div>
                        <div><dt>Viewport</dt><dd class="session-env-val" id="detailViewport">–</dd></div>
                    </dl>
                    <p class="session-consent-notice" id="detailConsentNotice" hidden></p>
                </section>
            </aside>
        </div>
    </div>
</div>
