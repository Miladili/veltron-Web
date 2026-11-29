/**
 * Header builder — bar rotation, sticky detection, mobile search.
 *
 * @package WSP_Elementor_Product
 */
(function () {
	'use strict';

	var cfg = window.WSPHeader || {};

	/* ------------------------------------------------------- announcement bar */

	var bar = document.getElementById('wsp-hb-bar');
	if (bar) {
		var messages = Array.prototype.slice.call(bar.querySelectorAll('.wsp-hb-msg'));
		var current = 0;

		if (messages.length > 1 && cfg.speed) {
			window.setInterval(function () {
				messages[current].classList.remove('is-on');
				current = (current + 1) % messages.length;
				messages[current].classList.add('is-on');
			}, Math.max(3000, cfg.speed));
		}

		var dismiss = bar.querySelector('.wsp-hb-dismiss');
		if (dismiss) {
			dismiss.addEventListener('click', function () {
				var days = parseInt(cfg.hideDays, 10) || 0;
				var stamp = Math.floor(Date.now() / 1000);
				document.cookie = 'wsp_hb_hide=' + stamp + ';path=/;max-age=' + (days * 86400) + ';samesite=lax';
				bar.classList.add('is-hidden');
				document.documentElement.style.setProperty('--wsp-hb-bar-height', '0px');
				window.setTimeout(function () {
					bar.remove();
				}, 320);
			});
		}
	}

	/* ------------------------------------------------------------- sticky logic */

	if (cfg.sticky) {
		var header = document.querySelector('.site-header, header#masthead, .elementor-location-header, .whb-header, #header');
		var stuckAt = 40;

		if (header) {
			var onScroll = function () {
				var y = window.pageYOffset || document.documentElement.scrollTop || 0;
				var stuck = y > stuckAt;
				if (stuck !== header.classList.contains('wsp-hb-stuck')) {
					header.classList.toggle('wsp-hb-stuck', stuck);
				}
				document.documentElement.classList.toggle('wsp-hb-scrolled', stuck);
			};
			onScroll();
			window.addEventListener('scroll', onScroll, { passive: true });
		}
	}

	/* ----------------------------------------------------------- mobile search */

	var searchLink = document.querySelector('[data-wsp-hb-search]');
	if (searchLink) {
		searchLink.addEventListener('click', function (event) {
			var form = document.querySelector('.wsp-ai-search, form.woocommerce-product-search, form.search-form, .wsp-header-search form');
			if (form) {
				event.preventDefault();
				form.scrollIntoView({ behavior: 'smooth', block: 'center' });
				var input = form.querySelector('input[type="search"], input[name="s"], input[type="text"]');
				if (input) {
					window.setTimeout(function () {
						input.focus();
					}, 320);
				}
			}
		});
	}
})();

/* ============================================================================
 * The store header (opt-in)
 *
 * Four small behaviours, each independent so a missing node never breaks the
 * others: mobile burger + submenu accordion, the expanding search field, the
 * language dropdown, and a stuck state once the page scrolls.
 * ========================================================================= */
(function () {
	'use strict';

	var header = document.querySelector('.wsp-hdr');
	if (!header) {
		return;
	}

	/* ------------------------------------------------------------ mobile menu */

	var burger = header.querySelector('[data-wsp-hdr-burger]');
	var nav = header.querySelector('.wsp-hdr-nav');

	if (burger && nav) {
		burger.addEventListener('click', function () {
			var open = nav.classList.toggle('is-open');
			burger.setAttribute('aria-expanded', open ? 'true' : 'false');
		});
	}

	// On small screens a parent item opens its panel instead of navigating.
	Array.prototype.forEach.call(header.querySelectorAll('.wsp-hdr-menu > li.has-mega > a, .wsp-hdr-menu > li.menu-item-has-children > a'), function (link) {
		link.addEventListener('click', function (event) {
			if (window.innerWidth > 900) {
				return;
			}
			var li = link.parentNode;
			var willOpen = !li.classList.contains('is-open');
			event.preventDefault();
			Array.prototype.forEach.call(header.querySelectorAll('.wsp-hdr-menu > li'), function (other) {
				if (other !== li) {
					other.classList.remove('is-open');
				}
			});
			li.classList.toggle('is-open', willOpen);
		});
	});

	/* ----------------------------------------------------------- search field */

	var search = header.querySelector('[data-wsp-hdr-search]');
	if (search) {
		var searchBtn = search.querySelector('.wsp-hdr-icon');
		var searchInput = search.querySelector('input[type="search"]');

		if (searchBtn) {
			searchBtn.addEventListener('click', function (event) {
				event.preventDefault();
				var open = search.classList.toggle('is-open');
				searchBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
				if (open && searchInput) {
					window.setTimeout(function () { searchInput.focus(); }, 180);
				}
			});
		}

		document.addEventListener('click', function (event) {
			if (!search.contains(event.target)) {
				search.classList.remove('is-open');
				if (searchBtn) {
					searchBtn.setAttribute('aria-expanded', 'false');
				}
			}
		});
	}

	/* ------------------------------------------------------- language dropdown */

	var lang = header.querySelector('[data-wsp-hdr-lang]');
	if (lang) {
		var langBtn = lang.querySelector('.wsp-hdr-lang-btn');
		if (langBtn) {
			langBtn.addEventListener('click', function (event) {
				event.preventDefault();
				var open = lang.classList.toggle('is-open');
				langBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
			});
		}
		document.addEventListener('click', function (event) {
			if (!lang.contains(event.target)) {
				lang.classList.remove('is-open');
				if (langBtn) {
					langBtn.setAttribute('aria-expanded', 'false');
				}
			}
		});
	}

	/* --------------------------------------------------------------- stuck state */

	var onScroll = function () {
		header.classList.toggle('is-stuck', window.pageYOffset > 12);
	};
	window.addEventListener('scroll', onScroll, { passive: true });
	onScroll();

	/* ------------------------------------------------------------------ escape */

	document.addEventListener('keydown', function (event) {
		if (event.key !== 'Escape') {
			return;
		}
		if (nav) {
			nav.classList.remove('is-open');
		}
		header.classList.remove('is-open');
		Array.prototype.forEach.call(header.querySelectorAll('.is-open'), function (el) {
			el.classList.remove('is-open');
		});
		if (burger) {
			burger.setAttribute('aria-expanded', 'false');
		}
	});
})();
