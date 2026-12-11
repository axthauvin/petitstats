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

            <!-- Event Filter (Specific event) -->
            <div class="event-filter-wrapper">
                <svg class="event-filter-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M13 2 3 14h9l-1 8 10-12h-9l1-8z"/></svg>
                <select class="select-filter" id="sessionEventFilter" title="Filter by event">
                    <option value="all">All events</option>
                </select>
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
                 aria-label="Hour of the day" aria-valuemin="0" aria-valuemax="23">
                <svg class="hour-timeline-graph" id="hourTimelineGraph" viewBox="0 0 240 56" preserveAspectRatio="none" aria-hidden="true"></svg>
                <div class="hour-timeline-window" id="hourTimelineWindow" hidden></div>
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

    <!-- View 2: Session Detail Drill-down View (Inspired by User Screenshot) -->
    <div id="sessionDetailView" style="display: none;">
        <!-- Back Button Header -->
        <div style="margin-bottom: 20px;">
            <button type="button" class="btn-back-sessions-list" id="btnBackToSessionsList">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                    <polyline points="15 18 9 12 15 6"></polyline>
                </svg>
                <span>Back to sessions</span>
            </button>
            <button type="button" class="btn-delete-session" id="btnDeleteSession">Delete visitor</button>
        </div>

        <!-- 2-Column Inspection Grid -->
        <div class="session-detail-grid">
            <!-- Left Column: Page Journey -->
            <div class="session-journey-card">
                <div class="journey-header">
                    <h3 class="journey-title">Page journey</h3>
                    <div class="journey-controls">
                        <label class="journey-search" for="sessionEventSearch">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <circle cx="11" cy="11" r="8"></circle>
                                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                            </svg>
                            <input type="search" id="sessionEventSearch" placeholder="Search pages and events" autocomplete="off">
                        </label>
                        <button type="button" class="btn-journey-order" id="sessionEventOrder" aria-pressed="true" title="Show oldest events first">
                            <span id="sessionEventOrderLabel">Newest first</span>
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="m3 16 4 4 4-4"></path>
                                <path d="M7 20V4"></path>
                                <path d="m21 8-4-4-4 4"></path>
                                <path d="M17 4v16"></path>
                            </svg>
                        </button>
                    </div>
                </div>
                <div class="journey-steps-container" id="journeyStepsList">
                    <!-- Populated dynamically by SessionsPage.renderDetailView -->
                </div>
            </div>

            <!-- Right Column: who the visitor is, where they came from, what they used -->
            <aside class="session-meta-sidebar-card">
                <div class="session-profile">
                    <div class="session-detail-avatar-wrap">
                        <img id="detailAvatarImg" src="" alt="" class="session-detail-avatar-img">
                        <span class="session-status-dot" id="detailLiveDot" hidden></span>
                    </div>
                    <div class="session-profile-text">
                        <div class="session-profile-name-row">
                            <span class="session-profile-name" id="detailVisitorName">Visitor</span>
                            <span id="detailBadges" class="session-profile-badges"></span>
                        </div>
                        <div class="session-profile-place" id="detailPlace"></div>
                        <span class="session-meta-id-title font-mono" id="detailSessionId" title="Visitor identifier">...</span>
                    </div>
                </div>

                <div class="session-spent" id="detailSpent" hidden></div>

                <div class="session-stats-strip">
                    <div><strong id="detailVisitCount">1</strong><span>Visits</span></div>
                    <div title="Time on site"><strong id="detailDuration">0s</strong><span>Duration</span></div>
                    <div><strong id="detailPageviews">0</strong><span>Pages</span></div>
                    <div><strong id="detailEventCount">0</strong><span>Events</span></div>
                </div>

                <section class="session-meta-section">
                    <h4 class="meta-section-title">Came from</h4>
                    <div class="session-origin" id="detailSource"></div>
                    <ol class="session-seen-timeline">
                        <li><span class="session-seen-label">First seen</span><span class="session-seen-val" id="detailStartedAt">–</span></li>
                        <li><span class="session-seen-label">Last seen</span><span class="session-seen-val" id="detailLastActivity">–</span></li>
                    </ol>
                </section>

                <section class="session-meta-section">
                    <h4 class="meta-section-title">Device and environment</h4>
                    <div class="session-env-grid">
                        <div class="session-env-tile"><span class="session-env-label">Device</span><span class="session-env-val" id="detailDevice">–</span></div>
                        <div class="session-env-tile"><span class="session-env-label">System</span><span class="session-env-val" id="detailOs">–</span></div>
                        <div class="session-env-tile"><span class="session-env-label">Browser</span><span class="session-env-val" id="detailBrowser">–</span></div>
                        <div class="session-env-tile"><span class="session-env-label">Language</span><span class="session-env-val" id="detailLocale">–</span></div>
                        <div class="session-env-tile"><span class="session-env-label">Screen</span><span class="session-env-val" id="detailScreen">–</span></div>
                        <div class="session-env-tile"><span class="session-env-label">Viewport</span><span class="session-env-val" id="detailViewport">–</span></div>
                    </div>
                    <p class="session-consent-notice" id="detailConsentNotice" hidden></p>
                </section>
            </aside>
        </div>
    </div>
</div>
