/* Veltron Commerce — Lightweight Growth Engine (Deferred Vanilla JS, 0 jQuery deps) */
(function () {
	'use strict';

	var cfg = window.wspGrowthData || {};

	function refreshRuntimeCfg() {
		if (window.wspGrowthData && window.wspGrowthData.ajaxUrl) {
			cfg = window.wspGrowthData;
		}
		return cfg;
	}

	var HIST_KEY = 'wsp_aff_history_v1';
	var NUDGE_TS_KEY = 'wsp_nudge_last_ts';
	var SESS_SEEN_KEY = 'wsp_nudge_sess_done';
	var GUEST_EMAIL_KEY = 'wsp_pda_guest_email';
	var WL_SYNC_KEY = 'wsp_wl_synced_ids_v1';
	var BEH_SENT_KEY = 'wsp_beh_sent_ids_v1';
	var nudgeShownThisPage = false;
	var recentSyncStamp = {};

	function readHist() {
		try {
			var raw = localStorage.getItem(HIST_KEY);
			var parsed = raw ? JSON.parse(raw) : null;
			if (parsed && typeof parsed === 'object') {
				return {
					cats: Array.isArray(parsed.cats) ? parsed.cats : [],
					excludedCats: Array.isArray(parsed.excludedCats) ? parsed.excludedCats : [],
					prods: Array.isArray(parsed.prods) ? parsed.prods : [],
					catWeights: (parsed.catWeights && typeof parsed.catWeights === 'object') ? parsed.catWeights : {},
					lastVisit: Number(parsed.lastVisit || 0),
					prevProds: Array.isArray(parsed.prevProds) ? parsed.prevProds : []
				};
			}
		} catch (e) {}
		return { cats: [], excludedCats: [], prods: [], catWeights: {}, lastVisit: 0, prevProds: [] };
	}

	function serializeWeights(wObj) {
		var keys = Object.keys(wObj || {}).sort(function (a, b) {
			return (wObj[b] || 0) - (wObj[a] || 0);
		}).slice(0, 12);
		return keys.map(function (k) { return k + ':' + Math.min(200, parseInt(wObj[k], 10) || 1); }).join(',');
	}

	function writeHist(h) {
		var excl = Array.isArray(h.excludedCats) ? h.excludedCats.map(function (x) { return parseInt(x, 10); }).filter(function (n) { return n > 0; }) : [];
		h.excludedCats = excl;
		var sortedCats = Object.keys(h.catWeights || {}).sort(function (a, b) {
			return (h.catWeights[b] || 0) - (h.catWeights[a] || 0);
		}).map(function (k) { return parseInt(k, 10); }).filter(function (n) { return n > 0 && excl.indexOf(n) === -1; });
		if (sortedCats.length) {
			h.cats = sortedCats.slice(0, 12);
		} else {
			h.cats = (h.cats || []).filter(function (c) { return excl.indexOf(parseInt(c, 10)) === -1; });
		}
		try {
			localStorage.setItem(HIST_KEY, JSON.stringify(h));
		} catch (e) {}
		try {
			document.cookie = 'wsp_aff_cats=' + h.cats.slice(0, 10).join(',') + ';path=/;max-age=2592000;SameSite=Lax';
			document.cookie = 'wsp_aff_last=' + h.prods.slice(0, 10).join(',') + ';path=/;max-age=2592000;SameSite=Lax';
			document.cookie = 'wsp_aff_excl_cats=' + excl.slice(0, 20).join(',') + ';path=/;max-age=2592000;SameSite=Lax';
			var wtStr = serializeWeights(h.catWeights);
			document.cookie = 'wsp_aff_cat_weights=' + wtStr + ';path=/;max-age=2592000;SameSite=Lax';
		} catch (e) {}
	}

	function bumpCatWeight(h, catId, delta) {
		var cid = parseInt(catId, 10);
		if (!cid || cid <= 0) return;
		if (Array.isArray(h.excludedCats)) {
			h.excludedCats = h.excludedCats.filter(function (x) { return parseInt(x, 10) !== cid; });
		}
		if (!h.catWeights) h.catWeights = {};
		h.catWeights[String(cid)] = Math.min(200, (parseInt(h.catWeights[String(cid)], 10) || 0) + (delta || 1));
		h.cats = pushUnique(h.cats, cid, 12);
	}

	function pushUnique(arr, val, max) {
		var n = parseInt(val, 10);
		if (!n || n <= 0) return arr;
		var out = [n];
		for (var i = 0; i < arr.length && out.length < max; i++) {
			if (parseInt(arr[i], 10) !== n) out.push(parseInt(arr[i], 10));
		}
		return out;
	}

	function parseJsonTextSafe(rawText) {
		var txt = String(rawText || '').trim();
		if (!txt) return null;
		try {
			return JSON.parse(txt);
		} catch (e) {
			var firstBrace = txt.indexOf('{');
			var lastBrace = txt.lastIndexOf('}');
			if (firstBrace !== -1 && lastBrace > firstBrace) {
				try {
					return JSON.parse(txt.slice(firstBrace, lastBrace + 1));
				} catch (e2) {}
			}
			return null;
		}
	}

	function postAjax(action, fields, cb) {
		refreshRuntimeCfg();
		var primaryUrl = cfg.ajaxUrl || cfg.fallbackAjaxUrl || '/wp-admin/admin-ajax.php';
		var fallbackUrl = cfg.fallbackAjaxUrl || '';
		if (fields && fields.page_lang && primaryUrl.indexOf('lang=') !== -1) {
			primaryUrl = primaryUrl.replace(/([?&])lang=[^&]*/i, '$1lang=' + encodeURIComponent(fields.page_lang));
		}

		function sendTo(targetUrl, allowFallback) {
			var fd = new FormData();
			fd.append('action', action);
			if (cfg.nonce) fd.append('nonce', cfg.nonce);
			Object.keys(fields || {}).forEach(function (k) {
				fd.append(k, fields[k]);
			});
			fetch(targetUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function (r) {
					return r.text().then(function (txt) {
						return { ok: r.ok, parsed: parseJsonTextSafe(txt) };
					});
				})
				.then(function (out) {
					if (out && out.ok && out.parsed && typeof out.parsed === 'object') {
						if (cb) cb(out.parsed);
						return;
					}
					if (allowFallback && fallbackUrl && fallbackUrl !== targetUrl) {
						sendTo(fallbackUrl, false);
						return;
					}
					if (cb) cb((out && out.parsed) || { success: false });
				})
				.catch(function () {
					if (allowFallback && fallbackUrl && fallbackUrl !== targetUrl) {
						sendTo(fallbackUrl, false);
						return;
					}
					if (cb) cb({ success: false });
				});
		}

		sendTo(primaryUrl, true);
	}

	// 1. Track weighted browsing history & detect return-visit window (> 20 min since last visit)
	var hist = readHist();
	var nowSec = Math.floor(Date.now() / 1000);
	var isReturnVisit = hist.lastVisit > 0 && (nowSec - hist.lastVisit) >= 1200 && hist.prods.length > 0;
	if (isReturnVisit && !hist.prevProds.length) {
		hist.prevProds = hist.prods.slice(0, 6);
	}

	var curProd = parseInt(cfg.productId || 0, 10);
	var curCats = Array.isArray(cfg.catIds) ? cfg.catIds : [];
	var catDelta = parseInt(cfg.isCategory || 0, 10) === 1 ? 4 : (curProd > 0 ? 3 : 2);
	if (curProd > 0) hist.prods = pushUnique(hist.prods, curProd, 10);
	for (var ci = 0; ci < curCats.length; ci++) {
		bumpCatWeight(hist, curCats[ci], catDelta);
	}
	hist.lastVisit = nowSec;
	writeHist(hist);

	// 2. Universal Wishlist Analytics Sync (Veltron Commerce, WoodMart, YITH, TI, WPC)
	function getGuestToken() {
		try {
			var t = localStorage.getItem('wsp_guest_sig_tok');
			if (!t) {
				t = 'g_' + Math.random().toString(36).slice(2, 12) + Date.now().toString(36);
				localStorage.setItem('wsp_guest_sig_tok', t);
			}
			return t;
		} catch (e) {
			return '';
		}
	}

	window.wspSyncWishlistSignal = function (productId, active) {
		var pid = parseInt(productId, 10);
		if (!pid || !parseInt(cfg.pdaEnabled || 1, 10)) return;
		var nowMs = Date.now();
		if (recentSyncStamp[pid] && (nowMs - recentSyncStamp[pid]) < 600) return;
		recentSyncStamp[pid] = nowMs;

		if (active) {
			var h = readHist();
			h.prods = pushUnique(h.prods, pid, 10);
			if (pid === curProd && curCats.length) {
				for (var c = 0; c < curCats.length; c++) bumpCatWeight(h, curCats[c], 5);
			}
			writeHist(h);
		}

		postAjax('wsp_track_product_signal', {
			product_id: pid,
			signal_type: 'wishlist',
			state: active ? 'add' : 'remove',
			guest_token: getGuestToken(),
			lang: cfg.lang || 'en'
		});
	};

	function recordBehaviorSignal(productId, source) {
		var pid = parseInt(productId, 10);
		if (!pid || !parseInt(cfg.pdaEnabled || 1, 10)) return;
		try {
			var seen = JSON.parse(sessionStorage.getItem(BEH_SENT_KEY) || '{}');
			var key = source + '_' + pid;
			if (seen[key]) return;
			seen[key] = 1;
			sessionStorage.setItem(BEH_SENT_KEY, JSON.stringify(seen));
		} catch (e) {}

		postAjax('wsp_track_product_signal', {
			product_id: pid,
			signal_type: 'behavior',
			source: source || 'view',
			guest_token: getGuestToken(),
			lang: cfg.lang || 'en'
		});
	}

	function readCookie(name) {
		var m = document.cookie.match(new RegExp('(?:^|;\\s*)' + name + '=([^;]*)'));
		return m ? decodeURIComponent(m[1]) : '';
	}

	// Sync WoodMart/AuraShop/WPC cookie or localStorage wishlists into SQL once per session.
	function syncStoredWishlists() {
		if (!parseInt(cfg.pdaEnabled || 1, 10)) return;
		var ids = [];
		try {
			var localWl = JSON.parse(localStorage.getItem('aurashop_wishlist') || '[]');
			if (Array.isArray(localWl)) {
				localWl.forEach(function (v) { if (parseInt(v, 10) > 0) ids.push(parseInt(v, 10)); });
			}
		} catch (e) {}
		['woodmart_wishlist_products', 'woosw_products'].forEach(function (ck) {
			var raw = readCookie(ck);
			if (!raw) return;
			try {
				var parsed = JSON.parse(raw);
				if (Array.isArray(parsed)) {
					parsed.forEach(function (item) {
						var val = typeof item === 'object' ? (item.id || item.product_id || 0) : item;
						if (parseInt(val, 10) > 0) ids.push(parseInt(val, 10));
					});
				} else if (parsed && typeof parsed === 'object') {
					Object.keys(parsed).forEach(function (k) {
						if (parseInt(k, 10) > 0) ids.push(parseInt(k, 10));
					});
				}
			} catch (e) {
				raw.split(',').forEach(function (part) {
					if (parseInt(part, 10) > 0) ids.push(parseInt(part, 10));
				});
			}
		});
		if (!ids.length) return;
		var synced = {};
		try { synced = JSON.parse(sessionStorage.getItem(WL_SYNC_KEY) || '{}'); } catch (e) {}
		var queue = [];
		ids.forEach(function (id) {
			if (!synced[id]) {
				synced[id] = 1;
				queue.push(id);
			}
		});
		if (!queue.length) return;
		try { sessionStorage.setItem(WL_SYNC_KEY, JSON.stringify(synced)); } catch (e) {}
		queue.slice(0, 6).forEach(function (pid) {
			window.wspSyncWishlistSignal(pid, true);
		});
	}

	// Track meaningful engagement view on single product pages (for cached guest views as well)
	if (curProd > 0 && parseInt(cfg.isProduct || 0, 10) === 1 && !parseInt(cfg.isLoggedIn || 0, 10)) {
		setTimeout(function () {
			recordBehaviorSignal(curProd, 'view');
		}, 1800);
	}

	function extractProductIdFromEl(el) {
		if (!el) return 0;
		var attrs = ['data-product-id', 'data-product_id', 'data-id', 'data-as-wishlist', 'data-wsp-pid'];
		for (var i = 0; i < attrs.length; i++) {
			var v = el.getAttribute && el.getAttribute(attrs[i]);
			if (v && parseInt(v, 10) > 0) return parseInt(v, 10);
		}
		var href = el.getAttribute ? (el.getAttribute('href') || '') : '';
		var hm = href.match(/(?:add_to_wishlist|remove_from_wishlist|product_id)=(\d+)/);
		if (hm && parseInt(hm[1], 10) > 0) return parseInt(hm[1], 10);

		var card = el.closest ? el.closest('.product, .wd-product, li.product, .wsp-pers-card, .as-card') : null;
		if (card) {
			for (var j = 0; j < attrs.length; j++) {
				var cv = card.getAttribute(attrs[j]);
				if (cv && parseInt(cv, 10) > 0) return parseInt(cv, 10);
			}
			var cm = (card.className || '').match(/\bpost-(\d+)\b/);
			if (cm && parseInt(cm[1], 10) > 0) return parseInt(cm[1], 10);
			var addBtn = card.querySelector('[data-product_id], [data-product-id], input[name="add-to-cart"]');
			if (addBtn) {
				var abv = addBtn.getAttribute('data-product_id') || addBtn.getAttribute('data-product-id') || addBtn.value;
				if (abv && parseInt(abv, 10) > 0) return parseInt(abv, 10);
			}
		}
		if (curProd > 0 && el.closest && el.closest('.summary, .wd-single-wishlist, .product-type-simple, .product-type-variable')) {
			return curProd;
		}
		return 0;
	}

	// Listen for clicks across Veltron Commerce & third-party themes (WoodMart, YITH, TI, WPC)
	document.addEventListener('click', function (ev) {
		var t = ev.target;
		if (!t || !t.closest) return;

		// A. Personalized Carousel internal wishlist toggle
		var wBtn = t.closest('.wsp-pers-wish[data-as-wishlist]');
		if (wBtn) {
			ev.preventDefault();
			var pid = parseInt(wBtn.getAttribute('data-as-wishlist') || 0, 10);
			var active = !wBtn.classList.contains('is-active');
			wBtn.classList.toggle('is-active', active);
			try {
				var wl = JSON.parse(localStorage.getItem('aurashop_wishlist') || '[]');
				if (!Array.isArray(wl)) wl = [];
				var idx = wl.indexOf(String(pid));
				if (active && idx === -1) wl.push(String(pid));
				if (!active && idx !== -1) wl.splice(idx, 1);
				localStorage.setItem('aurashop_wishlist', JSON.stringify(wl));
			} catch (e) {}
			window.wspSyncWishlistSignal(pid, active);
			return;
		}

		// B. WoodMart, YITH, TI, WPC wishlist buttons
		var extBtn = t.closest('.wd-wishlist-btn a, .wd-wishlist-btn, .woodmart-wishlist-btn, .add_to_wishlist, .yith-wcwl-add-to-wishlist a, .tinvwl_add_to_wishlist_button, .woosw-btn');
		if (extBtn) {
			var extPid = extractProductIdFromEl(extBtn) || extractProductIdFromEl(extBtn.parentElement);
			if (extPid > 0) {
				var wasAdded = extBtn.classList.contains('added') ||
					extBtn.classList.contains('wd-added') ||
					extBtn.classList.contains('woosw-added') ||
					extBtn.classList.contains('tinvwl-product-in-list') ||
					(extBtn.parentElement && extBtn.parentElement.classList.contains('added'));
				var isRemovePage = !!extBtn.closest('.wd-wishlist-remove, .wishlist_table, .woocommerce-wishlist');
				window.wspSyncWishlistSignal(extPid, isRemovePage ? false : !wasAdded);
			}
		}

		// C. Track category link / Smart Filter clicks immediately so Archive top categories adapt instantly
		var slugMap = cfg.catSlugMap || {};
		var catLink = t.closest('.as-fi-item input[name="as_cat"], .as-fp-chip, .wd-nav-product-cat a, .product-categories a, .wsp-pers-cat-pill');
		if (catLink) {
			var hCat = readHist();
			var cVal = catLink.getAttribute('value') || catLink.getAttribute('data-cat-id') || '';
			var hrefCat = catLink.getAttribute('href') || '';
			if (cVal && parseInt(cVal, 10) > 0) {
				bumpCatWeight(hCat, parseInt(cVal, 10), 3);
				writeHist(hCat);
			} else if (cVal && slugMap[cVal]) {
				bumpCatWeight(hCat, slugMap[cVal], 3);
				writeHist(hCat);
			} else if (hrefCat) {
				Object.keys(slugMap).some(function (sl) {
					if (hrefCat.indexOf('/' + sl) !== -1 || hrefCat.indexOf('=' + sl) !== -1) {
						bumpCatWeight(hCat, slugMap[sl], 3);
						writeHist(hCat);
						return true;
					}
					return false;
				});
			}
		}
	}, true);

	if (window.jQuery) {
		window.jQuery(document)
			.on('added_to_wishlist', function (ev, el) {
				var domEl = el && el[0] ? el[0] : (ev && ev.target ? ev.target : null);
				var pid = extractProductIdFromEl(domEl);
				if (pid > 0) window.wspSyncWishlistSignal(pid, true);
			})
			.on('removed_from_wishlist', function (ev, el) {
				var domEl = el && el[0] ? el[0] : (ev && ev.target ? ev.target : null);
				var pid = extractProductIdFromEl(domEl);
				if (pid > 0) window.wspSyncWishlistSignal(pid, false);
			})
			.on('added_to_cart', function (ev, fragments, cartHash, $btn) {
				var domEl = ($btn && $btn[0]) ? $btn[0] : (ev && ev.target ? ev.target : null);
				var pid = extractProductIdFromEl(domEl) || curProd;
				if (pid > 0) {
					var hCart = readHist();
					hCart.prods = pushUnique(hCart.prods, pid, 10);
					if (pid === curProd && curCats.length) {
						for (var cc = 0; cc < curCats.length; cc++) bumpCatWeight(hCart, curCats[cc], 5);
					}
					writeHist(hCart);
					recordBehaviorSignal(pid, 'add_to_cart');
				}
			});
	}

	// 3. Personalized Carousel Navigation, Removable Category Chips & Lazy Cache-Safe Hydration
	function refreshStripFromServer(strip) {
		var hCur = readHist();
		var track = strip.querySelector('[data-wsp-pers-track]');
		var catsWrap = strip.querySelector('[data-wsp-pers-cats]');
		var catsTrack = strip.querySelector('[data-wsp-pers-cats-track]');
		postAjax('wsp_get_personalized_row', {
			limit: strip.getAttribute('data-limit') || 8,
			show_cats: strip.getAttribute('data-show-cats') || '1',
			show_badge: strip.getAttribute('data-show-badge') || '1',
			show_atc: strip.getAttribute('data-show-atc') || '1',
			show_rating: strip.getAttribute('data-show-rating') || '1',
			show_wishlist: strip.getAttribute('data-show-wishlist') || '1',
			cat_ids: hCur.cats.join(','),
			cat_weights: serializeWeights(hCur.catWeights),
			excluded_cats: (hCur.excludedCats || []).join(','),
			product_ids: hCur.prods.join(',')
		}, function (res) {
			if (!res || !res.success || !res.data) return;
			if (catsTrack) {
				catsTrack.innerHTML = res.data.cats_html || '';
			}
			if (catsWrap) {
				if (res.data.has_cats && res.data.cats_html) {
					catsWrap.removeAttribute('hidden');
				} else {
					catsWrap.setAttribute('hidden', 'hidden');
				}
			}
			if (track && res.data.cards_html) {
				track.innerHTML = res.data.cards_html;
			}
		});
	}

	document.addEventListener('click', function (ev) {
		var rmBtn = ev.target && ev.target.closest ? ev.target.closest('[data-wsp-remove-cat]') : null;
		if (!rmBtn) return;
		ev.preventDefault();
		ev.stopPropagation();
		var cid = parseInt(rmBtn.getAttribute('data-wsp-remove-cat') || '0', 10);
		var origId = parseInt(rmBtn.getAttribute('data-wsp-remove-orig') || '0', 10);
		var h = readHist();
		if (!Array.isArray(h.excludedCats)) h.excludedCats = [];
		[cid, origId].forEach(function (idVal) {
			if (idVal > 0) {
				if (h.excludedCats.indexOf(idVal) === -1) h.excludedCats.push(idVal);
				if (h.catWeights) delete h.catWeights[String(idVal)];
				h.cats = (h.cats || []).filter(function (c) { return parseInt(c, 10) !== idVal; });
			}
		});
		writeHist(h);

		var chip = rmBtn.closest('[data-wsp-cat-chip]');
		var strip = rmBtn.closest('[data-wsp-personalized-carousel]');
		if (chip) chip.remove();
		if (strip) {
			var catsWrap = strip.querySelector('[data-wsp-pers-cats]');
			var catsTrack = strip.querySelector('[data-wsp-pers-cats-track]');
			if (catsWrap && catsTrack && !catsTrack.querySelector('[data-wsp-cat-chip]')) {
				catsWrap.setAttribute('hidden', 'hidden');
			}
			refreshStripFromServer(strip);
		}
	});

	function initCarousels() {
		var strips = document.querySelectorAll('[data-wsp-personalized-carousel]');
		if (!strips.length) return;

		strips.forEach(function (strip) {
			var track = strip.querySelector('[data-wsp-pers-track]');
			var isRtl = strip.classList.contains('is-rtl') || document.documentElement.dir === 'rtl';

			strip.querySelectorAll('[data-wsp-pers-dir]').forEach(function (btn) {
				btn.addEventListener('click', function () {
					if (!track) return;
					var dir = btn.getAttribute('data-wsp-pers-dir') === 'prev' ? -1 : 1;
					var step = Math.max(220, Math.floor(track.clientWidth * 0.72));
					track.scrollBy({ left: (isRtl ? -dir : dir) * step, behavior: 'smooth' });
				});
			});

			if (strip.getAttribute('data-hydrate') === '1' && (hist.cats.length || hist.prods.length || Object.keys(hist.catWeights || {}).length || (hist.excludedCats && hist.excludedCats.length))) {
				var runIdle = window.requestIdleCallback || function (fn) { setTimeout(fn, 180); };
				runIdle(function () {
					refreshStripFromServer(strip);
				});
			}
		});
	}

	// 4. Price Drop Alert (Delegated for Quick View & AJAX Compatibility — 1-Click Toggle or Guest Email-Only)
	function setPdaBoxState(box, watching, msgText, isOk) {
		box.classList.toggle('is-watching', !!watching);
		var isRestock = (box.getAttribute('data-signal-type') === 'restock');
		box.classList.toggle('is-restock', isRestock);
		var lblEl = box.querySelector('.wsp-pda-btn-text');
		var pillEl = box.querySelector('.wsp-pda-pill');
		var msgEl = box.querySelector('.wsp-pda-msg');
		var trigger = box.querySelector('.wsp-pda-trigger');

		if (lblEl && cfg.i18n) {
			if (isRestock) {
				lblEl.textContent = watching ? (cfg.i18n.restockWatching || 'On Restock Waitlist') : (cfg.i18n.restockNotify || 'Notify Me When Back in Stock');
			} else {
				lblEl.textContent = watching ? (cfg.i18n.watching || 'Watching Price Drops') : (cfg.i18n.notify || 'Notify Me on Price Drop');
			}
		}
		if (pillEl && cfg.i18n) {
			pillEl.textContent = watching ? (cfg.i18n.activeLbl || 'Active') : (isRestock ? (cfg.i18n.waitlistLbl || 'Waitlist') : (cfg.i18n.alertLbl || 'Price Alert'));
		}
		if (trigger) {
			trigger.setAttribute('aria-pressed', watching ? 'true' : 'false');
		}
		if (msgEl) {
			msgEl.textContent = msgText || '';
			msgEl.className = 'wsp-pda-msg ' + (msgText ? (isOk ? 'is-ok' : 'is-err') : '');
		}
	}

	function prefillGuestPdaEmails() {
		try {
			var savedEmail = localStorage.getItem(GUEST_EMAIL_KEY) || '';
			if (!savedEmail) return;
			document.querySelectorAll('[data-wsp-pda-box] .wsp-pda-email').forEach(function (inp) {
				if (!inp.value) inp.value = savedEmail;
			});
		} catch (e) {}
	}

	function submitPdaAction(box, actionName, email, target) {
		var prodId = parseInt(box.getAttribute('data-product-id') || 0, 10);
		var varId = parseInt(box.getAttribute('data-variation-id') || 0, 10);
		var sigType = box.getAttribute('data-signal-type') || 'price_alert';
		var trigger = box.querySelector('.wsp-pda-trigger');
		var submitBtn = box.querySelector('.wsp-pda-submit');
		var popover = box.querySelector('.wsp-pda-popover');

		if (trigger) trigger.disabled = true;
		if (submitBtn) submitBtn.disabled = true;

		postAjax(actionName, {
			product_id: prodId,
			variation_id: varId,
			signal_type: sigType,
			email: email || '',
			target_price: target || 0,
			lang: cfg.lang || 'en'
		}, function (res) {
			if (trigger) trigger.disabled = false;
			if (submitBtn) submitBtn.disabled = false;

			if (!res || !res.success) {
				var err = (res && res.data && res.data.message) ? res.data.message : ((cfg.i18n && cfg.i18n.err) || 'Error');
				setPdaBoxState(box, box.classList.contains('is-watching'), err, false);
				return;
			}
			var data = res.data || {};
			var active = data.status !== 'removed';
			if (email) {
				try { localStorage.setItem(GUEST_EMAIL_KEY, email); } catch (e) {}
			}
			if (popover && active) {
				popover.hidden = true;
				popover.classList.remove('is-open');
				if (trigger) trigger.setAttribute('aria-expanded', 'false');
			}
			setPdaBoxState(box, active, data.message || '', true);
		});
	}

	document.addEventListener('click', function (ev) {
		var t = ev.target;
		if (!t || !t.closest) return;

		// Price Drop Alert trigger
		var pdaTrig = t.closest('.wsp-pda-trigger');
		if (pdaTrig) {
			var box = pdaTrig.closest('[data-wsp-pda-box]');
			if (!box) return;
			ev.preventDefault();

			if (box.getAttribute('data-oneclick') === '1') {
				submitPdaAction(box, 'wsp_price_alert_toggle', '', 0);
				return;
			}

			var pop = box.querySelector('.wsp-pda-popover');
			if (pop) {
				var opening = pop.hidden || !pop.classList.contains('is-open');
				pop.hidden = !opening;
				pop.classList.toggle('is-open', opening);
				pdaTrig.setAttribute('aria-expanded', opening ? 'true' : 'false');
				if (opening) {
					prefillGuestPdaEmails();
					var emInp = pop.querySelector('.wsp-pda-email');
					if (emInp && !emInp.value) {
						try { emInp.focus(); } catch (e) {}
					}
				}
			}
			return;
		}

		// Price Drop Alert close popover
		var pdaClose = t.closest('.wsp-pda-close');
		if (pdaClose) {
			var cbox = pdaClose.closest('[data-wsp-pda-box]');
			if (!cbox) return;
			var cpop = cbox.querySelector('.wsp-pda-popover');
			var ctrig = cbox.querySelector('.wsp-pda-trigger');
			if (cpop) {
				cpop.hidden = true;
				cpop.classList.remove('is-open');
			}
			if (ctrig) ctrig.setAttribute('aria-expanded', 'false');
			return;
		}

		// Price Drop Alert submit button (guest email form)
		var pdaSub = t.closest('.wsp-pda-submit');
		if (pdaSub) {
			var sbox = pdaSub.closest('[data-wsp-pda-box]');
			if (!sbox) return;
			ev.preventDefault();
			var emailEl = sbox.querySelector('.wsp-pda-email');
			var targetEl = sbox.querySelector('.wsp-pda-target');
			var em = emailEl ? emailEl.value.trim() : '';
			var tg = targetEl ? parseFloat(targetEl.value || 0) : 0;
			submitPdaAction(sbox, 'wsp_price_alert_subscribe', em, isNaN(tg) ? 0 : tg);
			return;
		}

		// My Account watchlist remove button
		var rem = t.closest('.wsp-acc-pda-remove');
		if (rem) {
			var sigId = parseInt(rem.getAttribute('data-signal-id') || 0, 10);
			if (!sigId) return;
			rem.disabled = true;
			postAjax('wsp_price_alert_remove', { signal_id: sigId }, function (res) {
				if (res && res.success) {
					var card = rem.closest('[data-signal-card]');
					if (card) card.remove();
				} else {
					rem.disabled = false;
				}
			});
		}
	});

	// Submit guest email alert cleanly on Enter key
	document.addEventListener('keydown', function (ev) {
		if (ev.key === 'Enter' && ev.target && ev.target.classList && ev.target.classList.contains('wsp-pda-email')) {
			var box = ev.target.closest('[data-wsp-pda-box]');
			if (box) {
				ev.preventDefault();
				var sub = box.querySelector('.wsp-pda-submit');
				if (sub) sub.click();
			}
		}
	});

	// Keep variation_id and current price synced on variable product forms
	if (window.jQuery) {
		window.jQuery(document).on('found_variation', function (ev, variation) {
			if (!variation) return;
			document.querySelectorAll('[data-wsp-pda-box]').forEach(function (box) {
				if (variation.variation_id) {
					box.setAttribute('data-variation-id', String(variation.variation_id));
				}
				if (typeof variation.display_price === 'number' && variation.display_price > 0) {
					box.setAttribute('data-current-price', String(variation.display_price));
					var targetEl = box.querySelector('.wsp-pda-target');
					if (targetEl) targetEl.setAttribute('max', String(variation.display_price));
				}
				if (box.getAttribute('data-restock-allowed') === '1' && typeof variation.is_in_stock === 'boolean') {
					box.setAttribute('data-signal-type', variation.is_in_stock ? 'price_alert' : 'restock');
					setPdaBoxState(box, false, '', true);
				}
			});
		}).on('reset_data', function () {
			document.querySelectorAll('[data-wsp-pda-box]').forEach(function (box) {
				box.setAttribute('data-variation-id', '0');
			});
		});
	}

	// 5. Multi-Mode Lazy-Loaded Similar Product Nudge Engine (Minimal, 2 Built-In Styles + Custom Elementor)
	function decodeEntities(str) {
		var s = String(str || '');
		if (!s || s.indexOf('&') === -1) return s.replace(/\u00a0/g, ' ').trim();
		var ta = document.createElement('textarea');
		ta.innerHTML = s;
		return (ta.value || s).replace(/\u00a0/g, ' ').trim();
	}

	function escapeHtml(str) {
		var d = document.createElement('div');
		d.textContent = String(str || '');
		return d.innerHTML;
	}

	function ensureTemplateCss(url) {
		if (!url) return;
		var links = document.querySelectorAll('link[rel="stylesheet"]');
		for (var i = 0; i < links.length; i++) {
			if (links[i].href === url) return;
		}
		var link = document.createElement('link');
		link.rel = 'stylesheet';
		link.href = url;
		document.head.appendChild(link);
	}

	var CLOSE_SVG = '<svg class="wsp-close-svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 6 6 18"/><path d="m6 6 12 12"/></svg>';

	function buildNudgeInnerHtml(payload) {
		var viewLabel = (cfg.i18n && cfg.i18n.view) || 'View';
		if (payload.design === 'custom_elementor' && payload.customHtml) {
			return '<button type="button" class="wsp-nudge-close wsp-nudge-el-close" aria-label="Close">' + CLOSE_SVG + '</button>' +
				'<div class="wsp-nudge-el-wrap">' + payload.customHtml + '</div>';
		}

		var items = payload.items || [];
		var isSingle = items.length === 1;
		var itemsHtml;

		if (isSingle) {
			var hero = items[0];
			var heroPrice = decodeEntities(hero.price);
			var heroReg = decodeEntities(hero.regularPrice);
			var heroPriceHtml = heroPrice
				? '<span class="wsp-nudge-hero-price">' +
					(heroReg && heroReg !== heroPrice ? '<del class="wsp-nudge-reg-price">' + escapeHtml(heroReg) + '</del> ' : '') +
					'<span class="wsp-nudge-sale-price">' + escapeHtml(heroPrice) + '</span>' +
				  '</span>'
				: '';
			itemsHtml = '<div class="wsp-nudge-hero">' +
				'<a class="wsp-nudge-hero-img" href="' + escapeHtml(hero.url) + '">' +
					'<img src="' + escapeHtml(hero.image) + '" alt="' + escapeHtml(hero.title) + '" loading="lazy" />' +
				'</a>' +
				'<div class="wsp-nudge-hero-body">' +
					'<a class="wsp-nudge-hero-title" href="' + escapeHtml(hero.url) + '">' + escapeHtml(hero.title) + '</a>' +
					'<div class="wsp-nudge-hero-foot">' +
						heroPriceHtml +
						'<a class="wsp-nudge-hero-cta" href="' + escapeHtml(hero.url) + '">' + escapeHtml(viewLabel) + '</a>' +
					'</div>' +
				'</div>' +
			'</div>';
		} else {
			itemsHtml = '<div class="wsp-nudge-list">' + items.map(function (it) {
				var itPrice = decodeEntities(it.price);
				var itReg = decodeEntities(it.regularPrice);
				var itPriceHtml = itPrice
					? '<div class="wsp-nudge-item-price">' +
						(itReg && itReg !== itPrice ? '<del class="wsp-nudge-reg-price">' + escapeHtml(itReg) + '</del> ' : '') +
						'<span class="wsp-nudge-sale-price">' + escapeHtml(itPrice) + '</span>' +
					  '</div>'
					: '';
				return '<a class="wsp-nudge-item" href="' + escapeHtml(it.url) + '">' +
					'<img src="' + escapeHtml(it.image) + '" alt="" loading="lazy" />' +
					'<div class="wsp-nudge-item-meta">' +
						'<div class="wsp-nudge-item-title">' + escapeHtml(it.title) + '</div>' +
						itPriceHtml +
					'</div>' +
					'<span class="wsp-nudge-item-cta">' + escapeHtml(viewLabel) + '</span>' +
				'</a>';
			}).join('') + '</div>';
		}

		return '<button type="button" class="wsp-nudge-close" aria-label="Close">' + CLOSE_SVG + '</button>' +
			'<div class="wsp-nudge-head">' +
			'<div class="wsp-nudge-head-txt"><h4>' + escapeHtml(payload.title) + '</h4><p>' + escapeHtml(payload.subtitle) + '</p></div>' +
		'</div>' + itemsHtml;
	}

	function applyPositionStyles(el, payload) {
		var offB = parseInt(payload.offsetBottom || cfg.nudgeOffsetBottom || 24, 10);
		var offS = parseInt(payload.offsetSide || cfg.nudgeOffsetSide || 24, 10);
		el.style.setProperty('--wsp-nudge-bottom', offB + 'px');
		el.style.setProperty('--wsp-nudge-side', offS + 'px');
	}

	function renderNudgeUI(payload) {
		if (!payload || !payload.show || !Array.isArray(payload.items) || !payload.items.length) return;
		nudgeShownThisPage = true;
		try {
			localStorage.setItem(NUDGE_TS_KEY, String(Math.floor(Date.now() / 1000)));
			sessionStorage.setItem(SESS_SEEN_KEY, '1');
		} catch (e) {}

		if (payload.templateCssUrl) {
			ensureTemplateCss(payload.templateCssUrl);
		}

		var isRtl = !!cfg.isRtl || document.documentElement.dir === 'rtl';
		var style = payload.style || 'slide_in';
		var design = payload.design || 'minimal_card';
		var pos = payload.position || cfg.nudgePosition || 'bottom_start';
		var singleCls = (payload.items.length === 1 && design !== 'custom_elementor') ? ' is-single-item' : '';
		var designCls = ' is-design-' + design;
		var posCls = ' is-pos-' + pos;
		var dirCls = isRtl ? ' is-rtl' : ' is-ltr';

		if (style === 'floating_dock') {
			var dock = document.createElement('div');
			dock.className = 'wsp-nudge-dock' + dirCls + posCls + designCls;
			dock.dir = isRtl ? 'rtl' : 'ltr';
			applyPositionStyles(dock, payload);
			var dockLabel = (cfg.i18n && cfg.i18n.dockLbl) || payload.title;
			dock.innerHTML = '<button type="button" class="wsp-nudge-dock-pill"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 3-1.9 5.8a2 2 0 0 1-1.3 1.3L3 12l5.8 1.9a2 2 0 0 1 1.3 1.3L12 21l1.9-5.8a2 2 0 0 1 1.3-1.3L21 12l-5.8-1.9a2 2 0 0 1-1.3-1.3Z"/></svg> <span>' + escapeHtml(dockLabel) + '</span></button>';
			document.body.appendChild(dock);
			dock.querySelector('.wsp-nudge-dock-pill').addEventListener('click', function () {
				dock.remove();
				renderNudgeUI(Object.assign({}, payload, { style: 'slide_in' }));
			});
			return;
		}

		var cardHtml = buildNudgeInnerHtml(payload);

		if (style === 'smart_popup') {
			var bd = document.createElement('div');
			bd.className = 'wsp-nudge-backdrop' + dirCls;
			bd.dir = isRtl ? 'rtl' : 'ltr';
			bd.innerHTML = '<div class="wsp-nudge-popup' + designCls + singleCls + '">' + cardHtml + '</div>';
			document.body.appendChild(bd);
			bd.addEventListener('click', function (ev) {
				if (ev.target === bd || (ev.target.closest && ev.target.closest('.wsp-nudge-close'))) bd.remove();
			});
			return;
		}

		var slide = document.createElement('aside');
		slide.className = 'wsp-nudge-slide' + dirCls + posCls + designCls + singleCls;
		slide.dir = isRtl ? 'rtl' : 'ltr';
		applyPositionStyles(slide, payload);
		slide.innerHTML = cardHtml;
		document.body.appendChild(slide);
		var closeBtn = slide.querySelector('.wsp-nudge-close');
		if (closeBtn) {
			closeBtn.addEventListener('click', function () {
				slide.remove();
			});
		}
	}

	var popupSuppressesNudge = false;
	var activeOverlayEl = null;
	var activeStickyBarEl = null;

	function canFireNudge() {
		if (nudgeShownThisPage || popupSuppressesNudge || activeOverlayEl || !parseInt(cfg.nudgeEnabled || 0, 10)) return false;
		if (document.querySelector('.wsp-pop-backdrop, .wsp-pop-slide')) return false;
		try {
			if (sessionStorage.getItem(SESS_SEEN_KEY) === '1') return false;
			var lastTs = parseInt(localStorage.getItem(NUDGE_TS_KEY) || 0, 10);
			var cdSec = Math.max(1, parseInt(cfg.cooldownHours || 24, 10)) * 3600;
			if (lastTs > 0 && (Math.floor(Date.now() / 1000) - lastTs) < cdSec) return false;
		} catch (e) {}
		return true;
	}

	function triggerNudge(mode) {
		if (!canFireNudge()) return;
		nudgeShownThisPage = true;
		postAjax('wsp_get_smart_nudge', {
			mode: mode,
			current_product_id: curProd,
			cat_ids: hist.cats.join(','),
			product_ids: (mode === 'next_visit' && hist.prevProds.length ? hist.prevProds : hist.prods).join(',')
		}, function (res) {
			if (res && res.success && res.data && res.data.show) {
				if (popupSuppressesNudge || activeOverlayEl) return;
				renderNudgeUI(res.data);
			}
		});
	}

	function initNudgeTriggers() {
		if (!canFireNudge()) return;
		var trig = cfg.nudgeTrigger || 'both';
		var delayMs = Math.max(1, parseInt(cfg.nudgeDelaySec || 3, 10)) * 1000;
		var scrollRatio = Math.max(15, Math.min(90, parseInt(cfg.nudgeScrollPct || 50, 10))) / 100;

		if (trig === 'time_delay') {
			setTimeout(function () { triggerNudge('smart_intent'); }, delayMs);
			return;
		}

		if ((trig === 'next_visit' || trig === 'both') && isReturnVisit) {
			setTimeout(function () { triggerNudge('next_visit'); }, Math.min(delayMs, 3500));
			return;
		}

		if (trig === 'smart_intent' || trig === 'both') {
			var onScroll = function () {
				var docH = document.documentElement.scrollHeight - window.innerHeight;
				if (docH > 160 && (window.scrollY / docH) >= scrollRatio) {
					window.removeEventListener('scroll', onScroll);
					triggerNudge('smart_intent');
				}
			};
			window.addEventListener('scroll', onScroll, { passive: true });

			if (parseInt(cfg.isProduct || 0, 10) === 1) {
				var onExit = function (ev) {
					if (ev.clientY <= 8) {
						document.removeEventListener('mouseleave', onExit);
						triggerNudge('smart_intent');
					}
				};
				document.addEventListener('mouseleave', onExit);
			}
		}
	}

	// 6. Advanced Multi-Campaign Occasion, Announcement, Poster & Product Popup Studio
	var POP_I18N = cfg.popupI18n || {};
	var AJAX_DETECTED_LANG = '';
	var SUPPORTED_LANGS = ['en', 'de', 'fr', 'fa', 'ar', 'es', 'it', 'nl', 'tr', 'pt', 'pl', 'ru'];
	var CD_FALLBACK_I18N = {
		en: { endsIn: 'Ends in', days: 'Days', hours: 'Hours', mins: 'Min', secs: 'Sec', close: 'Close', copyCode: 'Copy Code', applyCoupon: 'Apply Code', addToCart: 'Add to Cart', viewProduct: 'View' },
		de: { endsIn: 'Endet in', days: 'Tage', hours: 'Std.', mins: 'Min.', secs: 'Sek.', close: 'Schließen', copyCode: 'Code kopieren', applyCoupon: 'Code einlösen', addToCart: 'In den Warenkorb', viewProduct: 'Ansehen' },
		fr: { endsIn: 'Expire dans', days: 'Jours', hours: 'Heures', mins: 'Min', secs: 'Sec', close: 'Fermer', copyCode: 'Copier le code', applyCoupon: 'Appliquer', addToCart: 'Ajouter au panier', viewProduct: 'Voir' },
		fa: { endsIn: 'پایان تخفیف تا', days: 'روز', hours: 'ساعت', mins: 'دقیقه', secs: 'ثانیه', close: 'بستن', copyCode: 'کپی کد', applyCoupon: 'اعمال کد', addToCart: 'افزودن به سبد خرید', viewProduct: 'مشاهده' },
		ar: { endsIn: 'ينتهي العرض خلال', days: 'أيام', hours: 'ساعات', mins: 'دقائق', secs: 'ثوانٍ', close: 'إغلاق', copyCode: 'نسخ الرمز', applyCoupon: 'تطبيق الرمز', addToCart: 'أضف إلى السلة', viewProduct: 'عرض' },
		es: { endsIn: 'Termina en', days: 'Días', hours: 'Horas', mins: 'Min', secs: 'Seg', close: 'Cerrar', copyCode: 'Copiar código', applyCoupon: 'Aplicar código', addToCart: 'Añadir al carrito', viewProduct: 'Ver' },
		it: { endsIn: 'Scade tra', days: 'Giorni', hours: 'Ore', mins: 'Min', secs: 'Sec', close: 'Chiudi', copyCode: 'Copia codice', applyCoupon: 'Applica codice', addToCart: 'Aggiungi al carrello', viewProduct: 'Vedi' },
		nl: { endsIn: 'Eindigt over', days: 'Dagen', hours: 'Uur', mins: 'Min', secs: 'Sec', close: 'Sluiten', copyCode: 'Code kopiëren', applyCoupon: 'Code toepassen', addToCart: 'In winkelwagen', viewProduct: 'Bekijken' },
		tr: { endsIn: 'Bitiş süresi', days: 'Gün', hours: 'Saat', mins: 'Dk', secs: 'Sn', close: 'Kapat', copyCode: 'Kodu kopyala', applyCoupon: 'Kodu uygula', addToCart: 'Sepete Ekle', viewProduct: 'İncele' },
		pt: { endsIn: 'Termina em', days: 'Dias', hours: 'Horas', mins: 'Min', secs: 'Seg', close: 'Fechar', copyCode: 'Copiar código', applyCoupon: 'Aplicar código', addToCart: 'Adicionar ao carrinho', viewProduct: 'Ver' },
		pl: { endsIn: 'Koniec za', days: 'Dni', hours: 'Godz.', mins: 'Min.', secs: 'Sek.', close: 'Zamknij', copyCode: 'Kopiuj kod', applyCoupon: 'Zastosuj kod', addToCart: 'Dodaj do koszyka', viewProduct: 'Zobacz' },
		ru: { endsIn: 'До конца', days: 'Дн.', hours: 'Час.', mins: 'Мин.', secs: 'Сек.', close: 'Закрыть', copyCode: 'Копировать', applyCoupon: 'Применить', addToCart: 'В корзину', viewProduct: 'Открыть' }
	};

	function normLang2(v) {
		var s = String(v || '').trim().toLowerCase();
		var m = s.match(/^([a-z]{2})(?:[-_][a-z]{2})?$/);
		if (!m) return '';
		var code = m[1];
		return (SUPPORTED_LANGS.indexOf(code) !== -1) ? code : '';
	}

	function readLangCookie() {
		try {
			var raw = String(document.cookie || '');
			if (!raw) return '';
			var names = ['pll_language', 'wp-wpml_current_language'];
			for (var i = 0; i < names.length; i++) {
				var re = new RegExp('(?:^|;\\s*)' + names[i].replace(/[-]/g, '\\-') + '=([^;]+)');
				var cm = raw.match(re);
				if (cm && cm[1]) {
					var lc = normLang2(decodeURIComponent(cm[1]));
					if (lc) return lc;
				}
			}
		} catch (e) {}
		return '';
	}

	function detectPageLang() {
		try {
			if (window.location && window.location.search) {
				var sp = new URLSearchParams(window.location.search);
				var ql = normLang2(sp.get('lang'));
				if (ql) return ql;
			}
			var host = (window.location && window.location.hostname) ? String(window.location.hostname) : '';
			var hm = host.match(/^([a-z]{2})\./i);
			if (hm && hm[1]) {
				var subL = normLang2(hm[1]);
				if (subL) return subL;
			}
			var p = (window.location && window.location.pathname) ? window.location.pathname : '';
			var segs = p.split('/').filter(Boolean);
			for (var i = 0; i < Math.min(segs.length, 2); i++) {
				var pl = normLang2(segs[i]);
				if (pl) return pl;
			}
			var hlRaw = (document.documentElement && document.documentElement.getAttribute)
				? String(document.documentElement.getAttribute('lang') || '').trim()
				: '';
			var hl = normLang2(hlRaw);
			if (hl && hl !== 'en') {
				return hl;
			}
			var cfgLang = normLang2(cfg.lang);
			if (cfgLang) return cfgLang;
			var ck = readLangCookie();
			if (ck) return ck;
			if (hl) return hl;
		} catch (e) {}
		return cfg.lang ? String(cfg.lang).slice(0, 2).toLowerCase() : '';
	}

	function popText(k, fallback, c) {
		if (c && c.i18n && c.i18n[k]) return c.i18n[k];
		if (POP_I18N && POP_I18N[k]) return POP_I18N[k];
		var lang = AJAX_DETECTED_LANG || detectPageLang();
		if (lang && CD_FALLBACK_I18N[lang] && CD_FALLBACK_I18N[lang][k]) {
			return CD_FALLBACK_I18N[lang][k];
		}
		return fallback;
	}

	function trackPopupEvent(cid, evtName) {
		if (!cid || !evtName) return;
		postAjax('wsp_track_popup_event', { campaign_id: cid, event: evtName });
	}

	function isCampaignDismissed(c) {
		if (!c || c.isPreview) return false;
		var cid = c.id;
		var updatedAt = parseInt(c.updatedAt || 0, 10) || 0;
		try {
			if (c.hideAfterConvert) {
				var convRaw = localStorage.getItem('wsp_pop_conv_' + cid);
				if (convRaw) {
					var convTs = convRaw === '1' ? 0 : (parseInt(convRaw, 10) || 0);
					if (!(updatedAt > 0 && convTs > 0 && convTs < updatedAt)) {
						return true;
					}
				}
			}
			var mode = c.dismissMode || 'hours';
			if (mode === 'session') {
				var sessRaw = sessionStorage.getItem('wsp_pop_sess_' + cid);
				if (!sessRaw) return false;
				var sessTs = sessRaw === '1' ? 0 : (parseInt(sessRaw, 10) || 0);
				if (updatedAt > 0 && sessTs > 0 && sessTs < updatedAt) {
					return false;
				}
				return true;
			}
			var raw = localStorage.getItem('wsp_pop_cd_' + cid);
			if (!raw) return false;
			var ts = parseInt(raw, 10) || 0;
			if (updatedAt > 0 && ts > 0 && ts < updatedAt) {
				return false;
			}
			if (mode === 'once_ever') return true;
			var mult = (mode === 'days') ? 24 : 1;
			var cdSec = Math.max(1, parseInt(c.cooldownHours || 24, 10)) * mult * 3600;
			return (Math.floor(Date.now() / 1000) - ts) < cdSec;
		} catch (e) {
			return false;
		}
	}

	function markCampaignDismissed(c) {
		if (!c || c.isPreview) return;
		var cid = c.id;
		var nowTs = String(Math.floor(Date.now() / 1000));
		try {
			if (c.dismissMode === 'session') {
				sessionStorage.setItem('wsp_pop_sess_' + cid, nowTs);
			} else {
				localStorage.setItem('wsp_pop_cd_' + cid, nowTs);
			}
		} catch (e) {}
	}

	function markCampaignConverted(c) {
		if (!c || c.isPreview) return;
		try {
			localStorage.setItem('wsp_pop_conv_' + c.id, String(Math.floor(Date.now() / 1000)));
		} catch (e) {}
	}

	function matchesDevice(c) {
		var w = window.innerWidth || document.documentElement.clientWidth || 1024;
		if (c.device === 'desktop') return w > 768;
		if (c.device === 'mobile') return w <= 768;
		return true;
	}

	function pickPosterSrc(c) {
		var w = window.innerWidth || document.documentElement.clientWidth || 1024;
		if (w <= 768) {
			return c.imageMobileUrl || c.imageDesktopUrl || '';
		}
		return c.imageDesktopUrl || c.imageMobileUrl || '';
	}

	function copyString(txt) {
		if (!txt) return;
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(txt).catch(function () {});
			return;
		}
		var ta = document.createElement('textarea');
		ta.value = txt;
		ta.style.position = 'fixed';
		ta.style.opacity = '0';
		document.body.appendChild(ta);
		ta.select();
		try { document.execCommand('copy'); } catch (e) {}
		ta.remove();
	}

	function resolveCountdownTargetMs(c) {
		if (!c.showCountdown) return 0;
		if (c.countdownMode === 'fixed_end' && c.endTs > 0) {
			return c.endTs * 1000;
		}
		var hrs = Math.max(1, parseInt(c.countdownHours || 24, 10));
		var key = 'wsp_pop_eg_' + c.id;
		var now = Date.now();
		try {
			var saved = parseInt(localStorage.getItem(key) || '0', 10);
			if (saved > now) return saved;
			var target = now + (hrs * 3600 * 1000);
			localStorage.setItem(key, String(target));
			return target;
		} catch (e) {
			return now + (hrs * 3600 * 1000);
		}
	}

	function startCountdownLoop(rootEl, c) {
		var targetMs = resolveCountdownTargetMs(c);
		if (!targetMs) return null;
		var dEl = rootEl.querySelector('[data-cd="d"]');
		var hEl = rootEl.querySelector('[data-cd="h"]');
		var mEl = rootEl.querySelector('[data-cd="m"]');
		var sEl = rootEl.querySelector('[data-cd="s"]');
		if (!dEl && !hEl && !mEl && !sEl) return null;

		function pad(n) { return n < 10 ? ('0' + n) : String(n); }
		function tick() {
			var diff = Math.max(0, Math.floor((targetMs - Date.now()) / 1000));
			var d = Math.floor(diff / 86400);
			var h = Math.floor((diff % 86400) / 3600);
			var m = Math.floor((diff % 3600) / 60);
			var s = diff % 60;
			if (dEl) dEl.textContent = pad(d);
			if (hEl) hEl.textContent = pad(h);
			if (mEl) mEl.textContent = pad(m);
			if (sEl) sEl.textContent = pad(s);
			return diff > 0;
		}
		tick();
		var timer = setInterval(function () {
			if (!document.body.contains(rootEl) || !tick()) {
				clearInterval(timer);
			}
		}, 1000);
		return timer;
	}

	function buildCountdownHtml(compact, luxury, c) {
		var cls = 'wsp-pop-cd' + (compact ? ' is-compact' : '') + (luxury ? ' is-luxury' : '');
		var sep = compact ? '' : '<span class="wsp-pop-cd-sep" aria-hidden="true">:</span>';
		return '<div class="' + cls + '" dir="ltr">' +
			'<span class="wsp-pop-cd-box"><strong data-cd="d">00</strong><small>' + escapeHtml(popText('days', 'D', c)) + '</small></span>' +
			sep +
			'<span class="wsp-pop-cd-box"><strong data-cd="h">00</strong><small>' + escapeHtml(popText('hours', 'H', c)) + '</small></span>' +
			sep +
			'<span class="wsp-pop-cd-box"><strong data-cd="m">00</strong><small>' + escapeHtml(popText('mins', 'M', c)) + '</small></span>' +
			sep +
			'<span class="wsp-pop-cd-box"><strong data-cd="s">00</strong><small>' + escapeHtml(popText('secs', 'S', c)) + '</small></span>' +
		'</div>';
	}

	function buildCampaignProductsHtml(c) {
		var prods = Array.isArray(c.products) ? c.products : [];
		if (!prods.length) return '';
		var isHero = c.productLayout === 'hero' || prods.length === 1;
		return '<div class="wsp-pop-prods ' + (isHero ? 'is-hero' : 'is-grid') + '">' + prods.map(function (p) {
			var priceStr = decodeEntities(p.price);
			var regStr = decodeEntities(p.regularPrice);
			var pHtml = priceStr
				? '<div class="wsp-pop-prod-price">' +
					(regStr && regStr !== priceStr ? '<del>' + escapeHtml(regStr) + '</del> ' : '') +
					'<span>' + escapeHtml(priceStr) + '</span>' +
				  '</div>'
				: '';
			var btnHtml = p.canAtc
				? '<button type="button" class="wsp-pop-prod-atc" data-wsp-pop-atc="' + escapeHtml(String(p.id)) + '" data-sku="' + escapeHtml(p.sku || '') + '">' + escapeHtml(popText('addToCart', 'Add to Cart', c)) + '</button>'
				: '<a class="wsp-pop-prod-view" href="' + escapeHtml(p.url) + '" data-wsp-pop-click>' + escapeHtml(popText('viewProduct', 'View', c)) + '</a>';
			return '<div class="wsp-pop-prod-card">' +
				'<a href="' + escapeHtml(p.url) + '" class="wsp-pop-prod-img" data-wsp-pop-click><img src="' + escapeHtml(p.image) + '" alt="' + escapeHtml(p.title) + '" loading="lazy" /></a>' +
				'<div class="wsp-pop-prod-meta">' +
					'<a href="' + escapeHtml(p.url) + '" class="wsp-pop-prod-title" data-wsp-pop-click>' + escapeHtml(p.title) + '</a>' +
					pHtml +
					'<div class="wsp-pop-prod-act">' + btnHtml + '</div>' +
				'</div>' +
			'</div>';
		}).join('') + '</div>';
	}

	function buildCampaignInnerHtml(c) {
		var mode = c.contentMode || 'rich_card';
		var closeBtn = '<button type="button" class="wsp-pop-close" data-wsp-pop-close aria-label="' + escapeHtml(popText('close', 'Close', c)) + '">' + CLOSE_SVG + '</button>';
		var closeBar = '<div class="wsp-pop-close-bar">' + closeBtn + '</div>';

		if (mode === 'custom_elementor' && c.customHtml) {
			return closeBar + '<div class="wsp-pop-card-surface"><div class="wsp-pop-el-wrap">' + c.customHtml + '</div></div>';
		}

		if (mode === 'poster_image') {
			var posterSrc = pickPosterSrc(c);
			var aspectCls = 'is-aspect-' + String(c.posterAspect || 'auto').replace('/', '-');
			var imgEl = '<img class="wsp-pop-poster-img ' + escapeHtml(aspectCls) + '" data-wsp-poster-img src="' + escapeHtml(posterSrc) + '" alt="' + escapeHtml(c.headline || c.name) + '" loading="eager" />';
			var body = c.ctaUrl
				? '<a class="wsp-pop-poster-link" href="' + escapeHtml(c.ctaUrl) + '" data-wsp-pop-cta>' + imgEl + '</a>'
				: (c.couponCode
					? '<button type="button" class="wsp-pop-poster-btn" data-wsp-pop-apply-copy aria-label="' + escapeHtml(c.couponCode) + '">' + imgEl + '</button>'
					: '<div class="wsp-pop-poster-frame">' + imgEl + '</div>');
			var posterWrap = '<div class="wsp-pop-poster-wrap">' +
				closeBar +
				'<div class="wsp-pop-poster-stage' + (c.showCountdown ? ' has-cd-below' : '') + '">' +
					body +
					'<div class="wsp-pop-toast is-poster-toast" data-wsp-pop-toast hidden></div>' +
				'</div>' +
			'</div>';
			var cdDock = c.showCountdown
				? ('<div class="wsp-pop-poster-cd">' +
					'<div class="wsp-pop-poster-cd-meta"><span class="wsp-pop-poster-dot" aria-hidden="true"></span><span>' + escapeHtml(popText('endsIn', 'Ends in', c)) + '</span></div>' +
					buildCountdownHtml(false, true, c) +
				  '</div>')
				: '';
			return posterWrap + cdDock;
		}

		if (mode === 'announcement_bar' || c.placement === 'sticky_bar') {
			var barBadge = c.badgeText ? '<span class="wsp-pop-badge">' + escapeHtml(c.badgeText) + '</span>' : '';
			var barText = c.headline ? '<span class="wsp-pop-bar-text">' + escapeHtml(c.headline) + '</span>' : '';
			var barCd = c.showCountdown ? buildCountdownHtml(true, false, c) : '';
			var barCpn = c.couponCode
				? '<button type="button" class="wsp-pop-bar-coupon" data-wsp-pop-apply-copy><span>' + escapeHtml(c.couponCode) + '</span><small>' + escapeHtml(popText('copyCode', 'Copy', c)) + '</small></button>'
				: '';
			var barCta = c.ctaLabel
				? '<a class="wsp-pop-cta is-compact" href="' + escapeHtml(c.ctaUrl || '#') + '" data-wsp-pop-cta>' + escapeHtml(c.ctaLabel) + '</a>'
				: '';
			return '<div class="wsp-pop-bar-inner">' +
				'<div class="wsp-pop-bar-main">' + barBadge + barText + barCd + '</div>' +
				'<div class="wsp-pop-bar-actions">' + barCpn + barCta + closeBtn + '</div>' +
			'</div><div class="wsp-pop-toast" data-wsp-pop-toast hidden></div>';
		}

		// Rich Promotional / Product / Occasion Card.
		var heroPoster = pickPosterSrc(c);
		var mediaHtml = heroPoster
			? '<div class="wsp-pop-hero-media"><img data-wsp-poster-img src="' + escapeHtml(heroPoster) + '" alt="' + escapeHtml(c.headline || c.name) + '" loading="eager" /></div>'
			: '';
		var badgeHtml = c.badgeText ? '<div class="wsp-pop-badge">' + escapeHtml(c.badgeText) + '</div>' : '';
		var headHtml = c.headline ? '<h3 class="wsp-pop-title">' + escapeHtml(c.headline) + '</h3>' : '';
		var subHtml = c.subheadline ? '<p class="wsp-pop-sub">' + escapeHtml(c.subheadline) + '</p>' : '';
		var cdHtml = c.showCountdown ? ('<div class="wsp-pop-cd-wrap"><span class="wsp-pop-cd-lbl">' + escapeHtml(popText('endsIn', 'Ends in', c)) + ':</span>' + buildCountdownHtml(false, false, c) + '</div>') : '';
		var cpnHtml = c.couponCode
			? '<div class="wsp-pop-coupon-box">' +
				'<code class="wsp-pop-coupon-code">' + escapeHtml(c.couponCode) + '</code>' +
				'<div class="wsp-pop-coupon-btns">' +
					'<button type="button" class="wsp-pop-cpn-btn" data-wsp-pop-copy>' + escapeHtml(popText('copyCode', 'Copy Code', c)) + '</button>' +
					(c.autoApplyCoupon ? '<button type="button" class="wsp-pop-cpn-btn is-primary" data-wsp-pop-apply>' + escapeHtml(popText('applyCoupon', 'Apply Code', c)) + '</button>' : '') +
				'</div>' +
			  '</div>'
			: '';
		var prodsHtml = buildCampaignProductsHtml(c);
		var ctaHtml = c.ctaLabel
			? '<div class="wsp-pop-actions">' +
				'<a class="wsp-pop-cta" href="' + escapeHtml(c.ctaUrl || '#') + '" data-wsp-pop-cta>' + escapeHtml(c.ctaLabel) + '</a>' +
			  '</div>'
			: '';

		return closeBar + '<div class="wsp-pop-card-surface">' +
			mediaHtml + '<div class="wsp-pop-body">' +
				badgeHtml + headHtml + subHtml + cdHtml + cpnHtml + '<div class="wsp-pop-toast" data-wsp-pop-toast hidden></div>' + prodsHtml + ctaHtml +
			'</div>' +
		'</div>';
	}

	function applyCampaignThemeVars(el, c) {
		el.style.setProperty('--wsp-pop-bg', c.bgColor || '#0E0E13');
		el.style.setProperty('--wsp-pop-ink', c.textColor || '#F8F5EE');
		el.style.setProperty('--wsp-pop-muted', c.mutedColor || '#B5AEA3');
		el.style.setProperty('--wsp-pop-accent', c.accentColor || '#D4AF37');
		el.style.setProperty('--wsp-pop-btn-tx', c.btnTextColor || '#FFFFFF');
		el.style.setProperty('--wsp-pop-maxw', (parseInt(c.maxWidthPx || 640, 10) || 640) + 'px');
	}

	function showToast(rootEl, msg, isErr) {
		var tEl = rootEl.querySelector('[data-wsp-pop-toast]');
		if (!tEl || !msg) return;
		tEl.textContent = msg;
		tEl.classList.remove('is-err', 'is-ok');
		tEl.classList.add(isErr ? 'is-err' : 'is-ok');
		tEl.removeAttribute('hidden');
	}

	function bindCampaignInteractions(rootEl, c, closeFn) {
		if (c.imageDesktopUrl && c.imageMobileUrl) {
			var onResize = function () {
				if (!document.body.contains(rootEl)) {
					window.removeEventListener('resize', onResize);
					return;
				}
				var im = rootEl.querySelector('[data-wsp-poster-img]');
				if (im) im.src = pickPosterSrc(c);
			};
			window.addEventListener('resize', onResize, { passive: true });
		}

		startCountdownLoop(rootEl, c);

		rootEl.addEventListener('click', function (ev) {
			var t = ev.target;
			if (!t || !t.closest) return;

			if (t.closest('[data-wsp-pop-close]')) {
				ev.preventDefault();
				trackPopupEvent(c.id, 'close');
				markCampaignDismissed(c);
				closeFn();
				return;
			}

			var copyBtn = t.closest('[data-wsp-pop-copy]');
			if (copyBtn && c.couponCode) {
				ev.preventDefault();
				copyString(c.couponCode);
				copyBtn.textContent = popText('copied', 'Copied!', c);
				trackPopupEvent(c.id, 'convert');
				markCampaignConverted(c);
				return;
			}

			var applyBtn = t.closest('[data-wsp-pop-apply], [data-wsp-pop-apply-copy]');
			if (applyBtn && c.couponCode) {
				ev.preventDefault();
				copyString(c.couponCode);
				if (!c.autoApplyCoupon) {
					markCampaignConverted(c);
					showToast(rootEl, popText('copied', 'Copied!', c) + ' (' + c.couponCode + ')', false);
					trackPopupEvent(c.id, 'convert');
					return;
				}
				applyBtn.disabled = true;
				postAjax('wsp_popup_apply_coupon', {
					coupon_code: c.couponCode,
					campaign_id: c.id,
					page_lang: detectPageLang(),
					cfg_lang: normLang2(cfg.lang),
					current_url: window.location.href
				}, function (res) {
					applyBtn.disabled = false;
					if (res && res.success) {
						markCampaignConverted(c);
						showToast(rootEl, (res.data && res.data.message) || popText('copied', 'Copied!', c), false);
						if (window.jQuery) {
							window.jQuery(document.body).trigger('wc_fragment_refresh').trigger('update_checkout');
						}
					} else {
						showToast(rootEl, (res && res.data && res.data.message) || popText('invalidCoupon', 'Invalid coupon', c), true);
					}
				});
				return;
			}

			var atcBtn = t.closest('[data-wsp-pop-atc]');
			if (atcBtn) {
				ev.preventDefault();
				var pid = parseInt(atcBtn.getAttribute('data-wsp-pop-atc') || '0', 10);
				if (!pid) return;
				atcBtn.disabled = true;
				var wcAjaxUrl = cfg.ajaxUrl.indexOf('admin-ajax.php') !== -1
					? (window.wc_add_to_cart_params && window.wc_add_to_cart_params.wc_ajax_url
						? window.wc_add_to_cart_params.wc_ajax_url.replace('%%endpoint%%', 'add_to_cart')
						: '/?wc-ajax=add_to_cart')
					: '/?wc-ajax=add_to_cart';
				var fd = new FormData();
				fd.append('product_id', String(pid));
				fd.append('quantity', '1');
				fetch(wcAjaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
					.then(function (r) { return r.json(); })
					.then(function (res) {
						atcBtn.disabled = false;
						if (res && !res.error) {
							atcBtn.classList.add('is-added');
							atcBtn.textContent = popText('added', 'Added', c);
							trackPopupEvent(c.id, 'convert');
							markCampaignConverted(c);
							if (window.jQuery && res.fragments) {
								window.jQuery(document.body).trigger('added_to_cart', [res.fragments, res.cart_hash]);
							}
						}
					})
					.catch(function () { atcBtn.disabled = false; });
				return;
			}

			var ctaEl = t.closest('[data-wsp-pop-cta]');
			if (ctaEl) {
				trackPopupEvent(c.id, 'click');
				var href = ctaEl.getAttribute('href') || '';
				if (c.couponCode && c.autoApplyCoupon) {
					ev.preventDefault();
					copyString(c.couponCode);
					markCampaignConverted(c);
					postAjax('wsp_popup_apply_coupon', {
						coupon_code: c.couponCode,
						campaign_id: c.id,
						page_lang: detectPageLang(),
						cfg_lang: normLang2(cfg.lang),
						current_url: window.location.href
					}, function (res) {
						if (res && res.success) {
							showToast(rootEl, (res.data && res.data.message) || '', false);
						}
						if (href && href !== '#') {
							setTimeout(function () { window.location.href = href; }, 520);
						}
					});
					return;
				}
				if (href === '#' || !href) {
					ev.preventDefault();
					closeFn();
				}
				return;
			}

			if (t.closest('[data-wsp-pop-click]')) {
				trackPopupEvent(c.id, 'click');
			}
		});
	}

	function renderCampaign(c, overridePlacement) {
		if (!c || !matchesDevice(c)) return;
		if (c.templateCssUrl) {
			ensureTemplateCss(c.templateCssUrl);
		}
		var placement = overridePlacement || c.placement || 'center_modal';
		var isRtl = (typeof c.isRtl === 'boolean') ? c.isRtl : (!!cfg.isRtl || document.documentElement.dir === 'rtl');
		var dirCls = isRtl ? ' is-rtl' : ' is-ltr';
		var darkCls = c.isDark ? ' is-dark' : ' is-light';
		var modeCls = ' is-mode-' + (c.contentMode || 'rich_card');

		if (placement === 'sticky_bar') {
			if (activeStickyBarEl) activeStickyBarEl.remove();
			var posCls = (c.position === 'bottom_bar') ? ' is-pos-bottom_bar' : ' is-pos-top_bar';
			var bar = document.createElement('aside');
			bar.className = 'wsp-pop-bar' + dirCls + darkCls + posCls;
			bar.dir = isRtl ? 'rtl' : 'ltr';
			applyCampaignThemeVars(bar, c);
			bar.innerHTML = buildCampaignInnerHtml(c);
			document.body.appendChild(bar);
			activeStickyBarEl = bar;
			trackPopupEvent(c.id, 'impression');
			bindCampaignInteractions(bar, c, function () {
				bar.remove();
				activeStickyBarEl = null;
			});
			return;
		}

		if (activeOverlayEl) activeOverlayEl.remove();

		if (placement === 'floating_teaser') {
			var teaserPos = ' is-pos-' + (c.position && c.position !== 'center' ? c.position : 'bottom_start');
			var teaser = document.createElement('div');
			teaser.className = 'wsp-pop-teaser' + dirCls + teaserPos;
			teaser.dir = isRtl ? 'rtl' : 'ltr';
			applyCampaignThemeVars(teaser, c);
			teaser.innerHTML = '<button type="button" class="wsp-pop-teaser-btn">' +
				'<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 12v10H4V12"/><path d="M2 7h20v5H2z"/><path d="M12 22V7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/></svg>' +
				'<span>' + escapeHtml(c.teaserLabel || c.badgeText || popText('specialOffer', 'Special Offer', c)) + '</span>' +
				'</button><button type="button" class="wsp-pop-teaser-x" aria-label="' + escapeHtml(popText('close', 'Close', c)) + '">' + CLOSE_SVG + '</button>';
			document.body.appendChild(teaser);
			activeOverlayEl = teaser;
			trackPopupEvent(c.id, 'impression');
			teaser.querySelector('.wsp-pop-teaser-btn').addEventListener('click', function () {
				teaser.remove();
				activeOverlayEl = null;
				renderCampaign(c, 'center_modal');
			});
			teaser.querySelector('.wsp-pop-teaser-x').addEventListener('click', function () {
				trackPopupEvent(c.id, 'close');
				markCampaignDismissed(c);
				teaser.remove();
				activeOverlayEl = null;
			});
			return;
		}

		if (placement === 'corner_slide') {
			var cPos = ' is-pos-' + (c.position && c.position !== 'center' ? c.position : 'bottom_start');
			var slide = document.createElement('aside');
			slide.className = 'wsp-pop-slide' + dirCls + darkCls + modeCls + cPos;
			slide.dir = isRtl ? 'rtl' : 'ltr';
			applyCampaignThemeVars(slide, c);
			slide.innerHTML = buildCampaignInnerHtml(c);
			document.body.appendChild(slide);
			activeOverlayEl = slide;
			trackPopupEvent(c.id, 'impression');
			bindCampaignInteractions(slide, c, function () {
				slide.remove();
				activeOverlayEl = null;
			});
			return;
		}

		// Default: center_modal
		var backdrop = document.createElement('div');
		backdrop.className = 'wsp-pop-backdrop' + dirCls;
		backdrop.dir = isRtl ? 'rtl' : 'ltr';
		var modal = document.createElement('div');
		modal.className = 'wsp-pop-modal' + darkCls + modeCls;
		modal.setAttribute('role', 'dialog');
		modal.setAttribute('aria-modal', 'true');
		applyCampaignThemeVars(modal, c);
		modal.innerHTML = buildCampaignInnerHtml(c);
		backdrop.appendChild(modal);
		document.body.appendChild(backdrop);
		activeOverlayEl = backdrop;
		trackPopupEvent(c.id, 'impression');

		function closeModal() {
			document.removeEventListener('keydown', onEsc);
			backdrop.remove();
			activeOverlayEl = null;
		}
		function onEsc(ev) {
			if (ev.key === 'Escape') {
				trackPopupEvent(c.id, 'close');
				markCampaignDismissed(c);
				closeModal();
			}
		}
		document.addEventListener('keydown', onEsc);
		backdrop.addEventListener('click', function (ev) {
			if (ev.target === backdrop || (ev.target.classList && ev.target.classList.contains('wsp-pop-close-bar'))) {
				trackPopupEvent(c.id, 'close');
				markCampaignDismissed(c);
				closeModal();
			}
		});
		bindCampaignInteractions(modal, c, closeModal);
	}

	function armCampaignTrigger(c, isStickySlot) {
		var fired = false;
		function fire() {
			if (fired) return;
			if (!isStickySlot && activeOverlayEl) return;
			if (isStickySlot && activeStickyBarEl) return;
			if (isCampaignDismissed(c)) return;
			fired = true;
			renderCampaign(c);
		}

		var trig = c.triggerType || 'time_delay';
		if (trig === 'immediate') {
			fire();
			return;
		}
		if (trig === 'time_delay') {
			setTimeout(fire, Math.max(0, parseInt(c.delaySec || 3, 10)) * 1000);
			return;
		}
		if (trig === 'scroll_pct') {
			var ratio = Math.max(5, Math.min(95, parseInt(c.scrollPct || 35, 10))) / 100;
			var onSc = function () {
				var docH = document.documentElement.scrollHeight - window.innerHeight;
				if (docH > 120 && (window.scrollY / docH) >= ratio) {
					window.removeEventListener('scroll', onSc);
					fire();
				}
			};
			window.addEventListener('scroll', onSc, { passive: true });
			return;
		}
		if (trig === 'exit_intent') {
			var onEx = function (ev) {
				if (ev.clientY <= 10) {
					document.removeEventListener('mouseleave', onEx);
					fire();
				}
			};
			document.addEventListener('mouseleave', onEx);
			return;
		}
		if (trig === 'idle_sec') {
			var idleMs = Math.max(3, parseInt(c.idleSec || 15, 10)) * 1000;
			var idleT = null;
			var resetIdle = function () {
				if (fired) return;
				clearTimeout(idleT);
				idleT = setTimeout(fire, idleMs);
			};
			['mousemove', 'keydown', 'scroll', 'touchstart'].forEach(function (eName) {
				document.addEventListener(eName, resetIdle, { passive: true });
			});
			resetIdle();
			return;
		}
		if (trig === 'click_selector' && c.triggerSelector) {
			document.addEventListener('click', function (ev) {
				try {
					if (ev.target && ev.target.closest && ev.target.closest(c.triggerSelector)) {
						ev.preventDefault();
						fired = false;
						renderCampaign(c, c.placement === 'sticky_bar' ? 'sticky_bar' : 'center_modal');
					}
				} catch (e) {}
			});
		}
	}

	function getPreviewPopupId() {
		if (cfg.previewPopupId) return String(cfg.previewPopupId);
		try {
			var sp = new URLSearchParams(window.location.search || '');
			return sp.get('wsp_preview_popup') || '';
		} catch (e) {
			return '';
		}
	}

	function initPopupStudio(onComplete) {
		var previewId = getPreviewPopupId();
		if ((!parseInt(cfg.hasPopups || 0, 10) && !previewId) || (!previewId && parseInt(cfg.isCheckout || 0, 10) === 1)) {
			if (onComplete) onComplete();
			return;
		}
		var payload = {
			is_front: cfg.isFront || 0,
			is_shop: cfg.isShop || 0,
			is_product: cfg.isProduct || 0,
			is_category: cfg.isCategory || 0,
			is_cart: cfg.isCart || 0,
			cart_count: cfg.cartCount || 0,
			cat_ids: (cfg.catIds || []).join(','),
			current_url: window.location.href,
			page_lang: detectPageLang(),
			cfg_lang: normLang2(cfg.lang)
		};
		if (previewId) {
			payload.preview_id = previewId;
		}
		postAjax('wsp_get_active_popups', payload, function (res) {
			if (res && res.success && res.data) {
				if (res.data.detectedLang) {
					AJAX_DETECTED_LANG = normLang2(res.data.detectedLang) || AJAX_DETECTED_LANG;
				}
				if (res.data.popupI18n && typeof res.data.popupI18n === 'object') {
					POP_I18N = res.data.popupI18n;
				}
			}
			var list = (res && res.success && res.data && Array.isArray(res.data.campaigns)) ? res.data.campaigns : [];
			var stickyAssigned = false;
			var overlayAssigned = false;

			list.forEach(function (c) {
				if (!c.isPreview && !matchesDevice(c)) return;
				if (!c.isPreview && c.triggerType !== 'click_selector' && isCampaignDismissed(c)) return;

				if (c.placement === 'sticky_bar') {
					if (!stickyAssigned) {
						stickyAssigned = true;
						armCampaignTrigger(c, true);
					}
					return;
				}
				if (!overlayAssigned || c.triggerType === 'click_selector' || c.isPreview) {
					if (c.triggerType !== 'click_selector') {
						overlayAssigned = true;
						if (c.suppressNudge) {
							popupSuppressesNudge = true;
						}
					}
					armCampaignTrigger(c, false);
				}
			});

			if (onComplete) onComplete();
		});
	}

	function bootGrowthEngine() {
		refreshRuntimeCfg();
		AJAX_DETECTED_LANG = '';
		POP_I18N = cfg.popupI18n || {};
		if (!cfg.ajaxUrl && !cfg.fallbackAjaxUrl) return;
		initCarousels();
		prefillGuestPdaEmails();
		syncStoredWishlists();
		initPopupStudio(function () {
			initNudgeTriggers();
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', bootGrowthEngine);
	} else {
		bootGrowthEngine();
	}

	window.addEventListener('pageshow', function (ev) {
		if (!ev || !ev.persisted) return;
		if (activeOverlayEl) { activeOverlayEl.remove(); activeOverlayEl = null; }
		if (activeStickyBarEl) { activeStickyBarEl.remove(); activeStickyBarEl = null; }
		AJAX_DETECTED_LANG = '';
		POP_I18N = cfg.popupI18n || {};
		initPopupStudio();
	});
})();
