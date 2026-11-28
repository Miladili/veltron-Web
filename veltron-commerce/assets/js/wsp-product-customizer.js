/**
 * Product customizer — live preview + price total.
 *
 * @package WSP_Elementor_Product
 */
(function () {
	'use strict';

	var root = document.querySelector('.wsp-custom');
	if (!root) {
		return;
	}

	var cfg = window.WSPCustom || {};
	var strings = cfg.strings || {};
	var currency = cfg.currency || { symbol: '€', decimals: 2, format: '%1$s%2$s' };
	var previewEl = root.querySelector('[data-wsp-preview]');
	var totalEl = root.querySelector('[data-wsp-custom-total]');
	var inputs = root.querySelectorAll('[data-wsp-custom-field]');

	function formatMoney(amount) {
		var value = Number(amount || 0).toFixed(parseInt(currency.decimals, 10) || 2);
		var parts = value.split('.');
		parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, ',');
		var number = parts.join('.');
		return String(currency.format || '%1$s%2$s')
			.replace('%1$s', currency.symbol || '€')
			.replace('%2$s', number);
	}

	function recalc() {
		var total = 0;
		Array.prototype.forEach.call(inputs, function (input) {
			var field = input.closest('.wsp-custom-field');
			var price = parseFloat((field && field.getAttribute('data-price')) || input.getAttribute('data-price') || '0');
			if (isNaN(price) || price <= 0) {
				return;
			}
			if (input.type === 'checkbox') {
				if (input.checked) {
					total += price;
				}
				return;
			}
			// A file field only costs something once a file is chosen.
			if (input.type === 'file') {
				if (input.files && input.files.length) {
					total += price;
				}
				return;
			}
			if (input.value && input.value.trim() !== '') {
				total += price;
			}
		});
		if (totalEl) {
			totalEl.textContent = formatMoney(total);
		}
	}

	function updatePreview(input) {
		if (!previewEl || !input.hasAttribute('data-preview-target')) {
			return;
		}
		previewEl.textContent = input.value || '—';
	}

	root.addEventListener('input', function (event) {
		var input = event.target.closest('[data-wsp-custom-field]');
		if (!input) {
			return;
		}
		updatePreview(input);
		recalc();
	});

	root.addEventListener('change', function (event) {
		var input = event.target.closest('[data-wsp-custom-field]');
		if (!input) {
			return;
		}
		if (input.type === 'checkbox' && input.closest('.wsp-custom-check')) {
			input.closest('.wsp-custom-check').classList.toggle('is-on', input.checked);
		}
		updatePreview(input);
		recalc();
	});

	// Character counter on maxlength'd text fields.
	Array.prototype.forEach.call(inputs, function (input) {
		var max = parseInt(input.getAttribute('maxlength'), 10);
		if (!max || input.type !== 'text') {
			return;
		}
		var help = input.closest('.wsp-custom-field');
		var note = help ? help.querySelector('.wsp-custom-help') : null;
		if (!note) {
			return;
		}
		var original = note.textContent;
		input.addEventListener('input', function () {
			if (input.value.length > max * 0.75) {
				note.textContent = (strings.max || 'Maximum %d characters').replace('%d', String(max)) + ' · ' + input.value.length + '/' + max;
			} else {
				note.textContent = original;
			}
		});
	});

	recalc();
})();
