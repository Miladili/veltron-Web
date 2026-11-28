/**
 * Social proof — viewer refresh, purchase toasts, low-stock pulse.
 *
 * @package WSP_Elementor_Product
 */
(function () {
	'use strict';

	var roots = document.querySelectorAll('[data-wsp-sp]');
	if (!roots.length) {
		return;
	}

	var cfg = window.WSPSocial || {};
	var strings = cfg.strings || {};

	function rotator(payload) {
		var purchases = Array.isArray(payload.purchases) ? payload.purchases : [];
		var el = document.querySelector('.wsp-sp-purchase');

		if (!cfg.showPurchases || purchases.length < 2 || !el) {
			return;
		}

		var index = 0;
		window.setInterval(function () {
			index = (index + 1) % purchases.length;
			var item = purchases[index];
			el.style.opacity = '0';
			window.setTimeout(function () {
				el.innerHTML = (item.city
					? (strings.bought || '').replace('%1$s', item.name).replace('%2$s', item.city)
					: (strings.boughtNoCity || '%s recently bought this').replace('%s', item.name)
				) + ' · <span class="wsp-sp-when">' + (item.when || '') + '</span>';
				el.style.opacity = '1';
			}, 280);
		}, Math.max(5000, cfg.interval || 9000));
	}

	function refreshViewers(root) {
		var el = root.querySelector('.wsp-sp-viewers');
		if (!el || !cfg.ajaxUrl) {
			return;
		}
		var id = parseInt(root.getAttribute('data-product'), 10);
		if (!id) {
			var match = document.body.className.match(/postid-(\d+)/);
			id = match ? parseInt(match[1], 10) : 0;
		}
		if (!id) {
			return;
		}

		window.setInterval(function () {
			var body = new window.URLSearchParams();
			body.append('action', cfg.action);
			body.append('nonce', cfg.nonce);
			body.append('product_id', String(id));

			window.fetch(cfg.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString()
			})
				.then(function (res) { return res.json(); })
				.then(function (res) {
					if (!res || !res.success || !res.data) {
						return;
					}
					var count = parseInt(res.data.viewers, 10) || 0;
					if (count > 0) {
						el.innerHTML = '<span class="wsp-sp-dot"></span>' + (strings.viewing || '%d people are viewing this right now').replace('%d', count);
					}
				})
				.catch(function () {
					// Network hiccup — the last known count stays on screen.
				});
		}, 45000);
	}

	Array.prototype.forEach.call(roots, function (root) {
		var payload = {};
		try {
			payload = JSON.parse(root.getAttribute('data-wsp-sp') || '{}') || {};
		} catch (err) {
			return;
		}
		rotator(payload);
		refreshViewers(root);
	});
})();
