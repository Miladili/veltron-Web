/**
 * 1-click post-purchase upsell — front-end controller.
 *
 * @package WSP_Elementor_Product
 */
(function () {
	'use strict';

	var root = document.getElementById('wsp-upsell');
	if (!root) {
		return;
	}

	var cfg = {};
	try {
		cfg = JSON.parse(root.getAttribute('data-wsp-upsell') || '{}') || {};
	} catch (err) {
		return;
	}

	var strings = cfg.strings || {};
	var status = root.querySelector('.wsp-ups-status');
	var clock = root.querySelector('.wsp-ups-clock');
	var cards = Array.prototype.slice.call(root.querySelectorAll('.wsp-ups-card'));
	var timer = null;
	var remaining = parseInt(cfg.countdown, 10) || 0;
	var busy = false;

	function say(text) {
		if (status) {
			status.textContent = text || '';
		}
	}

	function pad(n) {
		return (n < 10 ? '0' : '') + n;
	}

	function paintClock() {
		if (!clock) {
			return;
		}
		var m = Math.floor(remaining / 60);
		var s = remaining % 60;
		clock.textContent = pad(m) + ':' + pad(s);
		if (remaining <= 30) {
			clock.classList.add('is-urgent');
		}
	}

	function stopTimer() {
		if (timer) {
			window.clearInterval(timer);
			timer = null;
		}
	}

	function startTimer() {
		if (!cfg.showTimer || remaining <= 0) {
			return;
		}
		paintClock();
		timer = window.setInterval(function () {
			remaining -= 1;
			paintClock();
			if (remaining <= 0) {
				stopTimer();
				cards.forEach(function (card) {
					card.classList.add('is-expired');
					var add = card.querySelector('.wsp-ups-add');
					if (add) {
						add.disabled = true;
					}
				});
				say(strings.expired || 'The reserved discount has expired.');
			}
		}, 1000);
	}

	function formBody(fields) {
		var body = new window.URLSearchParams();
		Object.keys(fields).forEach(function (key) {
			body.append(key, fields[key]);
		});
		body.append('nonce', cfg.nonce);
		body.append('order_id', cfg.orderId);
		body.append('order_key', cfg.orderKey);
		return body;
	}

	// Keep the "action" parameter first for admin-ajax.php.
	function submit(action, fields) {
		var body = formBody(fields);
		body.set('action', action);
		return window.fetch(cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		}).then(function (res) {
			return res.json();
		});
	}

	root.addEventListener('click', function (event) {
		var addBtn = event.target.closest('.wsp-ups-add');
		var skipBtn = event.target.closest('.wsp-ups-skip');

		if (skipBtn) {
			event.preventDefault();
			submit(cfg.actionSkip, {}).catch(function () {});
			root.classList.add('is-collapsed');
			say(strings.skipped || '');
			stopTimer();
			return;
		}

		if (!addBtn || busy) {
			return;
		}
		event.preventDefault();
		busy = true;
		var card = addBtn.closest('.wsp-ups-card');
		var productId = addBtn.getAttribute('data-id');
		addBtn.disabled = true;
		addBtn.classList.add('is-busy');
		say(strings.adding || 'Adding…');

		submit(cfg.actionAdd, { product_id: productId })
			.then(function (res) {
				if (res && res.success) {
					card.classList.add('is-added');
					say((strings.added || 'Added to order %s').replace('%s', res.data && res.data.total ? res.data.total : ''));
					if (res.data && res.data.note) {
						say(res.data.note);
					}
					stopTimer();
					// Refresh the receipt totals without a full page reload.
					cards.forEach(function (other) {
						if (other !== card) {
							other.classList.add('is-hidden');
						}
					});
					root.classList.add('is-collapsed');
				} else {
					// Fall back to the cart so the shopper never loses the offer.
					addBtn.disabled = false;
					addBtn.classList.remove('is-busy');
					say(strings.failed || '');
					if (res && res.data && res.data.message) {
						say(res.data.message);
					}
				}
			})
			.catch(function () {
				addBtn.disabled = false;
				addBtn.classList.remove('is-busy');
				say(strings.failed || '');
			})
			.finally(function () {
				busy = false;
			});
	});

	startTimer();
})();
