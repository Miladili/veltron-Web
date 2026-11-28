/**
 * Promo bar, countdowns and sticky product CTA.
 *
 * @package WSP_Elementor_Product
 */
(function () {
	'use strict';

	/* ------------------------------------------------------------- helpers */

	function pad(value) {
		return (value < 10 ? '0' : '') + value;
	}

	function tick(el, endMs, strings) {
		var units = {
			d: el.querySelector('[data-unit="d"]'),
			h: el.querySelector('[data-unit="h"]'),
			m: el.querySelector('[data-unit="m"]'),
			s: el.querySelector('[data-unit="s"]')
		};

		function paint() {
			var remaining = Math.max(0, endMs - Date.now());
			var totalSeconds = Math.floor(remaining / 1000);
			var days = Math.floor(totalSeconds / 86400);
			var hours = Math.floor((totalSeconds % 86400) / 3600);
			var minutes = Math.floor((totalSeconds % 3600) / 60);
			var seconds = totalSeconds % 60;

			if (units.d) { units.d.textContent = String(days); }
			if (units.h) { units.h.textContent = pad(hours); }
			if (units.m) { units.m.textContent = pad(minutes); }
			if (units.s) { units.s.textContent = pad(seconds); }

			if (remaining <= 0) {
				window.clearInterval(handle);
				el.classList.add('is-over');
				var bar = el.closest('.wsp-pb');
				if (bar) {
					bar.classList.add('is-expired');
				}
				if (strings && strings.expired) {
					el.setAttribute('title', strings.expired);
				}
			}
		}

		var handle = window.setInterval(paint, 1000);
		paint();
		return handle;
	}

	function copy(text, done) {
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(text).then(done).catch(done);
			return;
		}
		var temp = document.createElement('textarea');
		temp.value = text;
		temp.setAttribute('readonly', 'readonly');
		temp.style.position = 'absolute';
		temp.style.insetInlineStart = '-9999px';
		document.body.appendChild(temp);
		temp.select();
		try {
			document.execCommand('copy');
		} catch (err) {
			// Clipboard not available — the code is still visible.
		}
		temp.remove();
		done();
	}

	/* ------------------------------------------------------------ promo bar */

	var bar = document.getElementById('wsp-promo-bar');
	if (bar) {
		var cfg = {};
		try {
			cfg = JSON.parse(bar.getAttribute('data-wsp-promo') || '{}') || {};
		} catch (err) {
			cfg = {};
		}
		var timer = bar.querySelector('.wsp-pb-timer');
		if (timer && cfg.ends > 0) {
			tick(timer, cfg.ends, cfg.strings || {});
		}

		bar.addEventListener('click', function (event) {
			var copyBtn = event.target.closest('[data-wsp-copy]');
			if (copyBtn) {
				copy(copyBtn.getAttribute('data-wsp-copy'), function () {
					copyBtn.classList.add('is-copied');
					var hint = copyBtn.querySelector('.wsp-pb-code-hint');
					if (hint) {
						hint.textContent = (cfg.strings && cfg.strings.copied) || 'Copied!';
					}
				});
				return;
			}
			if (event.target.closest('.wsp-pb-close')) {
				bar.classList.add('is-hidden');
				document.body.classList.remove('wsp-pb-open');
				document.cookie = 'wsp_promo_hide=1;path=/;max-age=' + 7 * 86400 + ';samesite=lax';
			}
		});

		if (!bar.classList.contains('is-hidden')) {
			document.body.classList.add('wsp-pb-open');
		}
	}

	/* ----------------------------------------------------------- countdowns */

	Array.prototype.forEach.call(document.querySelectorAll('[data-wsp-countdown]'), function (el) {
		var end = parseInt(el.getAttribute('data-wsp-countdown'), 10);
		if (end > 0) {
			tick(el, end, {});
		}
	});

	/* ---------------------------------------------------------- sticky CTA */

	var cta = document.querySelector('[data-wsp-pcta]');
	if (cta) {
		var form = document.querySelector('form.cart');
		var realButton = form ? form.querySelector('.single_add_to_cart_button, button[type="submit"]') : null;
		var addButton = cta.querySelector('[data-wsp-pcta-add]');

		var updateFromForm = function () {
			if (!form) {
				return;
			}
			var variationId = form.querySelector('input[name="variation_id"]');
			var priceEl = document.querySelector('.woocommerce-variation-price .amount, .summary .price .amount');
			var priceTarget = cta.querySelector('.wsp-pcta-meta span');
			if (priceEl && priceTarget) {
				priceTarget.textContent = priceEl.textContent;
			}
			var outOfStock = !!variationId && variationId.value === '0';
			if (addButton) {
				addButton.disabled = outOfStock;
			}
		};

		// Show the bar once the real add-to-cart button leaves the viewport.
		if (realButton && 'IntersectionObserver' in window) {
			var observer = new IntersectionObserver(function (entries) {
				entries.forEach(function (entry) {
					var shouldShow = !entry.isIntersecting && window.pageYOffset > 240;
					cta.hidden = !shouldShow;
					document.body.classList.toggle('wsp-pcta-open', shouldShow);
				});
			}, { threshold: 0, rootMargin: '-70px 0px 0px 0px' });
			observer.observe(realButton);
		}

		if (form) {
			form.addEventListener('change', updateFromForm);
			form.addEventListener('input', updateFromForm);
			window.setTimeout(updateFromForm, 400);
		}

		if (addButton) {
			addButton.addEventListener('click', function () {
				if (!realButton) {
					return;
				}
				realButton.click();
				addButton.textContent = '✓';
				window.setTimeout(function () {
					addButton.textContent = addButton.getAttribute('data-label') || addButton.textContent;
				}, 1600);
			});
		}
	}
})();
