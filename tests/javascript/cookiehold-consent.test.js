const assert = require('node:assert/strict');
const fs = require('node:fs');
const test = require('node:test');
const vm = require('node:vm');

const trackerBundles = {
    source: [
        'assets/dev/javascript/user-tracker.js',
        'assets/dev/javascript/event-tracker.js',
        'assets/dev/javascript/tracker.js',
    ],
    built: ['assets/js/tracker.js'],
};

function loadCookieHoldTracker(files, options = {}) {
    const documentListeners = {};
    const timers = [];
    let hits = 0;
    let statisticsGranted = Boolean(options.granted);

    class FakeXMLHttpRequest {
        open() {}
        setRequestHeader() {}
        send() { hits++; }
    }

    const context = {
        location: {href: 'https://example.test/', pathname: '/', search: '', host: 'example.test'},
        history: {pushState() {}, replaceState() {}},
        navigator: {},
        document: {
            cookie: '',
            readyState: options.readyState || 'loading',
            prerendering: false,
            referrer: '',
            addEventListener(type, callback) {
                (documentListeners[type] ||= []).push(callback);
            },
            getElementById() { return null; },
            querySelectorAll() { return []; },
        },
        addEventListener() {},
        removeEventListener() {},
        console: {log() {}, warn() {}, error() {}},
        TextEncoder,
        URLSearchParams,
        URL,
        XMLHttpRequest: FakeXMLHttpRequest,
        btoa: value => Buffer.from(value, 'binary').toString('base64'),
        fetch: async () => ({ok: true}),
        setTimeout(callback) {
            const id = timers.length + 1;
            timers.push({id, callback, cleared: false});
            return id;
        },
        clearTimeout(id) {
            const entry = timers.find(item => item.id === id);
            if (entry) {
                entry.cleared = true;
            }
        },
        WP_Statistics_Tracker_Object: {
            option: {
                consentIntegration: {name: 'cookiehold', status: {}},
                dntEnabled: false,
                isPreview: false,
                bypassAdBlockers: false,
            },
            hitParams: {endpoint: 'hit'},
            requestUrl: 'https://example.test',
            ajaxUrl: 'https://example.test/ajax',
            isLegacyEventLoaded: false,
        },
    };

    if (!options.missingApi) {
        context.cookiehold = options.throwOnGranted
            ? {granted() { throw new Error('corrupt state'); }}
            : {granted(category) { return category === 'statistics' && statisticsGranted; }};
    }

    context.window = context;
    vm.createContext(context);

    for (const file of files) {
        vm.runInContext(fs.readFileSync(file, 'utf8'), context, {filename: file});
    }

    return {
        context,
        dispatch(type, detail = {}) {
            for (const callback of documentListeners[type] || []) {
                callback({type, detail});
            }
        },
        getHits() { return hits; },
        setGranted(value) { statisticsGranted = Boolean(value); },
        attachApi(granted) {
            statisticsGranted = Boolean(granted);
            context.cookiehold = {
                granted(category) { return category === 'statistics' && statisticsGranted; },
            };
        },
        runNextTimer() {
            const next = timers.find(item => !item.cleared && !item.ran);
            if (next) {
                next.ran = true;
                next.callback();
            }
        },
    };
}

for (const [bundle, files] of Object.entries(trackerBundles)) {
    test(`${bundle} CookieHold tracker records nothing before consent and starts on accept`, () => {
        const tracker = loadCookieHoldTracker(files, {granted: false});
        tracker.dispatch('DOMContentLoaded');
        assert.equal(tracker.getHits(), 0);

        tracker.setGranted(true);
        tracker.dispatch('cookiehold:change', {method: 'accept'});
        assert.equal(tracker.getHits(), 1);
    });

    test(`${bundle} CookieHold tracker records immediately for a returning visitor who already accepted`, () => {
        const tracker = loadCookieHoldTracker(files, {granted: true});
        tracker.dispatch('DOMContentLoaded');
        assert.equal(tracker.getHits(), 1);
    });

    test(`${bundle} CookieHold tracker stops SPA hits when another tab syncs a rejection`, () => {
        const tracker = loadCookieHoldTracker(files, {granted: true});
        tracker.dispatch('DOMContentLoaded');
        assert.equal(tracker.getHits(), 1);

        tracker.setGranted(false);
        tracker.dispatch('cookiehold:change', {method: 'sync'});

        tracker.context.location.href = 'https://example.test/next';
        tracker.context.location.pathname = '/next';
        tracker.context.history.pushState({}, '', '/next');
        assert.equal(tracker.getHits(), 1);
    });

    test(`${bundle} CookieHold tracker starts once on async opt-out region resolution without double-firing`, () => {
        const tracker = loadCookieHoldTracker(files, {granted: false});
        tracker.dispatch('DOMContentLoaded');
        assert.equal(tracker.getHits(), 0);

        // CookieHold resolves an opt-out region (e.g. US) and fires signal then region.
        tracker.setGranted(true);
        tracker.dispatch('cookiehold:signal');
        tracker.dispatch('cookiehold:region');
        assert.equal(tracker.getHits(), 1);
    });

    test(`${bundle} CookieHold tracker ignores repeated events with no state change`, () => {
        const tracker = loadCookieHoldTracker(files, {granted: false});
        tracker.dispatch('DOMContentLoaded');

        tracker.dispatch('cookiehold:change', {method: 'reject'});
        assert.equal(tracker.getHits(), 0);
    });

    test(`${bundle} CookieHold tracker fails closed when window.cookiehold.granted throws`, () => {
        const tracker = loadCookieHoldTracker(files, {throwOnGranted: true});
        tracker.dispatch('DOMContentLoaded');
        assert.equal(tracker.getHits(), 0);
    });

    test(`${bundle} CookieHold tracker polls when window.cookiehold loads after DOMContentLoaded`, () => {
        const tracker = loadCookieHoldTracker(files, {missingApi: true});
        tracker.dispatch('DOMContentLoaded');
        assert.equal(tracker.getHits(), 0);

        tracker.attachApi(true);
        tracker.runNextTimer();
        assert.equal(tracker.getHits(), 1);
    });
}
