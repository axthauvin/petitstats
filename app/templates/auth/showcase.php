<?php
/** Next to the sign-in form: what waits behind it, drawn with example figures. */
?>
<aside class="auth-showcase" aria-hidden="true">
    <!-- Quarters of the donut in the logo. -->
    <svg class="showcase-pattern" viewBox="0 0 800 1000" preserveAspectRatio="xMidYMid slice">
        <path d="M0 200A200 200 0 0 1 200 0V100A100 100 0 0 0 100 200Z"/>
        <path d="M400 0A200 200 0 0 1 600 200H500A100 100 0 0 0 400 100Z"/>
        <path d="M600 200H800V400A200 200 0 0 1 600 200Z"/>
        <path d="M200 200H400A200 200 0 0 1 200 400Z"/>
        <path d="M0 600A200 200 0 0 1 200 400V600Z"/>
        <path d="M600 600A200 200 0 0 1 800 400V500A100 100 0 0 0 700 600Z"/>
        <path d="M0 800H100A100 100 0 0 0 200 900V1000A200 200 0 0 1 0 800Z"/>
        <path d="M400 800H600A200 200 0 0 1 400 1000Z"/>
        <path d="M600 800A200 200 0 0 1 800 1000H700A100 100 0 0 0 600 900Z"/>
    </svg>
    <div class="showcase-copy">
        <h2>Know what brings people to your website.</h2>
        <p>Your traffic, funnels and revenue, on your own server.</p>
    </div>
    <svg class="showcase-dashboard" viewBox="0 0 650 480">
        <defs>
            <linearGradient id="mockInk" x1="0" y1="0" x2="0" y2="1"><stop stop-color="#262c38"/><stop offset="1" stop-color="#11151d"/></linearGradient>
            <linearGradient id="mockViews" x1="0" y1="0" x2="0" y2="1"><stop stop-color="#4c8dff" stop-opacity=".26"/><stop offset="1" stop-color="#4c8dff" stop-opacity="0"/></linearGradient>
            <linearGradient id="mockVisitors" x1="0" y1="0" x2="0" y2="1"><stop stop-color="#9b7bff" stop-opacity=".24"/><stop offset="1" stop-color="#9b7bff" stop-opacity="0"/></linearGradient>
            <linearGradient id="mockBar" x1="0" y1="0" x2="0" y2="1"><stop stop-color="#4c8dff"/><stop offset="1" stop-color="#a9c8ff"/></linearGradient>
            <pattern id="mockLost" width="8" height="8" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="8" height="8" fill="#f1f5ff"/><rect width="4" height="8" fill="#e0e7ff"/></pattern>
        </defs>
        <g class="mock-window">
        <rect width="620" height="448" rx="16" fill="#f3f4f6"/>
        <image href="/dashboard/src/assets/logo.svg" x="16" y="16" width="20" height="20"/><text x="43" y="30.5" font-size="12" font-weight="700" fill="#0d1220">Petitstats</text>
        <rect x="12" y="66" width="106" height="25" rx="7" fill="url(#mockInk)"/>
        <text class="mock-nav is-active" x="38" y="82">Overview</text><svg class="mock-icon is-active" x="21" y="73" width="11" height="11" viewBox="0 0 24 24"><path d="M3 3h7v7H3zM14 3h7v7h-7zM14 14h7v7h-7zM3 14h7v7H3z"/></svg>
        <text class="mock-nav" x="38" y="107">Acquisition</text><svg class="mock-icon" x="21" y="98" width="11" height="11" viewBox="0 0 24 24"><path d="M3 3v18h18"/><path d="m7 16 4-5 3 3 5-7"/></svg>
        <text class="mock-nav" x="38" y="132">Sessions</text><svg class="mock-icon" x="21" y="123" width="11" height="11" viewBox="0 0 24 24"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        <text class="mock-nav" x="38" y="157">Events</text><svg class="mock-icon" x="21" y="148" width="11" height="11" viewBox="0 0 24 24"><path d="M13 2 3 14h9l-1 8 10-12h-9z"/></svg>
        <text class="mock-nav" x="38" y="182">Funnels</text><svg class="mock-icon" x="21" y="173" width="11" height="11" viewBox="0 0 24 24"><path d="M3 4h18l-7 8v6l-4 2v-8z"/></svg>
        <text class="mock-nav" x="38" y="207">Revenue</text><svg class="mock-icon" x="21" y="198" width="11" height="11" viewBox="0 0 24 24"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2"/><path d="M6 12h.01M18 12h.01"/></svg>
        <text x="132" y="34" font-size="14" font-weight="700" fill="#0d1220">Analytics Overview</text>
        <rect class="mock-card" x="514" y="18" width="94" height="26" rx="8"/><text class="mock-row" x="526" y="34.5">Last 30 Days</text>
        <g transform="translate(132 62)"><rect class="mock-card" width="110" height="74" rx="10"/><text class="mock-label" x="12" y="20">Visitors</text><text class="mock-value" x="12" y="43">4,812</text><rect x="12" y="52" width="38" height="14" rx="7" fill="#ecfdf5"/><text x="18" y="62" font-size="8" font-weight="600" fill="#047857">↑ 12%</text></g>
        <g transform="translate(254 62)"><rect class="mock-card" width="110" height="74" rx="10"/><text class="mock-label" x="12" y="20">Visits</text><text class="mock-value" x="12" y="43">5,960</text><rect x="12" y="52" width="33" height="14" rx="7" fill="#ecfdf5"/><text x="18" y="62" font-size="8" font-weight="600" fill="#047857">↑ 9%</text></g>
        <g transform="translate(376 62)"><rect class="mock-card" width="110" height="74" rx="10"/><text class="mock-label" x="12" y="20">Views</text><text class="mock-value" x="12" y="43">14,205</text><rect x="12" y="52" width="38" height="14" rx="7" fill="#ecfdf5"/><text x="18" y="62" font-size="8" font-weight="600" fill="#047857">↑ 17%</text></g>
        <g transform="translate(498 62)"><rect class="mock-card" width="110" height="74" rx="10"/><text class="mock-label" x="12" y="20">Bounce rate</text><text class="mock-value" x="12" y="43">41.8%</text><rect x="12" y="52" width="33" height="14" rx="7" fill="#ecfdf5"/><text x="18" y="62" font-size="8" font-weight="600" fill="#047857">↓ 3%</text></g>
        <g transform="translate(132 146)">
            <rect class="mock-card" width="476" height="174" rx="10"/>
            <circle cx="18" cy="19" r="3.5" fill="#4c8dff"/><text class="mock-label" x="27" y="22">Views</text>
            <circle cx="66" cy="19" r="3.5" fill="#9b7bff"/><text class="mock-label" x="75" y="22">Visitors</text>
            <path d="M14 58H462M14 94H462M14 130H462" stroke="#e6e8ec" stroke-dasharray="3 4"/>
            <path class="mock-area" fill="url(#mockViews)" d="M14 128C40 124 56 104 84 106S128 124 156 112S200 62 230 68S276 98 306 84S350 44 380 50S430 40 462 34V160H14Z"/>
            <path class="mock-area" fill="url(#mockVisitors)" d="M14 146C40 144 56 130 84 132S128 143 156 136S200 104 230 108S276 128 306 120S350 92 380 96S430 88 462 84V160H14Z"/>
            <path class="mock-line" pathLength="1" stroke="#4c8dff" d="M14 128C40 124 56 104 84 106S128 124 156 112S200 62 230 68S276 98 306 84S350 44 380 50S430 40 462 34"/>
            <path class="mock-line" pathLength="1" stroke="#9b7bff" d="M14 146C40 144 56 130 84 132S128 143 156 136S200 104 230 108S276 128 306 120S350 92 380 96S430 88 462 84"/>
        </g>
        <g transform="translate(132 330)"><rect class="mock-card" width="228" height="104" rx="10"/><text class="mock-title" x="14" y="21">Pages</text><rect x="10" y="32" width="150" height="18" rx="5" fill="#e3eeff"/><text class="mock-row" x="17" y="44.5">/</text><text class="mock-row is-count" x="216" y="44.5">5,318</text><rect x="10" y="55" width="96" height="18" rx="5" fill="#e3eeff"/><text class="mock-row" x="17" y="67.5">/pricing</text><text class="mock-row is-count" x="216" y="67.5">2,904</text><rect x="10" y="78" width="66" height="18" rx="5" fill="#e3eeff"/><text class="mock-row" x="17" y="90.5">/blog</text><text class="mock-row is-count" x="216" y="90.5">1,760</text></g>
        <g transform="translate(380 330)"><rect class="mock-card" width="228" height="104" rx="10"/><text class="mock-title" x="14" y="21">Referrers</text><rect x="10" y="32" width="150" height="18" rx="5" fill="#e3eeff"/><text class="mock-row" x="17" y="44.5">Google</text><text class="mock-row is-count" x="216" y="44.5">2,140</text><rect x="10" y="55" width="100" height="18" rx="5" fill="#e3eeff"/><text class="mock-row" x="17" y="67.5">Direct</text><text class="mock-row is-count" x="216" y="67.5">1,322</text><rect x="10" y="78" width="56" height="18" rx="5" fill="#e3eeff"/><text class="mock-row" x="17" y="90.5">GitHub</text><text class="mock-row is-count" x="216" y="90.5">618</text></g>
        </g>
        <g class="mock-floating" transform="translate(448 292)">
            <rect width="202" height="184" rx="14" fill="#fff"/>
            <text class="mock-title" x="16" y="25">Pricing to signup</text><text class="mock-label" x="16" y="39">Funnel · 3 steps</text>
            <g transform="translate(16 62)">
                <text class="mock-percent" x="0" y="0">100%</text><rect x="0" y="7" width="50" height="86" rx="5" fill="url(#mockBar)"/>
                <text class="mock-percent" x="60" y="0">64%</text><rect x="60" y="7" width="50" height="86" rx="5" fill="url(#mockLost)"/><rect x="60" y="38" width="50" height="55" rx="5" fill="url(#mockBar)"/>
                <text class="mock-percent" x="120" y="0">38%</text><rect x="120" y="38" width="50" height="55" rx="5" fill="url(#mockLost)"/><rect x="120" y="60" width="50" height="33" rx="5" fill="url(#mockBar)"/>
                <text class="mock-label" x="0" y="108">/pricing</text><text class="mock-label" x="60" y="108">/signup</text><text class="mock-label" x="120" y="108">Signup</text>
            </g>
        </g>
    </svg>
</aside>
