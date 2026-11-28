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
