const assert = require("node:assert/strict");
const fs = require("node:fs");
const path = require("node:path");
const test = require("node:test");
const vm = require("node:vm");

const root = path.resolve(__dirname, "..");
const tracker = fs.readFileSync(path.join(root, "petitstats.js"), "utf8");

function storage() {
    const values = new Map();
    return {
        values,
        getItem: (key) => values.get(key) ?? null,
        setItem: (key, value) => values.set(key, String(value)),
        removeItem: (key) => values.delete(key),
    };
}

function loadTracker(options = {}) {
    const beacons = [];
    const errors = [];
    const listeners = {};
    const documentListeners = {};
    const timers = [];
    const script = {
        src: "http://localhost:8080/petitstats.js",
        getAttribute(name) {
            return (
                {
                    "data-site-id": "demo",
                    "data-site-key": "test-write-key",
                    // Most tests are about what is sent, not when.
                    "data-require-interaction": "false",
                    ...options.attributes,
                }[name] ?? null
            );
        },
    };
    const document = {
        currentScript: script,
        readyState: "complete",
        title: "Tracker smoke test",
        referrer: "",
        hidden: false,
        ...options.document,
        addEventListener(type, listener) {
            (documentListeners[type] ||= []).push(listener);
        },
    };
    const context = {
        Blob,
        URL,
        URLSearchParams,
        crypto: { randomUUID: () => "00000000-0000-4000-8000-000000000000" },
        document,
        location: {
            href: "http://localhost:8080/demo.html",
            hostname: "localhost",
            pathname: "/demo.html",
            search: "",
        },
        navigator: {
            language: "en-US",
            sendBeacon(endpoint, body) {
                beacons.push({ endpoint, body });
                return true;
            },
            ...options.navigator,
        },
        console: { error: (...args) => errors.push(args), debug() {} },
        screen: { width: 1440, height: 900 },
        innerWidth: 1280,
        innerHeight: 720,
        matchMedia: () => ({ matches: false }),
        localStorage: storage(),
        sessionStorage: storage(),
        history: { pushState() {}, replaceState() {} },
        addEventListener(type, listener) {
            (listeners[type] ||= []).push(listener);
        },
        removeEventListener(type, listener) {
            listeners[type] = (listeners[type] || []).filter(
                (item) => item !== listener,
            );
        },
        setTimeout(callback, delay) {
            timers.push({ callback, delay, cleared: false });
            return timers.length;
        },
        clearTimeout(id) {
            if (timers[id - 1]) timers[id - 1].cleared = true;
        },
        fetch: options.fetch,
        ...options.window,
    };
    context.window = context;
    vm.runInNewContext(tracker, context, { filename: "petitstats.js" });
    const interact = (type = "pointermove", isTrusted = true) =>
        [...(listeners[type] || [])].forEach((listener) =>
            listener({ type, isTrusted }),
        );
    const dispatch = (type, event = {}) =>
        [...(documentListeners[type] || []), ...(listeners[type] || [])].forEach(
            (listener) => listener({ type, isTrusted: true, ...event }),
        );
    // Runs the pending timers set for the given delay.
    const tick = (delay) =>
        timers
            .filter((timer) => !timer.cleared && timer.delay === delay)
            .forEach((timer) => {
                timer.cleared = true;
                timer.callback();
            });
    return { beacons, context, dispatch, errors, interact, tick };
}

async function payload(body) {
    return JSON.parse(await body.text());
}

test("tracker auto-records a pageview and custom events on the script origin", async () => {
    const { beacons, context } = loadTracker();

    assert.equal(beacons.length, 1);
    assert.equal(beacons[0].endpoint, "http://localhost:8080/track.php");
    assert.deepEqual(await payload(beacons[0].body), {
        site_id: "demo",
        site_key: "test-write-key",
        session_id: null,
        name: "pageview",
        data: {
            path: "/demo.html",
            title: "Tracker smoke test",
            hostname: "localhost",
            referrer: null,
            language: "en-US",
            tracking_mode: "strict",
            screen: "1440×900",
        },
    });

    context.petitstats.track("signup_click", { plan: "pro" });
    assert.equal(beacons.length, 2);
    assert.equal(beacons[1].endpoint, "http://localhost:8080/track.php");
    assert.equal((await payload(beacons[1].body)).name, "signup_click");
    assert.equal((await payload(beacons[1].body)).data.plan, "pro");
});

test("petitstats.revenue sends the amount in its reserved field, and only a positive one", async () => {
    const { beacons, context } = loadTracker();

    context.petitstats.revenue("purchase", "49.90", { currency: "EUR", order_id: "1042" });
    assert.equal(beacons.length, 2);
    const sent = await payload(beacons[1].body);
    assert.equal(sent.name, "purchase");
    assert.equal(sent.data._ml_revenue, 49.9);
    assert.equal(sent.data.currency, "EUR");
    assert.equal(sent.data.order_id, "1042");

    context.petitstats.revenue("purchase", 0);
    context.petitstats.revenue("purchase", "free");
    assert.equal(beacons.length, 2, "an amount that is not positive is not sent");
});

function rejectingFetch() {
    return Promise.resolve({
        ok: false,
        status: 403,
        statusText: "Forbidden",
        text: () => Promise.resolve('{"error":"Invalid tracking key."}'),
    });
}

test("tracker stays silent about a rejected endpoint response outside debug mode", async () => {
    const { errors } = loadTracker({ fetch: rejectingFetch });

    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(errors.length, 0);
});

test("tracker stays silent about missing configuration outside debug mode", () => {
    const { beacons, errors } = loadTracker({
        attributes: { "data-site-key": null },
    });

    assert.equal(beacons.length, 0);
    assert.equal(errors.length, 0);
});

test("tracker reports a rejected endpoint response in the browser console in debug mode", async () => {
    const { errors } = loadTracker({
        attributes: { "data-debug": "true" },
        fetch: rejectingFetch,
    });

    await new Promise((resolve) => setImmediate(resolve));
    assert.equal(errors.length, 1);
    assert.equal(
        errors[0][0],
        "[Petitstats] Tracking endpoint rejected an event.",
    );
    assert.deepEqual(JSON.parse(JSON.stringify(errors[0][1])), {
        status: 403,
        statusText: "Forbidden",
        response: '{"error":"Invalid tracking key."}',
        event: "pageview",
        endpoint: "http://localhost:8080/track.php",
    });
});

test("tracker explains the local opt-out and does not send an event", () => {
    const { beacons, context } = loadTracker({
        attributes: { "data-debug": "true" },
    });
    context.localStorage.setItem("petitstats_opt_out", "true");
    const logs = [];
    context.console.debug = (...args) => logs.push(args);

    context.petitstats.track("button_click");
    assert.equal(beacons.length, 1, "the custom event must not be sent");
    assert.equal(
        logs[0][0],
        "[Petitstats] Event was not sent because tracking is opted out.",
    );
    assert.deepEqual(JSON.parse(JSON.stringify(logs[0][1])), {
        event: "button_click",
        reason: "local_storage",
        resolution:
            "For this browser profile, run petitstats.optIn() and reload the page.",
    });
});

test("an opt-out saved before the rename still applies, and optIn() clears it", () => {
    const { beacons, context } = loadTracker();
    context.localStorage.setItem("minilytics_opt_out", "true");

    context.petitstats.track("button_click");
    assert.equal(beacons.length, 1, "the custom event must not be sent");

    context.petitstats.optIn();
    assert.equal(context.localStorage.getItem("minilytics_opt_out"), null);
    context.petitstats.track("button_click");
    assert.equal(beacons.length, 2);
});

test("snippets written before the rename can still call window.minilytics", () => {
    const { context } = loadTracker();

    assert.equal(context.minilytics, context.petitstats);
});

// A clickable element carrying the given attributes, as closest() finds it.
function taggedElement(attributes) {
    const element = {
        closest: (selector) =>
            Object.keys(attributes).some((name) => selector.includes(`[${name}]`)) ? element : null,
        hasAttribute: (name) => name in attributes,
        getAttribute: (name) => attributes[name] ?? null,
        attributes: Object.entries(attributes).map(([name, value]) => ({ name, value })),
    };
    return element;
}

for (const prefix of ["data-petitstats-", "data-minilytics-"]) {
    test(`a click on an element tagged with ${prefix}event sends its other attributes`, async () => {
        const { beacons, dispatch } = loadTracker();
        const attributes = { [`${prefix}event`]: "signup_click", [`${prefix}plan`]: "pro", class: "button" };
        const element = taggedElement(attributes);

        dispatch("click", { target: element });
        assert.equal(beacons.length, 2);
        const sent = await payload(beacons[1].body);
        assert.equal(sent.name, "signup_click");
        assert.equal(sent.data.plan, "pro");
        assert.equal(sent.data.class, undefined);
    });
}

test("tracker records downloads of common software installers", async () => {
    const downloadExtensions = [
        "dmg", "pkg", "exe", "msi", "appx", "msix", "deb", "rpm", "AppImage", "apk",
    ];

    for (const extension of downloadExtensions) {
        const { beacons, dispatch } = loadTracker();
        const fileName = `petitstats.${extension}`;
        const link = {
            href: `http://localhost:8080/releases/${fileName}`,
            innerText: "Download Petitstats",
            closest: (selector) => (selector === "a" ? link : null),
        };

        dispatch("click", { target: link });
        assert.equal(beacons.length, 2, `.${extension} should be counted as a download`);
        const event = await payload(beacons[1].body);
        assert.equal(event.name, "file_download");
        assert.equal(event.data.file_name, fileName);
    }
});

test("tracker does not record ordinary links as downloads", () => {
    const { beacons, dispatch } = loadTracker();
    const link = {
        href: "http://localhost:8080/docs/install.html",
        innerText: "Installation guide",
        closest: (selector) => (selector === "a" ? link : null),
    };

    dispatch("click", { target: link });
    assert.equal(beacons.length, 1);
});

test("strict mode sends an event without any identifier despite GPC, and without web storage", async () => {
    const { beacons, context } = loadTracker({
        navigator: { globalPrivacyControl: true },
    });

    assert.equal(beacons.length, 1);
    const event = await payload(beacons[0].body);
    assert.equal(event.data.tracking_mode, "strict");
    assert.equal(event.data.screen, "1440×900");
    assert.equal(event.session_id, null);
    assert.equal("visitor_id" in event, false);
    assert.equal(context.sessionStorage.values.size, 0);
    assert.equal(context.localStorage.values.size, 0);
});

test("enriched mode waits for consent and remains blocked by GPC", async () => {
    const pending = loadTracker({
        attributes: { "data-privacy-mode": "enriched" },
    });
    assert.equal(pending.beacons.length, 0);
    assert.equal(pending.context.petitstats.consent(), true);
    assert.equal(pending.beacons.length, 1);
    const event = await payload(pending.beacons[0].body);
    assert.equal(event.session_id, "00000000000040008000000000000000");
    assert.equal("visitor_id" in event, false);

    const protectedBrowser = loadTracker({
        attributes: { "data-privacy-mode": "enriched" },
        navigator: { globalPrivacyControl: true },
    });
    assert.equal(protectedBrowser.context.petitstats.consent(), false);
    assert.equal(protectedBrowser.beacons.length, 0);
});

test("automated browser with navigator.webdriver is ignored", () => {
    const { beacons, context } = loadTracker({
        attributes: { "data-debug": "true" },
        navigator: { webdriver: true },
    });
    const logs = [];
    context.console.debug = (...args) => logs.push(args);

    assert.equal(
        beacons.length,
        0,
        "auto pageview must not be sent for webdriver",
    );
    context.petitstats.track("bot_event");
    assert.equal(
        beacons.length,
        0,
        "custom events must not be sent for webdriver",
    );
    assert.equal(
        logs[0][0],
        "[Petitstats] Event was not sent because an automated browser was detected.",
    );
    assert.deepEqual(JSON.parse(JSON.stringify(logs[0][1])), {
        event: "bot_event",
        reason: "webdriver",
    });
});

test("page views and events wait for the first trusted interaction", async () => {
    const { beacons, context, interact } = loadTracker({
        attributes: { "data-require-interaction": "true" },
    });
    context.petitstats.track("signup", { plan: "pro" });
    assert.equal(beacons.length, 0);

    interact("keydown", false);
    assert.equal(beacons.length, 0, "synthetic events do not count");

    interact("pointermove");
    assert.equal(beacons.length, 2);
    assert.deepEqual(
        [(await payload(beacons[0].body)).name, (await payload(beacons[1].body)).name],
        ["pageview", "signup"],
    );

    interact("scroll");
    assert.equal(beacons.length, 2, "only the first interaction flushes");
});

test("a page visible for 3 seconds is counted without any interaction", async () => {
    const { beacons, tick } = loadTracker({
        attributes: { "data-require-interaction": "true" },
        document: { visibilityState: "visible" },
    });
    assert.equal(beacons.length, 0);

    tick(3000);
    assert.equal(beacons.length, 1);
    assert.equal((await payload(beacons[0].body)).name, "pageview");
});

test("a prerendered page is only counted once it is shown", async () => {
    const { beacons, context, dispatch, tick } = loadTracker({
        attributes: { "data-require-interaction": "true" },
        document: { visibilityState: "hidden", prerendering: true },
    });
    tick(3000);
    assert.equal(beacons.length, 0, "the timer does not run while prerendering");

    Object.assign(context.document, { visibilityState: "visible", prerendering: false });
    dispatch("prerenderingchange");
    tick(3000);
    assert.equal(beacons.length, 1);
});

test("a page left before interacting is reported, not counted", () => {
    const requests = [];
    const { beacons, dispatch } = loadTracker({
        attributes: { "data-require-interaction": "true" },
        document: { visibilityState: "visible" },
        fetch: (endpoint, init) => {
            requests.push(JSON.parse(init.body));
            return Promise.resolve({ ok: true });
        },
    });

    dispatch("pagehide");
    assert.equal(beacons.length, 0);
    assert.deepEqual(
        requests.map((request) => [request.name, request.data.reason]),
        [["_ml_bot", "no_interaction"]],
    );
});

test("a page never shown is not reported when it is left", () => {
    const requests = [];
    const { dispatch } = loadTracker({
        attributes: { "data-require-interaction": "true" },
        document: { visibilityState: "hidden" },
        fetch: (endpoint, init) => {
            requests.push(JSON.parse(init.body));
            return Promise.resolve({ ok: true });
        },
    });

    dispatch("pagehide");
    assert.deepEqual(requests, []);
});

test("a detected automated browser is reported to the server", async () => {
    const requests = [];
    const { beacons } = loadTracker({
        navigator: { webdriver: true },
        fetch: (endpoint, init) => {
            requests.push({ endpoint, init });
            return Promise.resolve({ ok: true });
        },
    });

    assert.equal(beacons.length, 0);
    assert.equal(requests.length, 1);
    assert.equal(requests[0].endpoint, "http://localhost:8080/track.php");
    assert.deepEqual(JSON.parse(requests[0].init.body), {
        site_id: "demo",
        site_key: "test-write-key",
        name: "_ml_bot",
        data: { reason: "webdriver" },
    });
});

for (const [name, reason, navigator] of [
    ["no languages", "no_languages", { languages: [] }],
    [
        "a desktop Chrome without window.chrome",
        "no_chrome_object",
        { userAgent: "Mozilla/5.0 (X11; Linux x86_64) Chrome/152.0.0.0 Safari/537.36" },
    ],
    [
        "a mobile user agent without touch",
        "mobile_without_touch",
        { userAgent: "Mozilla/5.0 (iPhone; CPU iPhone OS 17_4)", maxTouchPoints: 0 },
    ],
    [
        "a Windows user agent on another platform",
        "platform_mismatch",
        { userAgent: "Mozilla/5.0 (Windows NT 10.0; Win64; x64)", platform: "Linux x86_64" },
    ],
]) {
    test(`a browser with ${name} is reported as inconsistent`, () => {
        const requests = [];
        const { beacons } = loadTracker({
            navigator,
            fetch: (endpoint, init) => {
                requests.push(JSON.parse(init.body));
                return Promise.resolve({ ok: true });
            },
        });

        assert.equal(beacons.length, 0);
        assert.equal(requests[0].data.reason, reason);
    });
}

test("a regular browser is not reported", () => {
    const names = [];
    loadTracker({
        navigator: {
            languages: ["en-US"],
            platform: "Linux x86_64",
            userAgent: "Mozilla/5.0 (X11; Linux x86_64) Gecko/20100101 Firefox/130.0",
            maxTouchPoints: 0,
        },
        fetch: (endpoint, init) => {
            names.push(JSON.parse(init.body).name);
            return Promise.resolve({ ok: true });
        },
    });

    assert.deepEqual(names, ["pageview"]);
});

const FRENCH_IPHONE =
    "Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1";
const LINUX_CHROME =
    "Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36";

// A WebGL context reporting the given renderer.
function webgl(renderer) {
    return {
        createElement: () => ({
            getContext: () => ({
                RENDERER: 7937,
                getExtension: (name) =>
                    name === "WEBGL_debug_renderer_info"
                        ? { UNMASKED_RENDERER_WEBGL: 37446 }
                        : null,
                getParameter: (key) => (key === 37446 ? renderer : "WebKit WebGL"),
            }),
        }),
    };
}

function botReports(options) {
    const requests = [];
    const loaded = loadTracker({
        ...options,
        fetch: (endpoint, init) => {
            requests.push(JSON.parse(init.body));
            return Promise.resolve({ ok: true });
        },
    });
    return { ...loaded, requests };
}

test("headless Chrome naming itself in its client hints is reported", () => {
    const { requests } = botReports({
        navigator: {
            userAgent: LINUX_CHROME,
            userAgentData: { brands: [{ brand: "HeadlessChrome", version: "142" }] },
        },
        window: { chrome: {} },
    });
    assert.deepEqual(requests.map((r) => [r.name, r.data.reason]), [["_ml_bot", "headless_brand"]]);
});

test("a desktop page shown without a window is reported", () => {
    const { requests } = botReports({
        navigator: { userAgent: LINUX_CHROME },
        document: { visibilityState: "visible" },
        window: { chrome: {}, outerWidth: 0, outerHeight: 0 },
    });
    assert.deepEqual(requests.map((r) => [r.name, r.data.reason]), [["_ml_bot", "no_window"]]);
});

test("a phone in-app browser reporting no window is still counted", () => {
    const { requests } = botReports({
        navigator: { userAgent: FRENCH_IPHONE, maxTouchPoints: 5 },
        document: { visibilityState: "visible" },
        window: { outerWidth: 0, outerHeight: 0 },
    });
    assert.deepEqual(requests.map((r) => r.name), ["pageview"]);
});

test("the page view says whether an interaction or time on screen confirmed it", async () => {
    const touched = loadTracker({
        attributes: { "data-require-interaction": "true" },
    });
    touched.interact("touchstart");
    assert.equal((await payload(touched.beacons[0].body)).data._ml_confirm, "interaction");

    const idle = loadTracker({
        attributes: { "data-require-interaction": "true" },
        document: { visibilityState: "visible" },
    });
    idle.tick(3000);
    assert.equal((await payload(idle.beacons[0].body)).data._ml_confirm, "visible");
});

test("the page language is sent to compare it with the browser's", async () => {
    const { beacons } = loadTracker({
        document: { documentElement: { lang: "fr", getAttribute: () => null } },
    });
    assert.equal((await payload(beacons[0].body)).data.page_lang, "fr");
});

test("a software WebGL renderer and missing plugins are sent as weak signals", async () => {
    const { beacons } = loadTracker({
        navigator: { userAgent: LINUX_CHROME, plugins: [] },
        document: webgl("ANGLE (Google, Vulkan 1.3.0 (SwiftShader Device (Subzero)), SwiftShader driver)"),
        window: { chrome: {} },
    });
    assert.equal(beacons.length, 1, "weak signals alone do not stop the page view");
    assert.equal((await payload(beacons[0].body)).data._ml_signals, "no_plugins,software_gl");
});

test("a real GPU sends no weak signal", async () => {
    const { beacons } = loadTracker({
        navigator: { userAgent: LINUX_CHROME, plugins: [1, 2, 3, 4, 5] },
        document: webgl("ANGLE (Intel, Mesa Intel(R) UHD Graphics 620, OpenGL 4.6)"),
        window: { chrome: {} },
    });
    assert.equal("_ml_signals" in (await payload(beacons[0].body)).data, false);
});

test("a French iPhone visitor who scrolls is counted with nothing suspicious", async () => {
    const { interact, requests } = botReports({
        attributes: { "data-require-interaction": "true" },
        navigator: { userAgent: FRENCH_IPHONE, language: "fr-FR", maxTouchPoints: 5, plugins: [] },
        document: {
            visibilityState: "visible",
            documentElement: { lang: "fr", getAttribute: () => null },
            ...webgl("Apple GPU"),
        },
    });
    interact("scroll");

    assert.deepEqual(requests.map((r) => r.name), ["pageview"], "nothing reported as a bot");
    const data = requests[0].data;
    assert.equal(data._ml_confirm, "interaction");
    assert.equal(data.language, "fr-FR");
    assert.equal(data.page_lang, "fr");
    assert.equal("_ml_signals" in data, false, "phones are not probed");
});

// A single-page app: history calls change the address like a browser does.
function loadSinglePageApp(options = {}) {
    const location = {
        href: "http://localhost:8080/magasins",
        hostname: "localhost",
        pathname: "/magasins",
        search: "",
    };
    const go = (url) => {
        const u = new URL(url, location.href);
        Object.assign(location, {
            href: u.href,
            pathname: u.pathname,
            search: u.search,
        });
    };
    const history = {
        pushState: (_state, _title, url) => go(url),
        replaceState: (_state, _title, url) => go(url),
    };
    const loaded = loadTracker({
        ...options,
        window: { location, history, ...options.window },
    });
    // Lets a page view waiting for its new title give up waiting.
    const settle = () => {
        for (let poll = 0; poll <= 20; poll++) loaded.tick(50);
    };
    const sent = async () =>
        Promise.all(
            loaded.beacons.map(async (beacon) => await payload(beacon.body)),
        );
    const views = async () => {
        settle();
        return (await sent())
            .filter((event) => event.name === "pageview")
            .map((event) => event.data.path);
    };
    return { ...loaded, go, sent, settle, views };
}

test("a page view after a pushState carries the new page's title, set after the address", async () => {
    const { beacons, context, sent, tick } = loadSinglePageApp({
        document: { title: "Tes magasins" },
    });

    context.history.pushState(null, "", "/promos/carrefour/foie-gras");
    assert.equal(beacons.length, 1);
    context.document.title = "Promo foie gras Carrefour";
    tick(50);

    const [, view] = await sent();
    assert.equal(view.data.path, "/promos/carrefour/foie-gras");
    assert.equal(view.data.title, "Promo foie gras Carrefour");
});

test("a page keeping the title of the previous one is counted after a second", async () => {
    const { beacons, context, sent, tick } = loadSinglePageApp({
        document: { title: "TrouveTaPromo" },
    });

    context.history.pushState(null, "", "/magasins/paris");
    for (let poll = 0; poll < 19; poll++) tick(50);
    assert.equal(beacons.length, 1);
    tick(50);

    const [, view] = await sent();
    assert.equal(view.data.path, "/magasins/paris");
    assert.equal(view.data.title, "TrouveTaPromo");
});

test("an event sent before the new title comes after the page view", async () => {
    const { context, sent } = loadSinglePageApp();

    context.history.pushState(null, "", "/mes-produits");
    context.petitstats.track("guide-ouvert");

    const events = await sent();
    assert.deepEqual(
        events.map((event) => [event.name, event.data.path]),
        [
            ["pageview", "/magasins"],
            ["pageview", "/mes-produits"],
            ["guide-ouvert", "/mes-produits"],
        ],
    );
});

test("a page left before its title changes is counted under its own address", async () => {
    const { context, dispatch, sent } = loadSinglePageApp();

    context.history.pushState(null, "", "/promos/leclerc");
    context.history.pushState(null, "", "/promos/leclerc/poisson");
    // The tab is hidden before the title changes, then closed.
    context.document.hidden = true;
    dispatch("visibilitychange");

    assert.deepEqual(
        (await sent())
            .filter((event) => event.name === "pageview")
            .map((event) => event.data.path),
        ["/magasins", "/promos/leclerc", "/promos/leclerc/poisson"],
    );
});

test("a replaceState keeping the same path is not a page view", async () => {
    const { context, views } = loadSinglePageApp();

    context.history.replaceState(null, "", "/magasins?rayon=5");
    context.history.replaceState(null, "", "/magasins?rayon=10");
    context.history.replaceState(null, "", "/magasins");

    assert.deepEqual(await views(), ["/magasins"]);
});

test("a replaceState to another path is a page view", async () => {
    const { context, views } = loadSinglePageApp();

    context.history.replaceState(null, "", "/magasins/paris");

    assert.deepEqual(await views(), ["/magasins", "/magasins/paris"]);
});

test("a pushState to the same path with other parameters is a page view", async () => {
    const { context, views } = loadSinglePageApp();

    context.history.pushState(null, "", "/magasins?rayon=5");

    assert.deepEqual(await views(), ["/magasins", "/magasins"]);
});

test("after a replaceState on the same path, going back or pushing that address is counted once", async () => {
    const { context, dispatch, go, views } = loadSinglePageApp();

    context.history.replaceState(null, "", "/magasins?rayon=5");
    // Pushing the address already shown is not a new page.
    context.history.pushState(null, "", "/magasins?rayon=5");
    assert.deepEqual(await views(), ["/magasins"]);

    context.history.pushState(null, "", "/contact");
    // Back to the store list, as the slider left it.
    go("/magasins?rayon=5");
    dispatch("popstate");
    assert.deepEqual(await views(), ["/magasins", "/contact", "/magasins"]);
});

test("popstate and hashchange still count a page whose address changed", async () => {
    const { dispatch, go, views } = loadSinglePageApp();

    go("/magasins?rayon=5");
    dispatch("popstate");
    dispatch("popstate");
    go("/magasins?rayon=10");
    dispatch("hashchange");

    assert.deepEqual(await views(), ["/magasins", "/magasins", "/magasins"]);
});

test("a replaceState before the first page view is sent leaves it as it was", async () => {
    const { beacons, context, interact, views } = loadSinglePageApp({
        attributes: { "data-require-interaction": "true" },
        window: {
            location: {
                href: "http://localhost:8080/magasins?utm_source=news",
                hostname: "localhost",
                pathname: "/magasins",
                search: "?utm_source=news",
            },
        },
    });

    context.history.replaceState(null, "", "/magasins?utm_source=news&rayon=5");
    interact();

    assert.deepEqual(await views(), ["/magasins"]);
    const first = await payload(beacons[0].body);
    assert.equal(first.data.utm_source, "news");
});
