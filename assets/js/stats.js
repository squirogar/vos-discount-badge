/*
 * VOS Discount Badge click analytics.
 *
 * - Session: anonymous first-party cookie with a random ID that is renewed with every activity
 *   (expires after 30 minutes of inactivity). The session state (which keys have already been
 *   reported) lives in localStorage.
 * - View: when the page loads (and when new content arrives) the keys of the badges and ribbons
 *   present ([data-vos-key]) are reported, once per session.
 * - Click: a click on any link of a product card with a badge or ribbon (image
 *   or title, not the cart buttons) reports that card's keys; the first one in
 *   the session for each key is flagged as "first" in order to count sessions with a click.
 *
 * Events are sent with navigator.sendBeacon (it survives navigation).
 */
(function () {
	'use strict';

	var cfg = window.vosDbStats;
	if (!cfg || !cfg.endpoint) {
		return;
	}

	var COOKIE = 'vos_db_sid';
	var STORE = 'vos_db_s';
	var TTL = parseInt(cfg.ttl, 10) || 1800;
	var CART_BUTTONS = '.add_to_cart_button, .ajax_add_to_cart, .single_add_to_cart_button, .wc-block-components-product-button__button, .wp-block-button__link.add_to_cart_button';

	/* ---------- Session ---------- */

	function readCookie() {
		var match = document.cookie.match(/(?:^|;\s*)vos_db_sid=([^;]*)/);
		return match ? decodeURIComponent(match[1]) : '';
	}

	function writeCookie(value) {
		document.cookie =
			COOKIE + '=' + encodeURIComponent(value) +
			'; max-age=' + TTL + '; path=/; SameSite=Lax' +
			(window.location.protocol === 'https:' ? '; Secure' : '');
	}

	function randomId() {
		var bytes;
		try {
			bytes = new Uint8Array(12);
			(window.crypto || window.msCrypto).getRandomValues(bytes);
		} catch (e) {
			bytes = [];
			for (var i = 0; i < 12; i++) {
				bytes.push(Math.floor(Math.random() * 256));
			}
		}
		var out = '';
		for (var j = 0; j < bytes.length; j++) {
			out += ('0' + bytes[j].toString(16)).slice(-2);
		}
		return out;
	}

	function loadState() {
		try {
			var state = JSON.parse(window.localStorage.getItem(STORE) || 'null');
			return state && typeof state === 'object' ? state : null;
		} catch (e) {
			return null;
		}
	}

	function saveState() {
		try {
			window.localStorage.setItem(STORE, JSON.stringify(state));
			return true;
		} catch (e) {
			return false;
		}
	}

	var sid = readCookie();
	var state = loadState();
	if (!sid || !state || state.sid !== sid) {
		// New session (no cookie, expired, or with the state of another session).
		sid = randomId();
		state = { sid: sid, seen: {}, clicked: {} };
	}
	state.seen = state.seen || {};
	state.clicked = state.clicked || {};

	writeCookie(sid);
	// Without cookies or localStorage the session cannot be delimited: nothing is measured,
	// so as not to inflate the numbers by counting every page as a new session.
	if (readCookie() !== sid || !saveState()) {
		return;
	}

	function touch() {
		writeCookie(sid);
		saveState();
	}

	/* ---------- Sending ---------- */

	function send(payload) {
		var body = JSON.stringify(payload);

		if (navigator.sendBeacon) {
			try {
				var blob = new Blob([body], { type: 'text/plain;charset=UTF-8' });
				if (navigator.sendBeacon(cfg.endpoint, blob)) {
					return;
				}
			} catch (e) {
				/* fall back to fetch */
			}
		}

		if (window.fetch) {
			window.fetch(cfg.endpoint, {
				method: 'POST',
				body: body,
				headers: { 'Content-Type': 'text/plain;charset=UTF-8' },
				keepalive: true,
				credentials: 'omit'
			}).catch(function () {});
		}
	}

	/* ---------- Views ---------- */

	function keysIn(root) {
		var found = {};
		var nodes = root.querySelectorAll('[data-vos-key]');
		for (var i = 0; i < nodes.length; i++) {
			found[nodes[i].getAttribute('data-vos-key')] = true;
		}
		return Object.keys(found);
	}

	function reportViews() {
		var fresh = keysIn(document).filter(function (key) {
			return !state.seen[key];
		});
		if (!fresh.length) {
			return;
		}

		fresh.forEach(function (key) {
			state.seen[key] = 1;
		});
		touch();
		send({ t: 'view', k: fresh });
	}

	/* ---------- Clicks ---------- */

	// Product card: the closest ancestor of the link that contains a badge or ribbon.
	// A card has at most one badge and one ribbon; if there are more, the ancestor is a
	// container of several products and the click cannot be attributed.
	function findCard(link) {
		var node = link;
		for (var depth = 0; node && node !== document.body && depth < 12; depth++) {
			var count = node.querySelectorAll ? node.querySelectorAll('[data-vos-key]').length : 0;
			if (node.hasAttribute && node.hasAttribute('data-vos-key')) {
				count += 1;
			}
			if (count > 0) {
				return count <= 2 ? node : null;
			}
			node = node.parentNode;
		}
		return null;
	}

	function onClick(event) {
		var target = event.target;
		if (!target || !target.closest) {
			return;
		}

		var link = target.closest('a[href]');
		if (!link || link.matches(CART_BUTTONS) || target.closest(CART_BUTTONS)) {
			return;
		}

		var href = link.getAttribute('href') || '';
		if (href.charAt(0) === '#' || /^javascript:/i.test(href)) {
			return;
		}

		var card = findCard(link);
		if (!card) {
			return;
		}

		var keys = keysIn(card);
		if (card.hasAttribute('data-vos-key') && keys.indexOf(card.getAttribute('data-vos-key')) === -1) {
			keys.push(card.getAttribute('data-vos-key'));
		}
		if (!keys.length) {
			return;
		}

		var first = keys.filter(function (key) {
			return !state.clicked[key];
		});
		first.forEach(function (key) {
			state.clicked[key] = 1;
		});

		touch();
		send({ t: 'click', k: keys, f: first });
	}

	/* ---------- Startup ---------- */

	document.addEventListener('click', onClick, true);

	function start() {
		reportViews();

		// Content that arrives later (AJAX filters, infinite scroll).
		if (window.MutationObserver && document.body) {
			var timer = null;
			new MutationObserver(function () {
				window.clearTimeout(timer);
				timer = window.setTimeout(reportViews, 400);
			}).observe(document.body, { childList: true, subtree: true });
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', start);
	} else {
		start();
	}
})();
