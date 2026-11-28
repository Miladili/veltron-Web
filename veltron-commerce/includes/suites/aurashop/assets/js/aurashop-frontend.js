/**
 * Veltron Commerce Smart Filter & Archive Suite — Frontend Controller
 *
 * - Instant AJAX Filtering (Unified Taxonomies + Description-Extracted Smart Specs `as_spec_*`)
 * - Zero Duplicate Filter Buttons (Smart Desktop/Mobile Trigger Deduplication)
 * - Live Card Variation Swatch Photo Preview
 * - Seamless WoodMart Side Mini-Cart (`.cart-widget-side`) Auto-Open + Header/Drawer Isolation
 */
(function () {
	'use strict';

	var Config = window.AuraShopConfig || {
		ajaxUrl: '/wp-admin/admin-ajax.php',
		restUrl: '/wp-json/aurashop/v1/',
		nonce: '',
		atcNonce: '',
		lang: 'de',
		isRtl: false,
		persianDigits: false,
		isWoodMart: false,
		woodmartConfig: { selectors: { archiveContainers: ['ul.products'] } },
		currency: { symbol: '€', position: 'right_space', decimals: 2, thousandSep: '.', decimalSep: ',' },
		strings: {}
	};

	function getRuntimeConfig(fw, aw) {
		var live = window.AuraShopConfig || {};
		var srcFw = fw || getPrimaryFilterWidget();
		var srcAw = aw || getPrimaryArchiveWidget();
		var ep = (srcFw && srcFw.getAttribute && srcFw.getAttribute('data-as-endpoint')) ||
			(srcAw && srcAw.getAttribute && srcAw.getAttribute('data-as-endpoint')) ||
			live.ajaxUrl || Config.ajaxUrl || '/wp-admin/admin-ajax.php';
		var rest = (srcFw && srcFw.getAttribute && srcFw.getAttribute('data-as-rest')) ||
			(srcAw && srcAw.getAttribute && srcAw.getAttribute('data-as-rest')) ||
			live.restUrl || Config.restUrl || '/wp-json/aurashop/v1/';
		var nonce = live.nonce ||
			(srcFw && srcFw.getAttribute && srcFw.getAttribute('data-as-nonce')) ||
			(srcAw && srcAw.getAttribute && srcAw.getAttribute('data-as-nonce')) ||
			Config.nonce || '';
		return {
			ajaxUrl: ep,
			restUrl: rest,
			nonce: nonce,
			atcNonce: live.atcNonce || Config.atcNonce || '',
			lang: live.lang || Config.lang || 'de',
			isRtl: (typeof live.isRtl === 'boolean') ? live.isRtl : !!Config.isRtl,
			persianDigits: (typeof live.persianDigits === 'boolean') ? live.persianDigits : !!Config.persianDigits,
			isWoodMart: (typeof live.isWoodMart === 'boolean') ? live.isWoodMart : !!Config.isWoodMart,
			woodmartConfig: live.woodmartConfig || Config.woodmartConfig || { selectors: { archiveContainers: ['ul.products'] } },
			currency: live.currency || Config.currency || { symbol: '€', position: 'right_space', decimals: 2, thousandSep: '.', decimalSep: ',' },
			strings: live.strings || Config.strings || {}
		};
	}

	/**
	 * Safe window.matchMedia wrapper (v3.6.3).
	 * Some embedded/older environments expose no matchMedia at all; calling it directly
	 * used to throw during boot, which killed the WHOLE script (no swatches, no add to cart).
	 */
	function mediaMatches(query) {
		try {
			if (window.matchMedia && typeof window.matchMedia === 'function') {
				return !!window.matchMedia(query).matches;
			}
		} catch (e) { /* ignore */ }
		return false;
	}

	var activeAbortController = null;
	var debounceTimer = null;
	var infiniteObserver = null;
	var lastSearch = window.location.search;
	var auraShopUsedHistory = false;
	var wishlistSet = loadLocalSet('aurashop_wishlist');
	var compareSet = loadLocalSet('aurashop_compare');

	/* ======================================================================
	   1. UTILITIES (Language Detection, Number & Price Formatting, Storage)
	   ====================================================================== */
	function getActiveLang(contextObj) {
		if (contextObj && typeof contextObj.lang === 'string' && contextObj.lang.length >= 2) {
			return contextObj.lang.slice(0, 2).toLowerCase();
		}
		var ctxEl = document.querySelector('[data-as-context]');
		if (ctxEl) {
			try {
				var parsed = JSON.parse(ctxEl.getAttribute('data-as-context') || '{}');
				if (parsed && parsed.lang && parsed.lang.length >= 2) {
					return parsed.lang.slice(0, 2).toLowerCase();
				}
			} catch (e) {}
		}
		var m = window.location.pathname.match(/^\/([a-z]{2})(?:[-_][a-zA-Z]{2})?(?:\/|$)/);
		if (m && m[1]) {
			return m[1].toLowerCase();
		}
		var htmlLang = (document.documentElement && document.documentElement.getAttribute('lang')) || '';
		if (htmlLang.length >= 2) {
			return htmlLang.slice(0, 2).toLowerCase();
		}
		return (Config.lang || 'de').slice(0, 2).toLowerCase();
	}

	function parseLocalizedNumber(val) {
		if (val == null || val === '') return NaN;
		var s = String(val)
			.replace(/[۰-۹]/g, function (d) { return String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d)); })
			.replace(/[٠-٩]/g, function (d) { return String('٠١٢٣٤٥٦٧٨٩'.indexOf(d)); })
			.replace(/[٬,\s]/g, '');
		if (s === '') return NaN;
		var n = parseFloat(s);
		return isFinite(n) ? n : NaN;
	}

	function formatDigits(val) {
		var cfg = getRuntimeConfig();
		var s = String(val == null ? '' : val);
		if (!cfg.persianDigits) return s;
		var fa = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
		return s.replace(/\d/g, function (d) {
			return fa[parseInt(d, 10)];
		});
	}

	function formatCurrency(amount) {
		var cfg = getRuntimeConfig();
		var n = Math.round(Number(amount) || 0);
		var sep = (cfg.currency && cfg.currency.thousandSep) ? cfg.currency.thousandSep : '.';
		var numStr = n.toString().replace(/\B(?=(\d{3})+(?!\d))/g, sep);
		var sym = (cfg.currency && cfg.currency.symbol) ? cfg.currency.symbol : '€';
		var pos = (cfg.currency && cfg.currency.position) ? cfg.currency.position : 'right_space';
		var out = numStr + ' ' + sym;
		if (pos === 'left') out = sym + numStr;
		else if (pos === 'left_space') out = sym + ' ' + numStr;
		else if (pos === 'right') out = numStr + sym;
		return formatDigits(out);
	}

	function loadLocalSet(key) {
		try {
			var raw = window.localStorage.getItem(key);
			var arr = raw ? JSON.parse(raw) : [];
			return Array.isArray(arr) ? arr.map(String) : [];
		} catch (e) {
			return [];
		}
	}

	function saveLocalSet(key, arr) {
		try {
			window.localStorage.setItem(key, JSON.stringify(arr));
		} catch (e) {
			// Ignore storage errors
		}
	}

	/* ======================================================================
	   2. SMART DEDUPLICATION & BODY PORTAL HELPERS
	   ====================================================================== */
	function isElementorPreviewEnv() {
		if (window.location && window.location.search && window.location.search.indexOf('elementor-preview=') !== -1) {
			return true;
		}
		if (window.elementorFrontend && typeof window.elementorFrontend.isEditMode === 'function' && window.elementorFrontend.isEditMode()) {
			return true;
		}
		return false;
	}

	function setBtnHidden(el, hide) {
		if (!el) return;
		el.hidden = !!hide;
		el.classList.toggle('as-force-hidden', !!hide);
	}

	function isElementVisible(el) {
		if (!el) return false;
		if (el.classList && el.classList.contains('is-drawer-open')) return true;
		try {
			var cs = window.getComputedStyle(el);
			if (cs && (cs.display === 'none' || cs.visibility === 'hidden')) return false;
			if (el.offsetWidth > 0 || el.offsetHeight > 0 || (el.getClientRects && el.getClientRects().length > 0)) {
				return true;
			}
		} catch (e) {}
		return false;
	}

	function getAllFilterWidgets() {
		return Array.prototype.slice.call(document.querySelectorAll('.as-filter-widget:not(.as-filter-portal)'));
	}

	function getPrimaryFilterWidget() {
		var openPortal = document.querySelector('.as-filter-portal.is-drawer-open');
		if (openPortal && openPortal._asSourceWidget) return openPortal._asSourceWidget;
		var all = getAllFilterWidgets();
		for (var i = 0; i < all.length; i++) {
			if (isElementVisible(all[i])) return all[i];
		}
		return all[0] || null;
	}

	function getAllArchiveWidgets() {
		return Array.prototype.slice.call(document.querySelectorAll('[data-as-archive-widget]'));
	}

	function getPrimaryArchiveWidget() {
		var all = getAllArchiveWidgets();
		for (var i = 0; i < all.length; i++) {
			if (isElementVisible(all[i])) return all[i];
		}
		return all[0] || null;
	}

	function getFilterRoots(fw) {
		var roots = [];
		if (fw) roots.push(fw);
		if (fw && fw._asPortal && fw._asPortal !== fw) roots.push(fw._asPortal);
		getAllFilterWidgets().forEach(function (other) {
			if (other !== fw) roots.push(other);
			if (other._asPortal && roots.indexOf(other._asPortal) === -1) roots.push(other._asPortal);
		});
		return roots;
	}

	function getFilterPanelRoot(fw) {
		if (!fw) return null;
		if (fw._asPortal) {
			var pPanel = fw._asPortal.querySelector('.as-filter-panel');
			if (pPanel) return pPanel;
		}
		return fw.querySelector('.as-filter-panel') || fw;
	}

	function mountFilterDrawerPortal(fw) {
		if (!fw) return null;
		if (fw._asPortalTimer) {
			clearTimeout(fw._asPortalTimer);
			fw._asPortalTimer = null;
		}
		if (fw._asPortal && fw._asPortal.parentNode === document.body) {
			return fw._asPortal;
		}

		var backdrop = fw.querySelector('.as-drawer-backdrop');
		var panel = fw.querySelector('.as-filter-panel');
		if (!panel && !backdrop) return null;

		var anchor = fw._asPortalAnchor;
		if (!anchor || anchor.parentNode !== fw) {
			anchor = document.createElement('span');
			anchor.className = 'as-filter-portal-anchor';
			anchor.hidden = true;
			var firstTarget = backdrop || panel;
			fw.insertBefore(anchor, firstTarget);
			fw._asPortalAnchor = anchor;
		}

		var portal = document.createElement('div');
		var cleanClasses = fw.className
			.split(/\s+/)
			.filter(function (c) { return c && c !== 'is-drawer-open' && c !== 'as-filter-portal'; });
		cleanClasses.push('as-filter-portal');
		portal.className = cleanClasses.join(' ');

		var inlineStyle = fw.getAttribute('style');
		if (inlineStyle) {
			portal.setAttribute('style', inlineStyle);
		}
		var designAttr = fw.getAttribute('data-as-filter-design');
		if (designAttr) portal.setAttribute('data-as-filter-design', designAttr);
		var modeAttr = fw.getAttribute('data-as-target-mode');
		if (modeAttr) portal.setAttribute('data-as-target-mode', modeAttr);

		var dir = fw.getAttribute('dir');
		if (!dir && window.getComputedStyle) {
			dir = window.getComputedStyle(fw).direction;
		}
		if (dir === 'rtl' || dir === 'ltr') {
			portal.setAttribute('dir', dir);
		}

		if (backdrop) portal.appendChild(backdrop);
		if (panel) portal.appendChild(panel);
		document.body.appendChild(portal);

		fw._asPortal = portal;
		portal._asSourceWidget = fw;

		portal.querySelectorAll('[data-as-price-wrap]').forEach(updatePriceSliderUI);
		return portal;
	}

	function unmountFilterDrawerPortal(fw, immediate) {
		if (!fw || !fw._asPortal) return;
		if (fw._asPortalTimer) {
			clearTimeout(fw._asPortalTimer);
			fw._asPortalTimer = null;
		}

		var restoreNow = function () {
			fw._asPortalTimer = null;
			if (fw.classList.contains('is-drawer-open')) return;
			var portal = fw._asPortal;
			if (!portal) return;

			var backdrop = portal.querySelector('.as-drawer-backdrop');
			var panel = portal.querySelector('.as-filter-panel');
			var anchor = fw._asPortalAnchor;

			if (fw.isConnected) {
				if (anchor && anchor.parentNode === fw) {
					if (backdrop) fw.insertBefore(backdrop, anchor);
					if (panel) fw.insertBefore(panel, anchor);
					anchor.remove();
				} else {
					if (backdrop) fw.appendChild(backdrop);
					if (panel) fw.appendChild(panel);
				}
			}

			if (portal.parentNode) {
				portal.parentNode.removeChild(portal);
			}
			delete fw._asPortal;
			delete fw._asPortalAnchor;
			delete portal._asSourceWidget;
			fw.querySelectorAll('[data-as-price-wrap]').forEach(updatePriceSliderUI);
		};

		if (immediate) {
			restoreNow();
		} else {
			fw._asPortalTimer = setTimeout(restoreNow, 360);
		}
	}

	function syncTabletResponsiveLayout() {
		document.querySelectorAll('.as-tablet-shop-row').forEach(function (n) { n.classList.remove('as-tablet-shop-row'); });
		document.querySelectorAll('.as-tablet-filter-col').forEach(function (n) { n.classList.remove('as-tablet-filter-col'); });
		document.querySelectorAll('.as-tablet-filter-col-empty').forEach(function (n) { n.classList.remove('as-tablet-filter-col-empty'); });
		document.querySelectorAll('.as-tablet-archive-col').forEach(function (n) { n.classList.remove('as-tablet-archive-col'); });

		if (!mediaMatches('(max-width: 1024px)')) {
			return;
		}
		var filterWidget = getPrimaryFilterWidget();
		var archiveWidget = document.querySelector('[data-as-archive-widget]');
		if (!filterWidget || !archiveWidget) {
			return;
		}

		var colSel = '.wsp-shop-takeover-sidebar, .wsp-shop-takeover-main, .e-con.e-child, .elementor-column, aside.sidebar-container, .sidebar-container, .wd-content-area, .site-content, #primary';
		var filterCol = filterWidget.closest(colSel);
		var archiveCol = archiveWidget.closest(colSel);
		if (!filterCol || !archiveCol || filterCol === archiveCol) {
			return;
		}

		// Walk up from filterCol to find nearest shared container with archiveCol
		var shared = filterCol.parentElement;
		while (shared && shared !== document.body && !shared.contains(archiveCol)) {
			filterCol = shared;
			shared = shared.parentElement;
		}
		if (!shared || shared === document.body) {
			return;
		}
		var aCol = archiveCol;
		while (aCol.parentElement && aCol.parentElement !== shared) {
			aCol = aCol.parentElement;
		}
		if (filterCol === aCol || filterCol.contains(aCol) || aCol.contains(filterCol)) {
			return;
		}

		shared.classList.add('as-tablet-shop-row');
		filterCol.classList.add('as-tablet-filter-col');
		aCol.classList.add('as-tablet-archive-col');

		var hasPillbar = filterWidget.classList.contains('has-desktop-pillbar');
		var hasDrawer = filterWidget.classList.contains('has-mobile-drawer');
		if (hasDrawer && !hasPillbar) {
			var visibleFloat = filterWidget.querySelector('.as-mobile-float-trigger:not([hidden]):not(.as-force-hidden)');
			var siblingsInCol = filterCol.querySelectorAll('.elementor-widget:not(.elementor-widget-aurashop_smart_filter)');
			if (!visibleFloat && siblingsInCol.length === 0) {
				filterCol.classList.add('as-tablet-filter-col-empty');
			}
		}
	}

	function syncFilterTriggerButtons() {
		var filterWidget = getPrimaryFilterWidget();
		var archiveWidget = document.querySelector('[data-as-archive-widget]');
		var toolbarBtns = document.querySelectorAll('[data-as-role="toolbar-filter-btn"]');
		var mobileFloatBtns = document.querySelectorAll('[data-as-role="mobile-float-btn"]');
		var isMobile = mediaMatches('(max-width: 1024px)');

		// Case A: Archive Widget exists WITHOUT any Filter Widget on the page -> hide dead toolbar filter button
		if (!filterWidget) {
			toolbarBtns.forEach(function (btn) {
				setBtnHidden(btn, true);
			});
			syncTabletResponsiveLayout();
			return;
		}

		var design = filterWidget.getAttribute('data-as-filter-design') || 'design_1';

		// Case B: Both Filter Widget AND Archive Toolbar Filter Button exist on the page
		if (archiveWidget && toolbarBtns.length > 0) {
			// Always hide floating bottom mobile button when Archive Toolbar already provides a Filter button!
			mobileFloatBtns.forEach(function (mBtn) {
				setBtnHidden(mBtn, true);
			});

			toolbarBtns.forEach(function (tBtn) {
				if (design === 'design_2') {
					setBtnHidden(tBtn, true);
				} else {
					setBtnHidden(tBtn, !isMobile);
				}
			});
		} else {
			// Case C: Filter Widget standalone (e.g. paired with WoodMart's native loop)
			var wmFilterBtns = document.querySelectorAll('.wd-filter-buttons, .wd-shoplayout-filter-btn');
			wmFilterBtns.forEach(function (wb) {
				wb.style.display = 'none';
			});

			mobileFloatBtns.forEach(function (mBtn) {
				if (design === 'design_2') {
					setBtnHidden(mBtn, true);
				} else {
					setBtnHidden(mBtn, !isMobile);
				}
			});
		}
		syncTabletResponsiveLayout();
	}

	/* ======================================================================
	   3. COLLECT ACTIVE FILTER STATE FROM DOM
	   ====================================================================== */
	function collectFilterState(overrides) {
		var state = {};
		var filterWidget = getPrimaryFilterWidget();

		if (filterWidget) {
			// Read checked inputs across BOTH .as-horiz-bar AND .as-filter-panel (including body-portaled drawer!)
			var grouped = {};
			var scopes = [filterWidget];
			if (filterWidget._asPortal && filterWidget._asPortal !== filterWidget) {
				scopes.push(filterWidget._asPortal);
			}
			scopes.forEach(function (scopeRoot) {
				scopeRoot.querySelectorAll('input[data-as-filter-input]:checked').forEach(function (inp) {
					var name = inp.name;
					var val = inp.value;
					if (!name || !val) return;
					if (!grouped[name]) grouped[name] = [];
					if (grouped[name].indexOf(val) === -1) {
						grouped[name].push(val);
					}
				});
			});

			Object.keys(grouped).forEach(function (name) {
				state[name] = grouped[name].join(',');
			});

			// Search keyword (reads either horizontal bar or sidebar input cleanly)
			var sInput = null;
			for (var si = 0; si < scopes.length; si++) {
				var cand = scopes[si].querySelector('[data-as-search-input]');
				if (cand && cand.value.trim() !== '') {
					sInput = cand;
					break;
				}
				if (!sInput && cand) sInput = cand;
			}
			if (sInput && sInput.value.trim() !== '') {
				state.as_search = sInput.value.trim();
			}

			// Price Range Slider
			var pWrap = null;
			for (var pi = 0; pi < scopes.length; pi++) {
				pWrap = scopes[pi].querySelector('[data-as-price-wrap]');
				if (pWrap) break;
			}
			if (pWrap) {
				var minB = parseFloat(pWrap.getAttribute('data-min-bound') || '0');
				var maxB = parseFloat(pWrap.getAttribute('data-max-bound') || '0');
				var rMin = pWrap.querySelector('[data-as-range-min]');
				var rMax = pWrap.querySelector('[data-as-range-max]');
				if (rMin && rMax) {
					var cMin = parseFloat(rMin.value);
					var cMax = parseFloat(rMax.value);
					if (!isNaN(cMin) && cMin > minB) state.min_price = String(cMin);
					if (!isNaN(cMax) && cMax < maxB) state.max_price = String(cMax);
				}
			}
		} else {
			// Standalone Archive Widget: preserve existing URL query params
			var sp = new URLSearchParams(window.location.search);
			sp.forEach(function (v, k) {
				if (v !== '') state[k] = v;
			});
		}

		// Archive Toolbar State (Sort, Per-Page, Columns)
		var sortSel = document.querySelector('[data-as-orderby]');
		if (sortSel && sortSel.value && sortSel.value !== 'menu_order') {
			state.orderby = sortSel.value;
		}

		var activePp = document.querySelector('.as-pp-link.is-active');
		if (activePp && activePp.getAttribute('data-as-per-page')) {
			state.per_page = activePp.getAttribute('data-as-per-page');
		}

		var activeCol = document.querySelector('.as-col-switch.is-active');
		if (activeCol && activeCol.getAttribute('data-as-cols')) {
			state.per_row = activeCol.getAttribute('data-as-cols');
		}

		if (overrides && typeof overrides === 'object') {
			Object.keys(overrides).forEach(function (k) {
				if (overrides[k] === null || overrides[k] === '') {
					delete state[k];
				} else {
					state[k] = String(overrides[k]);
				}
			});
		}

		return state;
	}

	function buildCleanUrl(state, shopBaseUrl) {
		var url;
		try {
			url = new URL(shopBaseUrl || window.location.pathname, window.location.origin);
			if (url.origin !== window.location.origin) {
				url = new URL(url.pathname + url.search + url.hash, window.location.origin);
			}
		} catch (e) {
			url = new URL(window.location.href);
			url.search = '';
		}
		Object.keys(state).forEach(function (k) {
			if (k === 'paged' && String(state[k]) === '1') return;
			if (state[k] !== '' && state[k] != null) {
				url.searchParams.set(k, state[k]);
			}
		});
		return url.toString();
	}

	/* ======================================================================
	   4. PRICE SLIDER VISUAL TRACK SYNC
	   ====================================================================== */
	function updatePriceSliderUI(wrap) {
		if (!wrap) return;
		var minB = parseFloat(wrap.getAttribute('data-min-bound') || '0');
		var maxB = parseFloat(wrap.getAttribute('data-max-bound') || '100');
		var rMin = wrap.querySelector('[data-as-range-min]');
		var rMax = wrap.querySelector('[data-as-range-max]');
		var iMin = wrap.querySelector('[data-as-input-min]');
		var iMax = wrap.querySelector('[data-as-input-max]');
		var fill = wrap.querySelector('[data-as-range-fill]');
		var lbl = wrap.querySelector('[data-as-price-label]');

		if (!rMin || !rMax) return;
		var vMin = parseFloat(rMin.value);
		var vMax = parseFloat(rMax.value);
		if (isNaN(vMin)) vMin = minB;
		if (isNaN(vMax)) vMax = maxB;
		if (vMin > vMax) {
			var tmp = vMin;
			vMin = vMax;
			vMax = tmp;
			rMin.value = String(vMin);
			rMax.value = String(vMax);
		}

		// Raise min-thumb above max-thumb whenever pushed toward upper half so thumbs never trap each other.
		var midPoint = minB + (maxB - minB) * 0.5;
		rMin.style.zIndex = (vMin >= midPoint || (vMin === vMax && vMin > minB)) ? '5' : '3';
		rMax.style.zIndex = '4';

		var span = Math.max(1, maxB - minB);
		var pStart = Math.max(0, Math.min(100, ((vMin - minB) / span) * 100));
		var pEnd = Math.max(0, Math.min(100, ((vMax - minB) / span) * 100));

		if (fill) {
			var cfg = getRuntimeConfig();
			var isRtl = cfg.isRtl;
			try {
				var computedDir = window.getComputedStyle(rMin).direction;
				if (computedDir === 'rtl' || computedDir === 'ltr') {
					isRtl = (computedDir === 'rtl');
				}
			} catch (dirErr) {}
			if (isRtl) {
				fill.style.right = pStart + '%';
				fill.style.left = (100 - pEnd) + '%';
			} else {
				fill.style.left = pStart + '%';
				fill.style.right = (100 - pEnd) + '%';
			}
		}

		if (iMin && document.activeElement !== iMin) iMin.value = String(vMin);
		if (iMax && document.activeElement !== iMax) iMax.value = String(vMax);
		if (lbl) lbl.textContent = formatCurrency(vMin) + ' – ' + formatCurrency(vMax);
	}

	function syncMirrorPriceWraps(sourceWrap) {
		if (!sourceWrap) return;
		var srMin = sourceWrap.querySelector('[data-as-range-min]');
		var srMax = sourceWrap.querySelector('[data-as-range-max]');
		if (!srMin || !srMax) return;
		document.querySelectorAll('[data-as-price-wrap]').forEach(function (other) {
			if (other === sourceWrap) return;
			var orMin = other.querySelector('[data-as-range-min]');
			var orMax = other.querySelector('[data-as-range-max]');
			if (orMin && orMin.value !== srMin.value) orMin.value = srMin.value;
			if (orMax && orMax.value !== srMax.value) orMax.value = srMax.value;
			updatePriceSliderUI(other);
		});
	}

	function applyPriceTextInputsToSlider(wrap, triggerFilter, delayMs) {
		if (!wrap) return;
		var minB = parseFloat(wrap.getAttribute('data-min-bound') || '0');
		var maxB = parseFloat(wrap.getAttribute('data-max-bound') || '1000');
		var iMin = wrap.querySelector('[data-as-input-min]');
		var iMax = wrap.querySelector('[data-as-input-max]');
		var rMin = wrap.querySelector('[data-as-range-min]');
		var rMax = wrap.querySelector('[data-as-range-max]');
		var parsedMin = iMin ? parseLocalizedNumber(iMin.value) : NaN;
		var parsedMax = iMax ? parseLocalizedNumber(iMax.value) : NaN;
		if (rMin && iMin) rMin.value = String(Math.max(minB, Math.min(maxB, isNaN(parsedMin) ? minB : parsedMin)));
		if (rMax && iMax) rMax.value = String(Math.min(maxB, Math.max(minB, isNaN(parsedMax) ? maxB : parsedMax)));
		updatePriceSliderUI(wrap);
		syncMirrorPriceWraps(wrap);
		if (triggerFilter) {
			clearTimeout(debounceTimer);
			if (delayMs && delayMs > 0) {
				debounceTimer = setTimeout(function () {
					executeFilter({ paged: '1' });
				}, delayMs);
			} else {
				executeFilter({ paged: '1' });
			}
		}
	}

	function initAllPriceSliders() {
		document.querySelectorAll('[data-as-price-wrap]').forEach(updatePriceSliderUI);
	}

	/* ======================================================================
	   5. AJAX FILTER EXECUTION (AuraShop Archive + REST Fallback + PJAX Bridge)
	   ====================================================================== */
	var lastFilterOverrides = null;
	var lastFilterOpts = null;

	function findAllPjaxContainers(cfg) {
		var list = (cfg && cfg.woodmartConfig && cfg.woodmartConfig.selectors && cfg.woodmartConfig.selectors.archiveContainers) || [
			'.wd-products-element',
			'.elementor-widget-wc-archive-products .elementor-widget-container',
			'.elementor-widget-woocommerce-products .elementor-widget-container',
			'.elementor-widget-loop-grid .elementor-widget-container',
			'.wsp-loop-collection',
			'.elementor-loop-container',
			'.wc-block-product-template',
			'.wd-shop-product',
			'.site-content .products',
			'ul.products'
		];
		var found = [];
		list.forEach(function (sel) {
			document.querySelectorAll(sel).forEach(function (el) {
				if (el && !el.closest('[data-as-archive-widget]') && found.indexOf(el) === -1) {
					found.push(el);
				}
			});
		});
		return found;
	}

	function setPjaxLoadingState(containers, isLoading) {
		containers.forEach(function (el) {
			el.classList.toggle('as-pjax-loading', !!isLoading);
			if (isLoading) {
				if (!el.querySelector(':scope > .as-pjax-loader-overlay')) {
					var ov = document.createElement('div');
					ov.className = 'as-pjax-loader-overlay';
					ov.setAttribute('aria-hidden', 'true');
					ov.innerHTML = '<span class="as-luxury-spinner"></span>';
					el.appendChild(ov);
				}
			} else {
				var oldOv = el.querySelector(':scope > .as-pjax-loader-overlay');
				if (oldOv) oldOv.remove();
			}
		});
	}

	function showFilterError(msg) {
		document.querySelectorAll('[data-as-filter-error], [data-as-archive-error]').forEach(function (banner) {
			banner.innerHTML = '';
			var txt = document.createElement('span');
			txt.textContent = msg;
			var btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'as-btn-reset as-error-retry-btn';
			btn.setAttribute('data-as-retry-filter', '1');
			var cfg = getRuntimeConfig();
			btn.textContent = (cfg.strings && cfg.strings.retry) ? cfg.strings.retry : 'Retry';
			banner.appendChild(txt);
			banner.appendChild(btn);
			banner.hidden = false;
		});
	}

	function hideFilterErrors() {
		document.querySelectorAll('[data-as-filter-error], [data-as-archive-error]').forEach(function (banner) {
			banner.hidden = true;
			banner.innerHTML = '';
		});
	}

	function executeFilter(overrides, opts) {
		opts = opts || {};
		lastFilterOverrides = overrides;
		lastFilterOpts = opts;
		var appendMode = !!opts.append;
		var pushHistory = opts.pushHistory !== false;

		if (!appendMode && (!overrides || !overrides.paged)) {
			overrides = Object.assign({}, overrides || {}, { paged: '1' });
		}

		var state = collectFilterState(overrides);
		var filterWidget = getPrimaryFilterWidget();
		var archiveWidget = getPrimaryArchiveWidget();
		var allArchives = getAllArchiveWidgets();
		var cfg = getRuntimeConfig(filterWidget, archiveWidget);

		var ctxRaw = (archiveWidget && archiveWidget.getAttribute('data-as-context')) ||
			(filterWidget && filterWidget.getAttribute('data-as-context')) || '{}';
		var context = {};
		try { context = JSON.parse(ctxRaw); } catch (e) { context = {}; }

		var baseShopUrl = context.shop_url || window.location.pathname;
		if (!context.is_shop && !context.taxonomy && window.location.pathname && window.location.pathname !== '/') {
			// Preserve custom page URLs unless server already locked a valid taxonomy/shop URL.
			if (!baseShopUrl || baseShopUrl.indexOf(window.location.pathname) === -1) {
				baseShopUrl = context.shop_url || window.location.pathname;
			}
		}

		var targetUrl = buildCleanUrl(state, baseShopUrl);
		if (pushHistory && !isElementorPreviewEnv() && window.history && window.history.pushState) {
			try {
				window.history.pushState({ aurashop: true, state: state }, '', targetUrl);
				auraShopUsedHistory = true;
				lastSearch = window.location.search;
			} catch (histErr) {
				// Ignore cross-origin history errors silently without aborting AJAX filter.
			}
		}

		if (activeAbortController) {
			activeAbortController.abort();
		}
		activeAbortController = typeof AbortController !== 'undefined' ? new AbortController() : null;
		var sig = activeAbortController ? activeAbortController.signal : undefined;

		var targetMode = filterWidget ? (filterWidget.getAttribute('data-as-target-mode') || 'auto') : 'aurashop';
		var useAuraArchive = !!archiveWidget && targetMode !== 'woodmart_wc';
		var pjaxContainers = useAuraArchive ? [] : findAllPjaxContainers(cfg);

		hideFilterErrors();

		// Loading states (AuraShop Archive + Filter Bars/Panels + Non-AuraShop PJAX Grids)
		allArchives.forEach(function (aw) { aw.classList.add('is-loading'); });
		getAllFilterWidgets().forEach(function (root) {
			root.classList.add('is-loading');
			if (root._asPortal) root._asPortal.classList.add('is-loading');
		});
		if (!useAuraArchive && pjaxContainers.length) {
			setPjaxLoadingState(pjaxContainers, true);
		}

		var activeLang = getActiveLang(context);
		if (context && !context.lang) {
			context.lang = activeLang;
		}

		var formData = new FormData();
		formData.append('action', 'aurashop_filter');
		formData.append('nonce', cfg.nonce || '');
		formData.append('lang', activeLang);
		formData.append('context', JSON.stringify(context));
		formData.append('filters', JSON.stringify(state));

		if (archiveWidget) {
			formData.append('archive_settings', archiveWidget.getAttribute('data-as-archive-settings') || '{}');
		}
		if (filterWidget) {
			formData.append('filter_settings', filterWidget.getAttribute('data-as-filter-settings') || '{}');
		}
		if (!useAuraArchive) {
			formData.append('facets_only', '1');
		}

		var parseJsonResponse = function (r) {
			if (!r.ok) {
				throw new Error('HTTP_' + r.status);
			}
			return r.text().then(function (txt) {
				try {
					return JSON.parse(txt);
				} catch (parseErr) {
					throw new Error('INVALID_JSON');
				}
			});
		};

		var ajaxPromise = fetch(cfg.ajaxUrl, {
			method: 'POST',
			body: formData,
			credentials: 'same-origin',
			signal: sig
		})
			.then(parseJsonResponse)
			.then(function (json) {
				if (!json || !json.success || !json.data) {
					throw new Error('AJAX_ERROR_PAYLOAD');
				}
				return json;
			})
			.catch(function (err) {
				if (err && err.name === 'AbortError') throw err;
				if (!cfg.restUrl) throw err;
				var restPayload = {
					lang: activeLang,
					context: context,
					filters: state,
					archive_settings: archiveWidget ? JSON.parse(archiveWidget.getAttribute('data-as-archive-settings') || '{}') : {},
					filter_settings: filterWidget ? JSON.parse(filterWidget.getAttribute('data-as-filter-settings') || '{}') : {},
					facets_only: useAuraArchive ? 0 : 1
				};
				return fetch(cfg.restUrl.replace(/\/+$/, '') + '/filter', {
					method: 'POST',
					headers: { 'Content-Type': 'application/json' },
					body: JSON.stringify(restPayload),
					credentials: 'same-origin',
					signal: sig
				})
					.then(parseJsonResponse)
					.then(function (restJson) {
						if (!restJson || !restJson.success || !restJson.data) {
							throw new Error('REST_ERROR_PAYLOAD');
						}
						return restJson;
					});
			});

		// If filtering WoodMart/Elementor/Loop Grid instead of AuraShop's Archive Widget, fetch PJAX HTML in parallel!
		var pjaxPromise = (!useAuraArchive)
			? fetch(targetUrl, {
				method: 'GET',
				credentials: 'same-origin',
				headers: { 'X-AuraShop-PJAX': '1', 'X-Requested-With': 'XMLHttpRequest' },
				signal: sig
			}).then(function (r) {
				if (!r.ok) throw new Error('PJAX_HTTP_' + r.status);
				return r.text();
			})
			: Promise.resolve(null);

		Promise.all([ajaxPromise, pjaxPromise])
			.then(function (results) {
				var json = results[0];
				var pjaxHtml = results[1];

				if (json && json.success && json.data) {
					applyFacetUpdates(json.data);
					if (useAuraArchive) {
						allArchives.forEach(function (aw) {
							if (isElementVisible(aw) || aw === archiveWidget) {
								applyArchiveUpdates(aw, json.data, appendMode, state);
							}
						});
					}
				}

				if (!useAuraArchive && pjaxHtml) {
					applyWoodMartPjaxSwap(pjaxHtml);
				}

				syncFilterTriggerButtons();
				markLocalStates();
				setupInfiniteScroll();
				document.dispatchEvent(new CustomEvent('aurashop:filtered', { detail: { state: state, data: json && json.data } }));

				if (!appendMode && opts.scrollTop) {
					var anchor = archiveWidget || findWoodMartContainer();
					if (anchor) {
						var top = anchor.getBoundingClientRect().top + window.pageYOffset - 90;
						window.scrollTo({ top: Math.max(0, top), behavior: 'smooth' });
					}
				}
			})
			.catch(function (err) {
				if (err && err.name === 'AbortError') return;
				var msg = (cfg.strings && cfg.strings.filter_error_retry) ? cfg.strings.filter_error_retry : 'Could not update products. Please try again.';
				showFilterError(msg);
				console.warn('[AuraShop] Filter request warning:', err);
			})
			.finally(function () {
				allArchives.forEach(function (aw) { aw.classList.remove('is-loading'); });
				getAllFilterWidgets().forEach(function (root) {
					root.classList.remove('is-loading');
					if (root._asPortal) root._asPortal.classList.remove('is-loading');
				});
				if (!useAuraArchive && pjaxContainers.length) {
					setPjaxLoadingState(pjaxContainers, false);
				}
			});
	}

	/* ======================================================================
	   6. UPDATE FACET COUNTS, CHIPS & ACTIVE BADGES IN PLACE
	   ====================================================================== */
	function applyFacetUpdates(data) {
		var counts = data.term_counts || {};
		var fw = getPrimaryFilterWidget();
		var zeroBehavior = (fw && fw.getAttribute('data-as-zero-behavior')) || 'dim';

		// Update live option counts & zero-count state across BOTH sidebar + horizontal quick pills
		document.querySelectorAll('[data-as-term-count]').forEach(function (badge) {
			var key = badge.getAttribute('data-as-term-count');
			var cnt = Object.prototype.hasOwnProperty.call(counts, key) ? Number(counts[key]) : 0;
			badge.textContent = formatDigits(cnt);

			var optionEl = badge.closest('.as-fi-item, .as-color-option, .as-btn-pill, .as-switch-row, .as-horiz-pill, .as-horiz-color-dot');
			if (optionEl) {
				var inp = optionEl.querySelector('input[data-as-filter-input]');
				var isChecked = inp && inp.checked;
				if (cnt === 0 && !isChecked) {
					if (zeroBehavior === 'hide') {
						optionEl.classList.add('is-zero-hidden');
						optionEl.classList.add('is-disabled');
						if (inp) inp.disabled = true;
					} else if (zeroBehavior === 'keep') {
						optionEl.classList.remove('is-zero-hidden', 'is-disabled');
						if (inp) inp.disabled = false;
					} else {
						optionEl.classList.remove('is-zero-hidden');
						optionEl.classList.add('is-disabled');
						if (inp) inp.disabled = true;
					}
				} else {
					optionEl.classList.remove('is-disabled', 'is-zero-hidden');
					if (inp) inp.disabled = false;
				}
			}
		});

		// Sync "All" reset pill in horizontal bar based on whether any category checkbox is active
		getAllFilterWidgets().forEach(function (w) {
			var hasCat = !!w.querySelector('input[data-as-filter-input][name="as_cat"]:checked');
			w.querySelectorAll('[data-as-reset-cats]').forEach(function (allBtn) {
				allBtn.classList.toggle('is-active', !hasCat);
			});
		});

		// Update total filtered count pills
		document.querySelectorAll('[data-as-total-pill]').forEach(function (el) {
			el.textContent = data.total_formatted != null ? data.total_formatted : formatDigits(data.total_filtered || 0);
		});

		// Update active filter count badges & clear button visibility
		var activeCnt = Number(data.active_count || 0);
		document.querySelectorAll('[data-as-active-count]').forEach(function (el) {
			el.textContent = formatDigits(activeCnt);
			el.classList.toggle('is-hidden', activeCnt === 0);
		});
		document.querySelectorAll('.as-fp-reset-btn, .as-fp-footer-reset').forEach(function (btn) {
			btn.classList.toggle('is-hidden', activeCnt === 0);
		});

		// Update Sidebar Chips
		document.querySelectorAll('[data-as-sidebar-chips]').forEach(function (slot) {
			slot.innerHTML = data.sidebar_chips_html || '';
		});

		// Update Archive Active Chips Bar
		document.querySelectorAll('[data-as-chips-slot]').forEach(function (slot) {
			slot.innerHTML = data.active_chips_html || '';
		});
	}

	function applyArchiveUpdates(archiveWidget, data, appendMode, state) {
		if (!archiveWidget) return;

		var grid = archiveWidget.querySelector('[data-as-grid]');
		var toolbarSlot = archiveWidget.querySelector('[data-as-toolbar-slot]');
		var pagSlot = archiveWidget.querySelector('[data-as-pagination-slot]');

		if (toolbarSlot && typeof data.toolbar_html === 'string') {
			toolbarSlot.innerHTML = data.toolbar_html;
			syncFilterTriggerButtons();
		}

		if (grid && typeof data.products_html === 'string') {
			if (appendMode) {
				var temp = document.createElement('div');
				temp.innerHTML = data.products_html;
				while (temp.firstChild) {
					grid.appendChild(temp.firstChild);
				}
			} else {
				grid.innerHTML = data.products_html;
			}
			// v3.6.0: drop the stale hover reference (old cards are detached from the DOM now)
			hoveredCard = null;
		}

		if (pagSlot && typeof data.pagination_html === 'string') {
			pagSlot.innerHTML = data.pagination_html;
		}

		if (state && state.per_row) {
			archiveWidget.style.setProperty('--as-cols-desktop', state.per_row);
		}
	}

	function findWoodMartContainer() {
		var cfg = getRuntimeConfig();
		var list = (cfg.woodmartConfig && cfg.woodmartConfig.selectors && cfg.woodmartConfig.selectors.archiveContainers) || ['ul.products'];
		for (var i = 0; i < list.length; i++) {
			var el = document.querySelector(list[i]);
			if (el && !el.closest('[data-as-archive-widget]')) return el;
		}
		return null;
	}

	function applyWoodMartPjaxSwap(htmlText) {
		var cfg = getRuntimeConfig();
		var parser = new DOMParser();
		var doc = parser.parseFromString(htmlText, 'text/html');
		var selectors = (cfg.woodmartConfig && cfg.woodmartConfig.selectors && cfg.woodmartConfig.selectors.archiveContainers) || ['ul.products'];

		var swappedPrimary = false;
		for (var i = 0; i < selectors.length; i++) {
			var sel = selectors[i];
			var curEls = document.querySelectorAll(sel);
			var newEls = doc.querySelectorAll(sel);
			if (curEls.length && newEls.length) {
				curEls.forEach(function (curEl, idx) {
					if (!curEl.closest('[data-as-archive-widget]') && !curEl.querySelector('.as-filter-widget') && newEls[idx]) {
						curEl.innerHTML = newEls[idx].innerHTML;
						curEl.classList.remove('as-pjax-loading');
						swappedPrimary = true;
					}
				});
				if (swappedPrimary) break;
			}
		}

		// Recovery fallback when previous filter emptied `ul.products` into `.woocommerce-no-products-found`
		if (!swappedPrimary) {
			var fallbackSels = ['.wd-shop-content', '.elementor-widget-wc-archive-products .elementor-widget-container', '.elementor-widget-woocommerce-products .elementor-widget-container', 'main .woocommerce', '.site-main .woocommerce'];
			for (var fi = 0; fi < fallbackSels.length; fi++) {
				var fsel = fallbackSels[fi];
				var fCur = document.querySelector(fsel);
				var fNew = doc.querySelector(fsel);
				if (fCur && fNew && !fCur.closest('[data-as-archive-widget]') && !fCur.querySelector('.as-filter-widget')) {
					fCur.innerHTML = fNew.innerHTML;
					fCur.classList.remove('as-pjax-loading');
					swappedPrimary = true;
					break;
				}
			}
		}

		// Sync auxiliary WooCommerce/WoodMart archive fragments (pagination, result count, empty notices)
		['nav.woocommerce-pagination', '.wd-loop-footer', '.woocommerce-result-count'].forEach(function (auxSel) {
			var curAux = document.querySelector(auxSel);
			var newAux = doc.querySelector(auxSel);
			if (curAux && newAux && !curAux.closest('[data-as-archive-widget]')) {
				curAux.innerHTML = newAux.innerHTML;
			} else if (curAux && !newAux && !curAux.closest('[data-as-archive-widget]')) {
				curAux.innerHTML = '';
			}
		});

		document.dispatchEvent(new CustomEvent('aurashop:content_updated', { bubbles: true }));
		if (window.jQuery) {
			window.jQuery(document).trigger('wood-images-loaded');
			window.jQuery(document).trigger('wdShopPageInit');
		}
		if (window.woodmartThemeModule && typeof window.woodmartThemeModule.init === 'function') {
			try { window.woodmartThemeModule.init(); } catch (e) {}
		}
	}

	/* ======================================================================
	   7. IRONCLAD SCROLL LOCK, DRAWER, ACCORDION, SYNCED INPUTS & RESET
	   ====================================================================== */
	var activeScrollLocks = {};
	var scrollGuardBound = false;

	function hasAnyScrollLock() {
		if (activeScrollLocks.drawer && !document.querySelector('.as-filter-widget.is-drawer-open, .as-filter-portal.is-drawer-open')) {
			delete activeScrollLocks.drawer;
		}
		if (activeScrollLocks.quickview && !document.querySelector('.as-qv-modal.is-open')) {
			delete activeScrollLocks.quickview;
		}
		return !!(activeScrollLocks.drawer || activeScrollLocks.quickview);
	}

	function onGuardedScrollEvent(e) {
		if (!hasAnyScrollLock()) return;
		var allowed = e.target && e.target.closest
			? e.target.closest('.as-qv-body, .as-fp-scroll-body, .as-fi-list, .as-qv-content, .as-qv-dialog, [data-as-qv-scroll], .as-qv-thumbs, .whb-header, .wd-side-hidden, .mobile-nav, .cart-widget-side')
			: null;
		if (!allowed) {
			e.preventDefault();
		}
	}

	function closeWoodMartDrawersIfOpen() {
		var openWm = document.querySelector('.wd-side-hidden.wd-opened, .mobile-nav.wd-opened, .cart-widget-side.wd-opened');
		if (!openWm) return;
		var closeOverlay = document.querySelector('.wd-close-side.wd-close-side-opened, .wd-close-side');
		if (closeOverlay) {
			closeOverlay.click();
		} else {
			openWm.classList.remove('wd-opened');
		}
	}

	function lockPageScroll(source) {
		var wasLocked = hasAnyScrollLock();
		activeScrollLocks[source] = true;
		if (!scrollGuardBound) {
			scrollGuardBound = true;
			document.addEventListener('wheel', onGuardedScrollEvent, { passive: false });
			document.addEventListener('touchmove', onGuardedScrollEvent, { passive: false });
		}
		if (!wasLocked) {
			var sbw = Math.max(0, window.innerWidth - document.documentElement.clientWidth);
			document.documentElement.style.setProperty('--as-sbw', sbw + 'px');
			document.documentElement.classList.add('as-scroll-locked');
			document.body.classList.add('as-scroll-locked', 'as-body-drawer-lock');
		}
	}

	function unlockPageScroll(source) {
		delete activeScrollLocks[source];
		if (!hasAnyScrollLock()) {
			if (scrollGuardBound) {
				scrollGuardBound = false;
				document.removeEventListener('wheel', onGuardedScrollEvent, { passive: false });
				document.removeEventListener('touchmove', onGuardedScrollEvent, { passive: false });
			}
			document.documentElement.classList.remove('as-scroll-locked');
			document.body.classList.remove('as-scroll-locked', 'as-body-drawer-lock');
			document.documentElement.style.removeProperty('--as-sbw');
		}
	}

	function openFilterDrawer(triggerEl) {
		var fw = null;
		if (triggerEl && triggerEl.closest) {
			var maybe = triggerEl.closest('.as-filter-widget');
			if (maybe) {
				fw = maybe._asSourceWidget || maybe;
			}
		}
		if (!fw) {
			fw = getPrimaryFilterWidget();
		}
		if (!fw) return;

		closeWoodMartDrawersIfOpen();
		var portal = mountFilterDrawerPortal(fw);
		getFilterRoots(fw).forEach(function (root) {
			root.querySelectorAll('.as-fp-scroll-body').forEach(function (sb) {
				sb.scrollLeft = 0;
			});
		});

		fw.classList.add('is-drawer-open');
		if (portal) {
			void portal.offsetWidth;
			portal.classList.add('is-drawer-open');
		}
		lockPageScroll('drawer');
	}

	function closeFilterDrawer(immediate) {
		document.querySelectorAll('.as-filter-widget.is-drawer-open, .as-filter-portal.is-drawer-open').forEach(function (node) {
			node.classList.remove('is-drawer-open');
			var src = node._asSourceWidget || node;
			if (src && src._asPortal) {
				unmountFilterDrawerPortal(src, !!immediate);
			}
		});
		unlockPageScroll('drawer');
	}

	function syncMirrorInputs(changedInput) {
		var scope = changedInput.closest('.as-filter-widget');
		if (!scope) return;
		var fw = scope._asSourceWidget || scope;
		var name = changedInput.name;
		var val = changedInput.value;
		var checked = changedInput.checked;

		// Single-select quick category tabs mode: clicking one quick tab unchecks sibling category tabs
		var isQuickCat = changedInput.hasAttribute('data-as-quick-cat') && name === 'as_cat';
		var quickMode = (fw && fw.getAttribute('data-as-quick-mode')) || 'single';

		getFilterRoots(fw).forEach(function (root) {
			root.querySelectorAll('input[data-as-filter-input]').forEach(function (other) {
				if (isQuickCat && quickMode === 'single' && other.name === 'as_cat') {
					if (other.value === val) {
						other.checked = checked;
					} else if (checked) {
						other.checked = false;
					}
				} else if (other !== changedInput && other.name === name && other.value === val) {
					other.checked = checked;
				}
				var parentVisual = other.closest('.as-color-option, .as-btn-pill, .as-horiz-pill, .as-horiz-color-dot');
				if (parentVisual) {
					parentVisual.classList.toggle('is-checked', other.checked);
					parentVisual.classList.toggle('is-active', other.checked);
				}
			});
			var hasCat = !!root.querySelector('input[data-as-filter-input][name="as_cat"]:checked');
			root.querySelectorAll('[data-as-reset-cats]').forEach(function (allBtn) {
				allBtn.classList.toggle('is-active', !hasCat);
			});
		});
	}

	function clearAllFilters() {
		document.querySelectorAll('.as-filter-widget').forEach(function (fw) {
			fw.querySelectorAll('input[data-as-filter-input]').forEach(function (inp) {
				inp.checked = false;
				var pv = inp.closest('.as-color-option, .as-btn-pill, .as-horiz-pill, .as-horiz-color-dot');
				if (pv) {
					pv.classList.remove('is-checked', 'is-active');
				}
			});
			fw.querySelectorAll('[data-as-reset-cats]').forEach(function (allBtn) {
				allBtn.classList.add('is-active');
			});
			fw.querySelectorAll('[data-as-search-input]').forEach(function (si) {
				si.value = '';
				var wrap = si.closest('.as-fg-search-box, .as-horiz-search');
				if (wrap) wrap.classList.remove('has-value');
			});
			fw.querySelectorAll('[data-as-clear-search]').forEach(function (clr) {
				clr.classList.add('is-hidden');
			});
			fw.querySelectorAll('[data-as-price-wrap]').forEach(function (pw) {
				var minB = pw.getAttribute('data-min-bound') || '0';
				var maxB = pw.getAttribute('data-max-bound') || '1000';
				var rMin = pw.querySelector('[data-as-range-min]');
				var rMax = pw.querySelector('[data-as-range-max]');
				if (rMin) rMin.value = minB;
				if (rMax) rMax.value = maxB;
				updatePriceSliderUI(pw);
			});
		});

		document.querySelectorAll('[data-as-orderby]').forEach(function (sel) {
			sel.value = 'menu_order';
		});

		var resetPatch = {
			as_cat: null,
			as_brand: null,
			as_tag: null,
			as_search: null,
			min_price: null,
			max_price: null,
			in_stock: null,
			on_sale: null,
			featured: null,
			rating_filter: null,
			orderby: null,
			paged: '1'
		};
		var curSp = new URLSearchParams(window.location.search);
		curSp.forEach(function (v, k) {
			if (k.indexOf('as_spec_') === 0 || k.indexOf('filter_') === 0 || k.indexOf('as_meta_') === 0 || k.indexOf('as_tax_') === 0) {
				resetPatch[k] = null;
			}
		});
		executeFilter(resetPatch);
	}

	function removeSingleChip(key, val) {
		var fw = getPrimaryFilterWidget();
		var roots = getFilterRoots(fw);
		if (key === 'price') {
			roots.forEach(function (root) {
				root.querySelectorAll('[data-as-price-wrap]').forEach(function (pw) {
					var rMin = pw.querySelector('[data-as-range-min]');
					var rMax = pw.querySelector('[data-as-range-max]');
					if (rMin) rMin.value = pw.getAttribute('data-min-bound') || '0';
					if (rMax) rMax.value = pw.getAttribute('data-max-bound') || '1000';
					updatePriceSliderUI(pw);
				});
			});
			executeFilter({ min_price: null, max_price: null, paged: '1' });
			return;
		}

		if (key === 'as_search') {
			document.querySelectorAll('[data-as-search-input]').forEach(function (si) {
				si.value = '';
				var wrap = si.closest('.as-fg-search-box, .as-horiz-search');
				if (wrap) wrap.classList.remove('has-value');
			});
			document.querySelectorAll('[data-as-clear-search]').forEach(function (clr) {
				clr.classList.add('is-hidden');
			});
			executeFilter({ as_search: null, paged: '1' });
			return;
		}

		if (roots.length) {
			var matchedAny = false;
			roots.forEach(function (root) {
				root.querySelectorAll('input[data-as-filter-input]').forEach(function (inp) {
					if (inp.name === key && inp.value === val) {
						inp.checked = false;
						matchedAny = true;
						var pv = inp.closest('.as-color-option, .as-btn-pill, .as-horiz-pill, .as-horiz-color-dot');
						if (pv) pv.classList.remove('is-checked', 'is-active');
					}
				});
				if (key === 'as_cat') {
					var hasCat = !!root.querySelector('input[data-as-filter-input][name="as_cat"]:checked');
					root.querySelectorAll('[data-as-reset-cats]').forEach(function (allBtn) {
						allBtn.classList.toggle('is-active', !hasCat);
					});
				}
			});
			if (matchedAny) {
				executeFilter({ paged: '1' });
				return;
			}
		}

		// Standalone archive chip removal via URL state
		var cur = collectFilterState();
		if (cur[key]) {
			var parts = cur[key].split(',').filter(function (x) { return x !== val; });
			var patch = { paged: '1' };
			patch[key] = parts.length ? parts.join(',') : null;
			executeFilter(patch);
		}
	}

	/* ======================================================================
	   8. QUICK VIEW, AJAX ADD TO CART, WISHLIST, COMPARE & SWATCH PREVIEW
	   ====================================================================== */
	function openQuickView(productId) {
		var modal = document.getElementById('aurashop-quickview-modal');
		if (!modal) return;
		var body = modal.querySelector('[data-as-qv-body]');
		if (!body) return;

		closeWoodMartDrawersIfOpen();

		// Portal Quick View modal to document.body so no Elementor/WoodMart transform/overflow clips it!
		if (modal.parentNode !== document.body) {
			document.body.appendChild(modal);
		}

		var dlg = modal.querySelector('.as-qv-dialog');
		if (dlg) dlg.scrollTop = 0;
		body.scrollTop = 0;

		modal.classList.add('is-open');
		modal.setAttribute('aria-hidden', 'false');
		lockPageScroll('quickview');
		body.innerHTML = '<div class="as-qv-loading"><span class="as-luxury-spinner"></span></div>';

		var fd = new FormData();
		fd.append('action', 'aurashop_quick_view');
		fd.append('product_id', String(productId));
		fd.append('lang', getActiveLang());

		var cfg = getRuntimeConfig();
		fetch(cfg.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
			.then(function (r) { return r.json(); })
			.then(function (res) {
				if (res && res.success && res.data && res.data.html) {
					body.innerHTML = res.data.html;
					// v3.6.0: put the add-to-cart button in the correct state for the freshly loaded product
					syncQuickViewAtc();
				} else {
					closeQuickView();
				}
			})
			.catch(function () {
				closeQuickView();
			});
	}

	function closeQuickView() {
		var modal = document.getElementById('aurashop-quickview-modal');
		if (modal) {
			modal.classList.remove('is-open');
			modal.setAttribute('aria-hidden', 'true');
		}
		unlockPageScroll('quickview');
	}

	function purgeInjectedViewCartLinks(btn) {
		if (!btn || !btn.parentElement) return;
		btn.parentElement.querySelectorAll('a.added_to_cart, .wc-forward.added_to_cart').forEach(function (el) {
			el.remove();
		});
	}

	function applyWooFragments(fragments) {
		if (!fragments || typeof fragments !== 'object') return;
		Object.keys(fragments).forEach(function (selector) {
			var html = fragments[selector];
			if (typeof html !== 'string') return;
			try {
				if (window.jQuery) {
					window.jQuery(selector).replaceWith(html);
				} else {
					document.querySelectorAll(selector).forEach(function (el) {
						el.outerHTML = html;
					});
				}
			} catch (e) {}
		});
		if (window.jQuery) {
			window.jQuery(document.body).trigger('wc_fragments_refreshed');
		}
	}

	var wmCartAutoCloseTimer = null;

	function openWoodMartMiniCartAfterAtc() {
		var cfg = getRuntimeConfig();
		var wmSettings = window.woodmart_settings || {};
		var action = wmSettings.add_to_cart_action ||
			(cfg.woodmartConfig && cfg.woodmartConfig.addToCartAction) ||
			(document.querySelector('.cart-widget-side') ? 'widget' : '');

		if (action === 'nothing') {
			return;
		}

		// Close AuraShop Quick View / Filter Drawer first so z-index & scroll lock never block WoodMart's side cart!
		var qvModal = document.getElementById('aurashop-quickview-modal');
		if (qvModal && qvModal.classList.contains('is-open')) {
			closeQuickView();
		}
		if (document.querySelector('.as-filter-widget.is-drawer-open')) {
			closeFilterDrawer();
		}

		var $ = window.jQuery || null;

		if (action === 'widget' || (!action && document.querySelector('.cart-widget-side'))) {
			var sideCart = document.querySelector('.cart-widget-side');
			if (sideCart) {
				// CRITICAL: WoodMart's `wdOpenWidgetCart` toggles `.wd-opened`! Only fire when NOT already open.
				if (!sideCart.classList.contains('wd-opened')) {
					if ($) {
						var $opener = $('.cart-widget-opener').first();
						if ($opener.length) {
							$opener.trigger('wdOpenWidgetCart');
						}
					}
					// Safety fallback if `.cart-widget-opener` is absent or deferred WoodMart script hasn't bound yet
					setTimeout(function () {
						var curCart = document.querySelector('.cart-widget-side');
						if (curCart && !curCart.classList.contains('wd-opened')) {
							curCart.classList.add('wd-opened');
							var closeSide = document.querySelector('.wd-close-side');
							if (closeSide) closeSide.classList.add('wd-close-side-opened');
							if ($) $(curCart).trigger('wdOpenSide');
						}
						if ($) {
							$(document).trigger('wood-images-loaded');
						}
					}, 45);
				}
			} else {
				// WoodMart Header Dropdown Cart mode (when header cart is set to dropdown rather than hidden sidebar)
				var ddCart = document.querySelector('.whb-sticked .wd-header-cart .wd-dropdown-cart') ||
					document.querySelector('.whb-header .wd-header-cart .wd-dropdown-cart');
				if (ddCart) {
					ddCart.classList.add('wd-opened');
				}
			}

			if ($) {
				$(document).trigger('wdActionAfterAddToCart');
			}

			// Respect WoodMart's optional auto-close timeout setting if enabled in Theme Settings
			if (wmSettings.add_to_cart_action_timeout === 'yes') {
				var ttl = (parseInt(wmSettings.add_to_cart_action_timeout_number, 10) || 3) * 1000;
				clearTimeout(wmCartAutoCloseTimer);
				wmCartAutoCloseTimer = setTimeout(function () {
					var sc = document.querySelector('.cart-widget-side.wd-opened');
					var cs = document.querySelector('.wd-close-side.wd-close-side-opened');
					if (sc && cs) {
						cs.click();
					}
					var dd = document.querySelector('.wd-header-cart .wd-dropdown-cart.wd-opened');
					if (dd) dd.classList.remove('wd-opened');
				}, ttl);
			}
		} else if (action === 'popup' && $) {
			$(document).trigger('wdActionAfterAddToCart');
		}
	}

	/* ==========================================================================
	   v3.6.0 "BUY FROM THE CARD" ENGINE
	   Swatches select a REAL WooCommerce variation; the resolved variation_id is
	   then added to the cart over AJAX. No navigation to the product page, ever.
	   ========================================================================== */

	var varNoticeTimer = null;

	/** Show an inline "please choose an option first" hint inside Quick View (never leaves the popup). */
	function showChooseVariationHint(btn, msg) {
		var notice = btn.closest('.as-qv-actions');
		var node = notice ? notice.querySelector('[data-as-qv-notice]') : null;
		if (!node) {
			// v3.6.3: on a card we NEVER open the Quick View popup any more — the hint is
			// shown right on the card, so the shopper stays exactly where they are.
			var card3 = btn.closest('.as-product-card');
			if (card3) {
				showCardToast(card3, msg || btn.getAttribute('data-choose-msg') || '');
			}
			return;
		}
		node.textContent = msg || btn.getAttribute('data-choose-msg') || '';
		node.hidden = false;
		node.classList.remove('is-shake');
		// force reflow so the animation can replay
		void node.offsetWidth;
		node.classList.add('is-shake');
		clearTimeout(varNoticeTimer);
		varNoticeTimer = setTimeout(function () {
			node.hidden = true;
			node.classList.remove('is-shake');
		}, 3200);
	}

	/** Read the compact variation matrix of a card / Quick View. */
	function readVarData(scope) {
		if (!scope) return null;
		var el = scope.hasAttribute && scope.hasAttribute('data-as-variations') ? scope : scope.querySelector('[data-as-variations]');
		if (!el) return null;
		var raw = el.getAttribute('data-as-variations');
		if (!raw) return null;
		try {
			var d = JSON.parse(raw);
			if (d && d.k && d.v && d.v.length) return d;
		} catch (e) {}
		return null;
	}

	/** Collect which swatch is selected in every rendered attribute group. */
	function collectVarSelection(scope) {
		var sel = {};
		var groups = scope.querySelectorAll('[data-as-var-group]');
		groups.forEach(function (g) {
			var k = g.getAttribute('data-as-var-group');
			if (!k) return;
			var act = g.querySelector('.as-card-swatch.is-selected');
			if (act) {
				var v = act.getAttribute('data-as-var-val');
				if (v !== null && v !== '') sel[k] = v;
			}
		});
		return sel;
	}

	/** Match the current selection against the matrix -> 1 variation, many, or none. */
	function resolveVariation(scope) {
		var data = readVarData(scope);
		if (!data) return null;
		var keys = data.k;
		var sel = collectVarSelection(scope);
		var chosenAny = Object.keys(sel).length > 0;

		// Row layout (v3.6.3):
		//   [ variation_id, value0..valueN, in_stock, stock_qty?, price? ]
		// `stock_qty` is only present when data.s === 1 (0 means "not managed / unlimited").
		var stockIdx = keys.length + 1;                                  // 1 id + N values -> in-stock flag
		var hasQty   = (data.s === 1);
		var qtyIdx   = hasQty ? (keys.length + 2) : -1;                  // available quantity
		var priceIdx = (data.p === 1) ? (keys.length + 2 + (hasQty ? 1 : 0)) : -1;

		var matches = [];
		for (var i = 0; i < data.v.length; i++) {
			var row = data.v[i];
			var ok = true;
			for (var j = 0; j < keys.length; j++) {
				var k = keys[j];
				if (Object.prototype.hasOwnProperty.call(sel, k)) {
					// '' = "Any" value on that variation -> it fits every option of the attribute
					if (String(row[j + 1]) !== '' && String(row[j + 1]) !== String(sel[k])) { ok = false; break; }
				}
			}
			if (ok) matches.push(row);
		}

		// Prefer in-stock variations (never silently pick a sold-out one)
		var available = matches.filter(function (r) { return r[stockIdx] !== 0; });
		if (available.length) matches = available;

		var one = (matches.length === 1) ? matches[0] : null;
		var stockQty = 0;
		if (one && qtyIdx > -1) {
			stockQty = parseInt(one[qtyIdx], 10) || 0; // 0 = unlimited / not managed
		}
		return {
			data: data,
			selected: sel,
			chosenAny: chosenAny,
			matches: matches,
			complete: !!one,
			inStock: one ? (one[stockIdx] !== 0) : false,
			stockQty: stockQty,
			price: (one && priceIdx > -1) ? one[priceIdx] : '',
			variation: one
		};
	}

	/**
	 * SMART SWATCH AVAILABILITY (v3.6.4)
	 *
	 * Re-evaluates every swatch option against the CURRENT selection and greys out the
	 * ones that can no longer be combined into an in-stock variation. Because it is
	 * recomputed on every click it also "heals" automatically: as soon as a combination
	 * becomes valid again (or WooCommerce receives new stock on the next page load)
	 * the swatch turns selectable again.
	 */
	function optionHasStock(data, attrKey, value, sel) {
		var keys     = data.k;
		var stockIdx = keys.length + 1;                       // [ id, val0..valN, in_stock, qty?, price? ]
		for (var i = 0; i < data.v.length; i++) {
			var row = data.v[i];
			if (row[stockIdx] === 0) { continue; }              // only in-stock variations count
			var ok = true;
			for (var j = 0; j < keys.length; j++) {
				var k      = keys[j];
				var wanted = (k === attrKey) ? value : sel[k];
				if (wanted === undefined || wanted === null || wanted === '') { continue; }
				if (String(row[j + 1]) !== '' && String(row[j + 1]) !== String(wanted)) { ok = false; break; }
			}
			if (ok) { return true; }
		}
		return false;
	}

	function refreshSwatchAvailability(scope) {
		if (!scope) return;
		var data = readVarData(scope);
		if (!data || !data.v) return;

		var sel = collectVarSelection(scope);
		var groups = scope.querySelectorAll('[data-as-var-group]');

		groups.forEach(function (g) {
			var attrKey = g.getAttribute('data-as-var-group');
			if (!attrKey) return;

			g.querySelectorAll('.as-card-swatch[data-as-var-attr]').forEach(function (sw) {
				var val = sw.getAttribute('data-as-var-val');
				if (val === null || val === '') return;

				// Hard, server-side out-of-stock: never selectable, whatever is picked.
				var hardOos = sw.hasAttribute('data-as-var-oos');
				// Soft: no in-stock variation matches the CURRENT combination.
				var softOos = !optionHasStock(data, attrKey, val, sel);
				var oos     = hardOos || softOos;

				sw.classList.toggle('is-oos', oos);
				if (oos) {
					sw.setAttribute('aria-disabled', 'true');
					// never keep an out-of-stock option selected
					if (sw.classList.contains('is-selected')) {
						sw.classList.remove('is-selected', 'is-active', 'is-hover-preview');
					}
				} else {
					sw.removeAttribute('aria-disabled');
				}
			});
		});
	}

	/** Sync the card's "qty + add to cart" bar with the current swatch selection. */
	function syncCardAtc(card) {
		if (!card) return;
		var bar = card.querySelector('[data-as-var-atc]');
		// Luxury showcase skins intentionally have no quantity dock. The variation
		// state must still reach the card CTA; only Aura Archive has the native bar.
		var btn = card.querySelector('.as-var-atc-btn') || (bar ? bar.querySelector('.as-var-atc-btn') : null);
		if (!btn) return;
		btn.setAttribute('data-as-var-owner', '1');

		var res = resolveVariation(card);
		var label = btn.querySelector('.as-cta-text');

		var open = !!(res && res.chosenAny);
		if (bar) {
			bar.classList.toggle('is-open', open);
			bar.classList.toggle('is-collapsed', !open);
			card.classList.toggle('is-qty-open', open); // plain class instead of :has() -> cheaper style recalculation
		}

		var msg;
		if (res && res.complete && res.variation && res.inStock) {
			btn.setAttribute('data-variation-id', String(res.variation[0]));
			btn.removeAttribute('data-needs-variation');
			btn.classList.remove('is-disabled');
			msg = btn.getAttribute('data-add-msg') || '';
		} else {
			btn.setAttribute('data-variation-id', '0');
			btn.setAttribute('data-needs-variation', '1');
			btn.classList.add('is-disabled');
			msg = (res && res.complete && !res.inStock)
				? (btn.getAttribute('data-oos-msg') || '')
				: (btn.getAttribute('data-select-msg') || '');
		}

		// v3.6.3: the stepper stops at the REAL stock of the chosen variation, so the
		// shopper can never ask for 3 when only 1 is left (that request used to be
		// rejected by WooCommerce and bounced the shopper into the Quick View popup).
		if (bar) {
			var hardMax = parseInt(bar.getAttribute('data-hard-max'), 10) || 99;
			var limit   = (res && res.complete && res.stockQty) ? res.stockQty : 0; // 0 = unlimited
			var effMax  = (limit > 0) ? Math.min(hardMax, limit) : hardMax;
			effMax = Math.max(1, effMax);
			bar.setAttribute('data-max', String(effMax));
			var qInp0 = bar.querySelector('[data-as-var-qty]');
			if (qInp0) {
				var cur = Math.max(1, parseInt(qInp0.value, 10) || 1);
				if (cur > effMax) { qInp0.value = String(effMax); showCardToast(card, btn.getAttribute('data-oos-msg') || ''); }
				else { qInp0.value = String(cur); }
			}
		}

		// The dock button is ICON ONLY -> the wording lives in title / aria-label.
		if (msg) {
			btn.setAttribute('title', msg);
			btn.setAttribute('aria-label', msg);
		}
		if (label) label.textContent = msg || label.textContent;
	}

	/** Sync Quick View's add-to-cart button (and its live price) with the current selection. */
	function syncQuickViewAtc() {
		var modal = document.getElementById('aurashop-quickview-modal');
		if (!modal) return;
		var btn = modal.querySelector('.as-qv-atc-btn.as-ajax-atc');
		// Only variable products carry a matrix. Do NOT test data-needs-variation here:
		// it is removed as soon as a variation resolves, and the state must stay in sync afterwards.
		if (!btn || !modal.querySelector('[data-as-variations]')) return;

		var res = resolveVariation(modal);
		var label = btn.querySelector('.as-cta-text');

		if (res && res.complete && res.variation && res.inStock) {
			btn.setAttribute('data-variation-id', String(res.variation[0]));
			btn.removeAttribute('data-needs-variation');
			btn.classList.remove('is-disabled');
			if (label) label.textContent = btn.getAttribute('data-add-msg') || label.textContent;

			var notice = modal.querySelector('[data-as-qv-notice]');
			if (notice) { notice.hidden = true; notice.classList.remove('is-shake'); }

			// Live price of the chosen variation
			var priceBox = modal.querySelector('.as-qv-price');
			if (priceBox && typeof res.price === 'string' && res.price) priceBox.innerHTML = res.price;
		} else {
			btn.setAttribute('data-variation-id', '0');
			// Re-arm the guard so a later, invalid selection can never add the PARENT product to the cart.
			btn.setAttribute('data-needs-variation', '1');
			btn.classList.add('is-disabled');
			if (label) label.textContent = (res && res.complete && !res.inStock)
				? (btn.getAttribute('data-oos-msg') || label.textContent)
				: (btn.getAttribute('data-select-msg') || label.textContent);
		}
	}

	/* ---------- Hover photo: loaded lazily, swapped only once it is ready ---------- */
	var hoveredCard = null;

	function loadHoverPhoto(card) {
		var sec = card.querySelector('[data-as-card-secondary-img]');
		if (!sec) return null;
		if (!sec.getAttribute('src')) {
			var src = sec.getAttribute('data-as-hover-src');
			var srcset = sec.getAttribute('data-as-hover-srcset');
			if (!src) return null;
			if (srcset) sec.setAttribute('srcset', srcset);
			sec.addEventListener('load', function () {
				sec.classList.add('is-hover-ready');
				// v3.6.2: `is-hover-ready` also sits on the CARD. The CSS only hides the primary
				// photo when the card is ready, so a slow/unavailable second photo can NEVER
				// leave an empty frame (this was the blank-image bug on mobile).
				card.classList.add('is-hover-ready');
			}, { once: true });
			sec.addEventListener('error', function () {
				// No usable second photo -> behave exactly like a product without one (no empty stage!)
				sec.classList.remove('is-hover-ready');
				card.classList.remove('is-hover-ready');
				card.classList.remove('has-hover-img');
			}, { once: true });
			sec.setAttribute('src', src);
		}
		return sec;
	}

	/** Does this device really support hover? (false on phones / tablets) */
	function supportsHover() {
		return mediaMatches('(hover: hover) and (pointer: fine)');
	}

	var hoverResetTimer = null;

	function cardHoverStart(card) {
		if (!card) return;
		card.classList.add('is-hovering');
		if (card.classList.contains('has-hover-img') && !card.classList.contains('is-previewing-swatch')) {
			loadHoverPhoto(card);
		}
		// Touch devices fire `mouseover` on tap but never `mouseout`, so the swapped photo
		// would stay forever. Release it automatically after a short moment.
		if (!supportsHover()) {
			clearTimeout(hoverResetTimer);
			hoverResetTimer = setTimeout(function () { cardHoverEnd(card); }, 1800);
		}
	}

	function cardHoverEnd(card) {
		if (!card) return;
		clearTimeout(hoverResetTimer);
		card.classList.remove('is-hovering');
		// Remove any *hover-only* swatch preview; a CLICKED swatch keeps its photo (it is a real selection).
		var hoveredSw = card.querySelector('.as-card-swatch.is-hover-preview:not(.is-selected)');
		if (hoveredSw) {
			hoveredSw.classList.remove('is-hover-preview');
			if (!card.querySelector('.as-card-swatch.is-selected')) {
				restoreCardPhoto(card);
			}
		}
	}

	function restoreCardPhoto(card) {
		var p = card.querySelector('[data-as-card-primary-img]');
		if (!p) return;
		var orig = p.getAttribute('data-as-card-orig-src');
		if (!orig) return;
		if (p.getAttribute('src') !== orig) {
			var ss = p.getAttribute('data-as-card-orig-srcset');
			if (ss) p.setAttribute('srcset', ss);
			p.setAttribute('src', orig);
		}
		card.classList.remove('is-previewing-swatch');
	}

	function applyCardPhoto(card, url) {
		if (!url) return;
		var p = card.querySelector('[data-as-card-primary-img]');
		if (!p) return;
		p.removeAttribute('srcset');
		p.setAttribute('src', url);
		card.classList.add('is-previewing-swatch');
	}

	function parseStepQty(raw, maxCap) {
		var s = String(raw || '').replace(/[۰-۹]/g, function (d) {
			return String('۰۱۲۳۴۵۶۷۸۹'.indexOf(d));
		}).replace(/[٠-٩]/g, function (d) {
			return String('٠١٢٣٤٥٦٧٨٩'.indexOf(d));
		}).replace(/[^0-9]/g, '');
		var n = parseInt(s || '1', 10);
		if (!isFinite(n) || n < 1) n = 1;
		if (maxCap && maxCap > 0) n = Math.min(n, maxCap);
		return n;
	}

	function triggerAjaxAddToCart(btn) {
		var pid = btn.getAttribute('data-product-id');
		if (!pid || btn.dataset.asPending === '1' || btn.classList.contains('is-loading') || btn.classList.contains('is-added')) return;

		// v3.6.0: variable product? -> require the resolved variation, otherwise hint (never redirect!)
		var needsVar = btn.getAttribute('data-needs-variation') === '1';
		var varId = btn.getAttribute('data-variation-id') || '0';
		if (needsVar || (btn.hasAttribute('data-needs-variation') && (varId === '0' || varId === ''))) {
			showChooseVariationHint(btn);
			return;
		}

		// v4.4.0 morph: first tap on the cart button turns it into [ − 1 + 🛒 ]; the next tap adds to cart.
		var morphCard = btn.closest('.as-product-card');
		var morphBar = morphCard ? morphCard.querySelector('[data-as-var-atc].as-var-atc-morph') : null;
		if (morphBar && !morphBar.classList.contains('is-open')) {
			morphBar.classList.add('is-open');
			morphBar.classList.remove('is-collapsed');
			morphCard.classList.add('is-qty-open');
			return;
		}

		var qty = 1;
		var varBar = btn.closest('[data-as-var-atc]');
		var qvWrap = btn.closest('.as-qv-actions');
		// v3.6.3: the button lives in the price row -> take the quantity from the card's dock.
		if (!varBar && !qvWrap) {
			var ownerCard = btn.closest('.as-product-card');
			if (ownerCard) varBar = ownerCard.querySelector('[data-as-var-atc]');
		}
		if (varBar) {
			var vInp = varBar.querySelector('[data-as-var-qty]');
			if (vInp) {
				var vMax = parseInt(varBar.getAttribute('data-max'), 10) || 99;
				qty = parseStepQty(vInp.value, Math.max(1, vMax));
				vInp.value = String(qty);
			}
		} else if (qvWrap) {
			var qInp = qvWrap.querySelector('[data-as-qv-qty]');
			if (qInp) qty = parseStepQty(qInp.value, 999);
		} else {
			// Simple product card: read live from adjacent/card stepper first, then data-quantity attribute.
			var ssCluster = btn.closest('.as-atc-cluster');
			var ssStepper = ssCluster ? ssCluster.querySelector('[data-as-simple-stepper]') : null;
			if (!ssStepper && morphCard) {
				ssStepper = morphCard.querySelector('[data-as-simple-stepper]');
			}
			if (ssStepper) {
				var ssMax = parseInt(ssStepper.getAttribute('data-max'), 10) || 99;
				var valEl = ssStepper.querySelector('[data-as-ss-val]');
				var rawSs = valEl ? (('value' in valEl && typeof valEl.value === 'string') ? valEl.value : valEl.textContent) : btn.getAttribute('data-quantity');
				qty = parseStepQty(rawSs, Math.max(1, ssMax));
				if (valEl) valEl.textContent = String(qty);
				btn.setAttribute('data-quantity', String(qty));
			} else if (btn.hasAttribute('data-quantity')) {
				qty = parseStepQty(btn.getAttribute('data-quantity'), 999);
			}
		}

		btn.dataset.asPending = '1';
		btn.classList.add('is-loading');
		purgeInjectedViewCartLinks(btn);

		// v3.6.1: WooCommerce resolves a variation from its own id (variation_id = id,
		// product_id = parent, attributes from the variation) — on BOTH endpoints below.
		var addId = (varId && varId !== '0') ? varId : pid;
		var activeLang = getActiveLang();
		var atcToken = 'as_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 10);

		/* ------------------------------------------------------------------
		   TIER 1 — AuraShop's own endpoint (server-side WC()->cart->add_to_cart).
		   Works with WooCommerce, WoodMart, Elementor and every other theme
		   because it never depends on front-end rewrite rules.
		   ------------------------------------------------------------------ */
		function aurashopRequest(withNonce) {
			var cfg = getRuntimeConfig();
			var fd = new FormData();
			fd.append('action', 'aurashop_add_to_cart');
			fd.append('product_id', addId);
			fd.append('product_sku', btn.getAttribute('data-product-sku') || '');
			fd.append('quantity', String(qty));
			fd.append('wsp_atc_token', atcToken);
			fd.append('lang', activeLang);
			if (withNonce && cfg.atcNonce) fd.append('nonce', cfg.atcNonce);
			return fetch(cfg.ajaxUrl, { method: 'POST', body: fd, credentials: 'same-origin' })
				.then(function (r) {
					return r.text().then(function (txt) {
						try {
							return JSON.parse(txt);
						} catch (parseErr) {
							var err = new Error('aurashop_invalid_json');
							err.transportError = true;
							throw err;
						}
					});
				})
				.then(function (res) {
					if (res && res.success === true) return res;
					var errMsg = (res && res.data && res.data.message) ? res.data.message : 'aurashop_failed';
					var err = new Error(errMsg);
					if (res && res.data && res.data.final) {
						err.isFinalValidation = true;
					}
					throw err;
				});
		}

		/* ------------------------------------------------------------------
		   TIER 2 — native WooCommerce `wc-ajax=add_to_cart` (same payload core uses)
		   Only reached on genuine nonce/transport failure, never on validation errors
		   and protected by idempotency when Tier 1 did not finalize cleanly.
		   ------------------------------------------------------------------ */
		function wcAjaxRequest() {
			var fd = new FormData();
			fd.append('product_id', addId);
			fd.append('product_sku', btn.getAttribute('data-product-sku') || '');
			fd.append('quantity', String(qty));
			var basePath = window.location.pathname || '/';
			return fetch(basePath + '?wc-ajax=add_to_cart&lang=' + encodeURIComponent(activeLang), {
				method: 'POST', body: fd, credentials: 'same-origin'
			}).then(function (r) { return r.json(); })
			  .then(function (res) {
				if (res && !res.error) return { data: res };
				throw new Error('wc_ajax_failed');
			  });
		}

		// Keep the FIRST specific reason: the fallback tiers only report generic
		// failures, and the shopper must see the real WooCommerce message
		// (e.g. "Only 1 left in stock") instead of a vague "could not be added".
		var firstReason = '';
		function remember(e) {
			var m = (e && e.message) ? e.message : '';
			if (m && m !== 'aurashop_failed' && m !== 'wc_ajax_failed' && m !== 'aurashop_invalid_json' && !firstReason) firstReason = m;
		}

		aurashopRequest(true)
			.catch(function (e) {
				remember(e);
				if (e && e.isFinalValidation) throw e;
				return aurashopRequest(false);
			})
			.catch(function (e) {
				remember(e);
				if (e && e.isFinalValidation) throw e;
				return wcAjaxRequest();
			})
			.then(function (res) {
				delete btn.dataset.asPending;
				atcSucceeded(btn, res.data);
			})
			.catch(function (err) {
				delete btn.dataset.asPending;
				remember(err);
				btn.classList.remove('is-loading');
				atcFailed(btn, firstReason || (err && err.message ? err.message : ''));
			});
	}

	/** Shared success path: spinner -> ✓ -> WoodMart mini-cart. */
	function atcSucceeded(btn, data) {
		btn.classList.remove('is-loading');
		btn.classList.add('is-added');

		// v3.6.2: the card dock slides straight back down once the item is in the cart,
		// so the photo is clear again and the card height never changes.
		var ownCard = btn.closest('.as-product-card');
		var dock = btn.closest('[data-as-var-atc]');
		if (!dock && ownCard) {
			dock = ownCard.querySelector('[data-as-var-atc]');
		}
		if (dock) {
			setTimeout(function () {
				dock.classList.remove('is-open');
				dock.classList.add('is-collapsed');
				var dockCard = dock.closest('.as-product-card');
				if (dockCard) dockCard.classList.remove('is-qty-open');
				var qtyInp = dock.querySelector('[data-as-var-qty]');
				if (qtyInp) qtyInp.value = '1';
			}, 420);
		}
		// Reset simple-product card stepper back to 1 after brief confirmation so subsequent clicks start fresh.
		var ssCluster = btn.closest('.as-atc-cluster');
		var ssStep = ssCluster ? ssCluster.querySelector('[data-as-simple-stepper]') : (ownCard ? ownCard.querySelector('[data-as-simple-stepper]') : null);
		if (ssStep) {
			setTimeout(function () {
				var valNode = ssStep.querySelector('[data-as-ss-val]');
				if (valNode) valNode.textContent = '1';
				btn.setAttribute('data-quantity', '1');
			}, 420);
		}

		// 1. Apply returned cart fragments immediately so WoodMart's side mini-cart already shows the item!
		if (data && data.fragments) {
			applyWooFragments(data.fragments);
		}

		// 2. Trigger the WooCommerce event with an EMPTY jQuery() so WoodMart updates
		//    its state WITHOUT ever appending the "View cart" link.
		if (window.jQuery) {
			window.jQuery(document.body).trigger('added_to_cart', [data.fragments || {}, data.cart_hash || '', window.jQuery()]);
			window.jQuery(document.body).trigger('wc_fragment_refresh');
		}
		purgeInjectedViewCartLinks(btn);

		// 3. Smoothly open WoodMart's side mini-cart drawer after the brief ✓ feedback!
		setTimeout(function () {
			openWoodMartMiniCartAfterAtc();
		}, 180);

		setTimeout(function () {
			purgeInjectedViewCartLinks(btn);
			btn.classList.remove('is-added');
		}, 1550);
	}

	/** Show a short message right on the card (never navigates, never opens a popup). */
	var toastTimers = {};
	function showCardToast(card, msg) {
		if (!card || !msg) return;
		var box = card.querySelector('[data-as-card-toast]');
		if (!box) return;
		box.textContent = msg;
		box.hidden = false;
		// force a reflow so the transition always plays
		void box.offsetWidth;
		box.classList.add('is-visible');
		var id = card.getAttribute('data-product-id') || 'card';
		clearTimeout(toastTimers[id]);
		toastTimers[id] = setTimeout(function () {
			box.classList.remove('is-visible');
			setTimeout(function () { box.hidden = true; }, 220);
		}, 3600);
	}

	/** Shared failure path: never leave the page — tell the shopper in place. */
	function atcFailed(btn, message) {
		var notice = btn.closest('.as-qv-actions');
		var node = notice ? notice.querySelector('[data-as-qv-notice]') : null;
		var hint = message && message !== 'aurashop_failed' && message !== 'wc_ajax_failed'
			? message
			: (btn.getAttribute('data-error-msg') || '');

		if (node) {
			node.textContent = hint;
			node.hidden = false;
			node.classList.add('is-shake');
			clearTimeout(varNoticeTimer);
			varNoticeTimer = setTimeout(function () {
				node.hidden = true;
				node.classList.remove('is-shake');
			}, 3600);
			return;
		}

		// v3.6.3: NEVER bounce the shopper into the Quick View popup any more.
		// The reason is shown directly on the card instead.
		var card2 = btn.closest('.as-product-card');
		if (card2) {
			showCardToast(card2, hint || (btn.getAttribute('data-error-msg') || ''));
		}
	}

	function markLocalStates() {
		document.querySelectorAll('[data-as-wishlist]').forEach(function (btn) {
			var id = String(btn.getAttribute('data-as-wishlist'));
			btn.classList.toggle('is-active', wishlistSet.indexOf(id) !== -1);
		});
		document.querySelectorAll('[data-as-compare]').forEach(function (btn) {
			var id = String(btn.getAttribute('data-as-compare'));
			btn.classList.toggle('is-active', compareSet.indexOf(id) !== -1);
		});
	}

	function setupInfiniteScroll() {
		if (infiniteObserver) {
			infiniteObserver.disconnect();
			infiniteObserver = null;
		}
		var sentinel = document.querySelector('.as-load-more-btn.is-infinite-sentinel');
		if (!sentinel || typeof IntersectionObserver === 'undefined') return;

		infiniteObserver = new IntersectionObserver(function (entries) {
			entries.forEach(function (entry) {
				if (entry.isIntersecting && !sentinel.classList.contains('is-loading')) {
					var nextPage = sentinel.getAttribute('data-as-load-more');
					if (nextPage) {
						sentinel.classList.add('is-loading');
						executeFilter({ paged: nextPage }, { append: true, pushHistory: false });
					}
				}
			});
		}, { rootMargin: '240px' });

		infiniteObserver.observe(sentinel);
	}

	/* ======================================================================
	   9. DELEGATED EVENT LISTENERS
	   ====================================================================== */
	function bindGlobalEvents() {
		if (window.__wspAuraShopBound) return;
		window.__wspAuraShopBound = true;
		// 1. Change events (Checkboxes, Price Inputs, Sort Select)
		document.addEventListener('change', function (e) {
			var t = e.target;

			if (t.matches('input[data-as-filter-input]')) {
				syncMirrorInputs(t);
				executeFilter({ paged: '1' });
				return;
			}

			if (t.matches('[data-as-orderby]')) {
				executeFilter({ orderby: t.value, paged: '1' });
				return;
			}

			if (t.matches('[data-as-range-min], [data-as-range-max]')) {
				var pw = t.closest('[data-as-price-wrap]');
				updatePriceSliderUI(pw);
				syncMirrorPriceWraps(pw);
				clearTimeout(debounceTimer);
				debounceTimer = setTimeout(function () {
					executeFilter({ paged: '1' });
				}, 120);
				return;
			}

			if (t.matches('[data-as-input-min], [data-as-input-max]')) {
				applyPriceTextInputsToSlider(t.closest('[data-as-price-wrap]'), true, 0);
			}
		});

		// Allow pressing Enter inside min/max price boxes to filter immediately
		document.addEventListener('keydown', function (e) {
			if (e.key === 'Enter' && e.target && e.target.matches && e.target.matches('[data-as-input-min], [data-as-input-max]')) {
				e.preventDefault();
				applyPriceTextInputsToSlider(e.target.closest('[data-as-price-wrap]'), true, 0);
			}
		});

		// 2. Live Input events (Price slider drag, Price text typing, Keyword search, Group quick search)
		document.addEventListener('input', function (e) {
			var t = e.target;

			if (t.matches('[data-as-range-min], [data-as-range-max]')) {
				var pwIn = t.closest('[data-as-price-wrap]');
				updatePriceSliderUI(pwIn);
				syncMirrorPriceWraps(pwIn);
				clearTimeout(debounceTimer);
				debounceTimer = setTimeout(function () {
					executeFilter({ paged: '1' });
				}, 420);
				return;
			}

			if (t.matches('[data-as-input-min], [data-as-input-max]')) {
				applyPriceTextInputsToSlider(t.closest('[data-as-price-wrap]'), true, 520);
				return;
			}

			if (t.matches('[data-as-search-input]')) {
				var hasTxt = t.value.trim().length > 0;
				// Mirror search value across horizontal + sidebar inputs
				document.querySelectorAll('[data-as-search-input]').forEach(function (other) {
					if (other !== t) other.value = t.value;
					var wrap = other.closest('.as-fg-search-box, .as-horiz-search');
					if (wrap) wrap.classList.toggle('has-value', hasTxt);
				});
				document.querySelectorAll('[data-as-clear-search]').forEach(function (clr) {
					clr.classList.toggle('is-hidden', !hasTxt);
				});
				clearTimeout(debounceTimer);
				debounceTimer = setTimeout(function () {
					executeFilter({ paged: '1' });
				}, 380);
				return;
			}

			if (t.matches('[data-as-group-filter]')) {
				var q = t.value.trim().toLowerCase();
				var body = t.closest('.as-fg-body');
				if (!body) return;
				body.querySelectorAll('[data-search-text]').forEach(function (row) {
					var txt = row.getAttribute('data-search-text') || '';
					row.style.display = (q === '' || txt.indexOf(q) !== -1) ? '' : 'none';
				});
			}
		});

		// 3. v3.6.0 Card hover orchestration: lazy hover-photo + swatch hover preview, with a clean reset.
		document.addEventListener('mouseover', function (e) {
			var target = e.target;
			if (!target || !target.closest) return;
			if (target.closest('.whb-header, .wd-side-hidden, .mobile-nav, .wd-toolbar')) return;

			var card = target.closest('.as-product-card');

			if (card !== hoveredCard) {
				if (hoveredCard) cardHoverEnd(hoveredCard);
				hoveredCard = card;
				if (card) cardHoverStart(card);
			}
			if (!card) return;

			// Hover preview (image swatches only, restored automatically on mouse-out)
			var sw = target.closest('[data-as-swatch-preview]');
			if (!sw || sw.classList.contains('is-selected')) return;
			// v3.6.4: no photo preview for a sold-out option
			if (sw.disabled || sw.hasAttribute('data-as-var-oos') || sw.classList.contains('is-oos')) return;
			var previewUrl = sw.getAttribute('data-as-swatch-preview');
			if (!previewUrl) return;
			card.querySelectorAll('.as-card-swatch.is-hover-preview').forEach(function (x) {
				if (x !== sw) x.classList.remove('is-hover-preview');
			});
			sw.classList.add('is-hover-preview');
			applyCardPhoto(card, previewUrl);
		}, { passive: true });

		document.addEventListener('mouseout', function (e) {
			if (e.relatedTarget || !hoveredCard) return;
			cardHoverEnd(hoveredCard);
			hoveredCard = null;
		}, { passive: true });

		// 4. Click events (0ms fast-bail on WoodMart header & drawers; release AuraShop lock if user opens WoodMart menu/cart!)
		document.addEventListener('click', function (e) {
			if (!e.target || !e.target.closest) return;
			if (e.target.closest('.whb-header, .wd-side-hidden, .mobile-nav, .wd-toolbar')) {
				if (hasAnyScrollLock() && e.target.closest('.wd-header-mobile-nav, .cart-widget-opener, .wd-tools-element')) {
					closeFilterDrawer();
					closeQuickView();
				}
				return;
			}

			var openDrawerBtn = e.target.closest('[data-as-open-drawer]');
			if (openDrawerBtn) {
				e.preventDefault();
				openFilterDrawer(openDrawerBtn);
				return;
			}

			var closeDrawerBtn = e.target.closest('[data-as-close-drawer]');
			if (closeDrawerBtn) {
				e.preventDefault();
				closeFilterDrawer();
				return;
			}

			var toggleGrpBtn = e.target.closest('[data-as-toggle-group]');
			if (toggleGrpBtn) {
				e.preventDefault();
				var grp = toggleGrpBtn.closest('.as-filter-group');
				if (grp) {
					var willOpen = grp.classList.contains('is-collapsed');
					grp.classList.toggle('is-open', willOpen);
					grp.classList.toggle('is-collapsed', !willOpen);
				}
				return;
			}

			var clearBtn = e.target.closest('[data-as-clear-all]');
			if (clearBtn) {
				e.preventDefault();
				clearAllFilters();
				return;
			}

			var clearSearchBtn = e.target.closest('[data-as-clear-search]');
			if (clearSearchBtn) {
				e.preventDefault();
				document.querySelectorAll('[data-as-search-input]').forEach(function (si) {
					si.value = '';
					var wrap = si.closest('.as-fg-search-box, .as-horiz-search');
					if (wrap) wrap.classList.remove('has-value');
				});
				document.querySelectorAll('[data-as-clear-search]').forEach(function (clr) {
					clr.classList.add('is-hidden');
				});
				executeFilter({ as_search: null, paged: '1' });
				return;
			}

			var resetCatsBtn = e.target.closest('[data-as-reset-cats]');
			if (resetCatsBtn) {
				e.preventDefault();
				getAllFilterWidgets().forEach(function (fw) {
					getFilterRoots(fw).forEach(function (root) {
						root.querySelectorAll('input[data-as-filter-input][name="as_cat"]').forEach(function (inp) {
							inp.checked = false;
							var pv = inp.closest('.as-color-option, .as-btn-pill, .as-horiz-pill');
							if (pv) pv.classList.remove('is-checked', 'is-active');
						});
						root.querySelectorAll('[data-as-reset-cats]').forEach(function (allBtn) {
							allBtn.classList.add('is-active');
						});
					});
				});
				executeFilter({ as_cat: null, paged: '1' });
				return;
			}

			var retryBtn = e.target.closest('[data-as-retry-filter]');
			if (retryBtn) {
				e.preventDefault();
				executeFilter(lastFilterOverrides || {}, lastFilterOpts || {});
				return;
			}

			var chipBtn = e.target.closest('[data-as-remove-key]');
			if (chipBtn) {
				e.preventDefault();
				removeSingleChip(
					chipBtn.getAttribute('data-as-remove-key'),
					chipBtn.getAttribute('data-as-remove-val')
				);
				return;
			}

			var ppBtn = e.target.closest('[data-as-per-page]');
			if (ppBtn) {
				e.preventDefault();
				var pp = ppBtn.getAttribute('data-as-per-page');
				document.querySelectorAll('.as-pp-link').forEach(function (b) {
					b.classList.toggle('is-active', b.getAttribute('data-as-per-page') === pp);
				});
				executeFilter({ per_page: pp, paged: '1' });
				return;
			}

			var colBtn = e.target.closest('[data-as-cols]');
			if (colBtn) {
				e.preventDefault();
				var cols = colBtn.getAttribute('data-as-cols');
				document.querySelectorAll('.as-col-switch').forEach(function (b) {
					b.classList.toggle('is-active', b.getAttribute('data-as-cols') === cols);
				});
				document.querySelectorAll('[data-as-archive-widget]').forEach(function (aw) {
					aw.style.setProperty('--as-cols-desktop', cols);
				});
				var nextState = collectFilterState({ per_row: cols });
				var ctxEl = document.querySelector('[data-as-context]');
				var base = window.location.pathname;
				if (ctxEl) {
					try { base = JSON.parse(ctxEl.getAttribute('data-as-context')).shop_url || base; } catch (err) {}
				}
				if (!isElementorPreviewEnv() && window.history && window.history.replaceState) {
					try {
						window.history.replaceState({ aurashop: true }, '', buildCleanUrl(nextState, base));
					} catch (repErr) {}
				}
				return;
			}

			var pageBtn = e.target.closest('[data-as-page]');
			if (pageBtn) {
				e.preventDefault();
				executeFilter({ paged: pageBtn.getAttribute('data-as-page') }, { scrollTop: true });
				return;
			}

			var lmBtn = e.target.closest('[data-as-load-more]');
			if (lmBtn) {
				e.preventDefault();
				lmBtn.classList.add('is-loading');
				executeFilter({ paged: lmBtn.getAttribute('data-as-load-more') }, { append: true, pushHistory: false });
				return;
			}

			// v3.6.0 Variation Swatch Click -> select the real variation (NEVER navigates to the product page!)
			var varSw = e.target.closest('.as-card-swatch[data-as-var-attr]');
			if (varSw) {
				e.preventDefault();
				// v3.6.4: a sold-out option can never be chosen
				if (varSw.disabled || varSw.hasAttribute('data-as-var-oos') || varSw.classList.contains('is-oos')) {
					return;
				}
				var scope = varSw.closest('.as-product-card') || varSw.closest('.as-qv-swatches-wrap') || document;
				var grp = varSw.closest('[data-as-var-group]');
				var wasSelected = varSw.classList.contains('is-selected');

				if (grp) {
					grp.querySelectorAll('.as-card-swatch').forEach(function (x) {
						x.classList.remove('is-selected', 'is-active', 'is-hover-preview');
					});
				}
				if (!wasSelected) {
					varSw.classList.add('is-selected', 'is-active');
					var swPrev = varSw.getAttribute('data-as-swatch-preview');
					if (swPrev) applyCardPhoto(scope, swPrev);
				} else if (scope && scope.classList && scope.classList.contains('as-product-card')) {
					if (!scope.querySelector('.as-card-swatch.is-selected')) restoreCardPhoto(scope);
				}

				// Quick View: swap the main photo to the variation image
				var qvSrc = varSw.getAttribute('data-as-qv-src');
				if (qvSrc) {
					var qvMain = document.querySelector('[data-as-qv-main]');
					if (qvMain) qvMain.setAttribute('src', qvSrc);
				}

				refreshSwatchAvailability(scope);

				if (scope && scope.classList && scope.classList.contains('as-product-card')) {
					syncCardAtc(scope);
				} else {
					syncQuickViewAtc();
				}
				return;
			}

			// Quantity stepper of the card "buy from the card" bar
			var vMinus = e.target.closest('[data-as-var-qty-minus]');
			if (vMinus) {
				e.preventDefault();
				e.stopPropagation();
				var vBar = vMinus.closest('[data-as-var-atc]');
				var vIn = vBar ? vBar.querySelector('[data-as-var-qty]') : null;
				if (vIn) vIn.value = String(Math.max(1, parseStepQty(vIn.value, 999) - 1));
				return;
			}

			var vPlus = e.target.closest('[data-as-var-qty-plus]');
			if (vPlus) {
				e.preventDefault();
				e.stopPropagation();
				var vBar2 = vPlus.closest('[data-as-var-atc]');
				var vIn2 = vBar2 ? vBar2.querySelector('[data-as-var-qty]') : null;
				var vMax = vBar2 ? (parseInt(vBar2.getAttribute('data-max'), 10) || 99) : 99;
				if (vIn2) vIn2.value = String(Math.min(Math.max(1, vMax), parseStepQty(vIn2.value, Math.max(1, vMax)) + 1));
				return;
			}

			var qvBtn = e.target.closest('[data-as-quickview]');
			if (qvBtn) {
				e.preventDefault();
				openQuickView(qvBtn.getAttribute('data-as-quickview'));
				return;
			}

			var qvClose = e.target.closest('[data-as-qv-close]');
			if (qvClose) {
				e.preventDefault();
				closeQuickView();
				return;
			}

			var qvThumb = e.target.closest('[data-as-qv-src]');
			if (qvThumb) {
				e.preventDefault();
				var mainImg = document.querySelector('[data-as-qv-main]');
				if (mainImg) mainImg.src = qvThumb.getAttribute('data-as-qv-src');
				if (qvThumb.classList.contains('as-qv-thumb')) {
					document.querySelectorAll('.as-qv-thumb').forEach(function (th) {
						th.classList.toggle('is-active', th === qvThumb);
					});
				} else if (qvThumb.classList.contains('as-card-swatch')) {
					var grp = qvThumb.closest('.as-card-swatches');
					if (grp) {
						grp.querySelectorAll('.as-card-swatch').forEach(function (s) {
							s.classList.toggle('is-active', s === qvThumb);
						});
					}
				}
				return;
			}

			var qtyMinus = e.target.closest('[data-as-qty-minus]');
			if (qtyMinus) {
				var qInput = qtyMinus.parentElement.querySelector('[data-as-qv-qty]');
				if (qInput) qInput.value = String(Math.max(1, (parseInt(qInput.value, 10) || 1) - 1));
				return;
			}

			var qtyPlus = e.target.closest('[data-as-qty-plus]');
			if (qtyPlus) {
				var qInput2 = qtyPlus.parentElement.querySelector('[data-as-qv-qty]');
				if (qInput2) qInput2.value = String((parseInt(qInput2.value, 10) || 1) + 1);
				return;
			}

			var atcBtn = e.target.closest('.as-ajax-atc');
			if (atcBtn) {
				e.preventDefault();
				e.stopPropagation();
				triggerAjaxAddToCart(atcBtn);
				return;
			}

			var wishBtn = e.target.closest('[data-as-wishlist]');
			if (wishBtn) {
				e.preventDefault();
				var wid = String(wishBtn.getAttribute('data-as-wishlist'));
				var idx = wishlistSet.indexOf(wid);
				var added = false;
				if (idx === -1) {
					wishlistSet.push(wid);
					added = true;
				} else {
					wishlistSet.splice(idx, 1);
				}
				saveLocalSet('aurashop_wishlist', wishlistSet);
				markLocalStates();
				if (typeof window.wspSyncWishlistSignal === 'function') {
					window.wspSyncWishlistSignal(wid, added);
				}
				return;
			}

			var cmpBtn = e.target.closest('[data-as-compare]');
			if (cmpBtn) {
				e.preventDefault();
				var cid = String(cmpBtn.getAttribute('data-as-compare'));
				var cidx = compareSet.indexOf(cid);
				if (cidx === -1) compareSet.push(cid);
				else compareSet.splice(cidx, 1);
				saveLocalSet('aurashop_compare', compareSet);
				markLocalStates();
				return;
			}

			// Simple Product Instant Stepper (+ / - on Grocery & Bistro cards)
			var ssBtn = e.target.closest('[data-as-ss-dec], [data-as-ss-inc]');
			if (ssBtn) {
				e.preventDefault();
				e.stopPropagation();
				var stepper = ssBtn.closest('[data-as-simple-stepper]');
				var cluster = ssBtn.closest('.as-atc-cluster');
				if (!stepper || !cluster) return;
				var valNode = stepper.querySelector('[data-as-ss-val]');
				var atcTarget = cluster.querySelector('.as-ajax-atc');
				if (!valNode || !atcTarget) return;
				var ssMax = parseInt(stepper.getAttribute('data-max'), 10) || 99;
				var cur = parseStepQty(valNode.textContent, Math.max(1, ssMax));
				var next = ssBtn.hasAttribute('data-as-ss-inc') ? Math.min(Math.max(1, ssMax), cur + 1) : Math.max(1, cur - 1);
				valNode.textContent = String(next);
				atcTarget.setAttribute('data-quantity', String(next));
			}
		});

		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape' && hasAnyScrollLock()) {
				closeFilterDrawer();
				closeQuickView();
			}
		});

		// Mutual exclusion: if WoodMart opens any side panel (mobile menu / side cart), release AuraShop drawer/modal cleanly
		if (window.jQuery) {
			window.jQuery(document).on('wdOpenSide', function () {
				if (hasAnyScrollLock()) {
					closeFilterDrawer();
					closeQuickView();
				}
			});
		}

		function hasAuraShopQuery(search) {
			return /[?&](?:filter_|min_price|max_price|orderby|as_page|per_page|per_row|in_stock|on_sale|featured|rating|rating_filter|as_s|as_search|as_cat|as_tag|as_brand|as_spec_|as_meta_|as_tax_)/i.test(search || '');
		}
		function syncDomFromSearch(searchStr) {
			var sp = new URLSearchParams(searchStr || '');
			var patch = { paged: sp.get('paged') || '1' };
			var cats = (sp.get('as_cat') || '').split(',').filter(Boolean);
			var brands = (sp.get('as_brand') || '').split(',').filter(Boolean);
			var tags = (sp.get('as_tag') || '').split(',').filter(Boolean);
			var ratings = (sp.get('rating_filter') || '').split(',').filter(Boolean);
			var searchVal = sp.get('as_search') || sp.get('as_s') || '';

			document.querySelectorAll('[data-as-search-input]').forEach(function (si) {
				si.value = searchVal;
				var wrap = si.closest('.as-fg-search-box, .as-horiz-search');
				if (wrap) wrap.classList.toggle('has-value', searchVal.length > 0);
			});
			document.querySelectorAll('[data-as-clear-search]').forEach(function (clr) {
				clr.classList.toggle('is-hidden', searchVal.length === 0);
			});

			document.querySelectorAll('.as-filter-widget').forEach(function (fw) {
				fw.querySelectorAll('input[data-as-filter-input]').forEach(function (inp) {
					var checked = false;
					if (inp.name === 'as_cat') checked = cats.indexOf(inp.value) !== -1;
					else if (inp.name === 'as_brand') checked = brands.indexOf(inp.value) !== -1;
					else if (inp.name === 'as_tag') checked = tags.indexOf(inp.value) !== -1;
					else if (inp.name === 'rating_filter') checked = ratings.indexOf(inp.value) !== -1;
					else if (inp.name === 'in_stock' || inp.name === 'on_sale' || inp.name === 'featured') {
						checked = sp.get(inp.name) === '1' || sp.get(inp.name) === 'yes';
					} else if (inp.name) {
						var vals = (sp.get(inp.name) || '').split(',').filter(Boolean);
						checked = vals.indexOf(inp.value) !== -1;
					}
					inp.checked = checked;
					var pv = inp.closest('.as-color-option, .as-btn-pill, .as-horiz-pill, .as-horiz-color-dot');
					if (pv) {
						pv.classList.toggle('is-checked', checked);
						pv.classList.toggle('is-active', checked);
					}
				});
				fw.querySelectorAll('[data-as-reset-cats]').forEach(function (allBtn) {
					allBtn.classList.toggle('is-active', cats.length === 0);
				});
				fw.querySelectorAll('[data-as-price-wrap]').forEach(function (pw) {
					var minB = parseFloat(pw.getAttribute('data-min-bound') || '0');
					var maxB = parseFloat(pw.getAttribute('data-max-bound') || '1000');
					var rMin = pw.querySelector('[data-as-range-min]');
					var rMax = pw.querySelector('[data-as-range-max]');
					var urlMin = parseLocalizedNumber(sp.get('min_price'));
					var urlMax = parseLocalizedNumber(sp.get('max_price'));
					if (rMin) rMin.value = String(isNaN(urlMin) ? minB : Math.max(minB, Math.min(maxB, urlMin)));
					if (rMax) rMax.value = String(isNaN(urlMax) ? maxB : Math.min(maxB, Math.max(minB, urlMax)));
					updatePriceSliderUI(pw);
				});
			});

			var sortVal = sp.get('orderby') || 'menu_order';
			document.querySelectorAll('[data-as-orderby]').forEach(function (sel) { sel.value = sortVal; });
			return patch;
		}
		window.addEventListener('popstate', function (e) {
			if (isElementorPreviewEnv()) {
				return;
			}
			var nextSearch = window.location.search;
			var isAuraPop = (e.state && e.state.aurashop) || (auraShopUsedHistory && nextSearch !== lastSearch) || hasAuraShopQuery(lastSearch) || hasAuraShopQuery(nextSearch);
			if (isAuraPop) {
				lastSearch = nextSearch;
				if (getPrimaryFilterWidget() || getPrimaryArchiveWidget()) {
					var patch = syncDomFromSearch(nextSearch);
					executeFilter(patch, { pushHistory: false });
				} else {
					window.location.reload();
				}
			}
		});

		var resizeTimer = null;
		window.addEventListener('resize', function () {
			clearTimeout(resizeTimer);
			resizeTimer = setTimeout(function () {
				syncFilterTriggerButtons();
				if (!mediaMatches('(max-width: 1024px)')) {
					var fw = getPrimaryFilterWidget();
					if (fw && fw.getAttribute('data-as-filter-design') !== 'design_2') {
						if (fw.classList.contains('is-drawer-open')) {
							closeFilterDrawer(true);
						} else if (fw._asPortal) {
							unmountFilterDrawerPortal(fw, true);
						}
					}
				}
			}, 120);
		}, { passive: true });
	}

	/* ======================================================================
	   10. BOOTSTRAP & ELEMENTOR LIVE EDITOR HOOKS
	   ====================================================================== */
	function initHorizQuickPillsDrag() {
		document.querySelectorAll('.as-horiz-quick-pills').forEach(function (track) {
			if (track._asDragInit) return;
			track._asDragInit = true;
			var isDown = false;
			var startX = 0;
			var startScroll = 0;
			var dragged = false;
			track.addEventListener('mousedown', function (ev) {
				if (ev.button !== 0) return;
				isDown = true;
				dragged = false;
				startX = ev.pageX;
				startScroll = track.scrollLeft;
			});
			window.addEventListener('mousemove', function (ev) {
				if (!isDown) return;
				var dx = ev.pageX - startX;
				if (Math.abs(dx) > 5) {
					dragged = true;
					track.classList.add('is-dragging');
					track.scrollLeft = startScroll - dx;
				}
			}, { passive: true });
			window.addEventListener('mouseup', function () {
				if (!isDown) return;
				isDown = false;
				track.classList.remove('is-dragging');
				if (dragged) {
					setTimeout(function () { dragged = false; }, 30);
				}
			});
			track.addEventListener('click', function (ev) {
				if (dragged) {
					ev.preventDefault();
					ev.stopPropagation();
				}
			}, true);
		});
	}

	function boot() {
		initAllPriceSliders();
		initHorizQuickPillsDrag();
		syncFilterTriggerButtons();
		markLocalStates();
		setupInfiniteScroll();
	}

	// Reused by the standalone showcase after its AJAX category tabs replace cards.
	document.addEventListener('aurashop:content_updated', function () {
		markLocalStates();
	});

	bindGlobalEvents();

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}

	// Elementor Frontend Live Preview Compatibility (handles both before & after elementor/frontend/init)
	var elHooksRegistered = false;
	function registerElementorWidgetHooks() {
		if (elHooksRegistered || !window.elementorFrontend || !window.elementorFrontend.hooks) {
			return;
		}
		elHooksRegistered = true;
		window.elementorFrontend.hooks.addAction('frontend/element_ready/aurashop_smart_filter.default', boot);
		window.elementorFrontend.hooks.addAction('frontend/element_ready/aurashop_product_archive.default', boot);
		window.elementorFrontend.hooks.addAction('frontend/element_ready/aurashop_product_showcase.default', boot);
		window.elementorFrontend.hooks.addAction('frontend/element_ready/aurashop_home_collections.default', boot);
	}

	registerElementorWidgetHooks();
	if (window.jQuery) {
		window.jQuery(window).on('elementor/frontend/init', registerElementorWidgetHooks);
	}
})();
