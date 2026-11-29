/**
 * Dynamic Pricing — admin form controller.
 *
 * Shows only the sections that belong to the selected rule type, keeps the
 * scope pickers in sync with the "applies to" select, and manages tier rows.
 *
 * @package WSP_Elementor_Product
 */
(function () {
	'use strict';

	var form = document.getElementById('wsp-dyp-form');
	if (!form) {
		return;
	}

	var typeSelect = form.querySelector('select[name="type"]');
	var scopeSelect = form.querySelector('select[name="scope"]');
	var sections = Array.prototype.slice.call(form.querySelectorAll('.wsp-dyp-section'));
	var products = form.querySelector('.wsp-dyp-products');
	var cats = form.querySelector('.wsp-dyp-cats');

	function syncType() {
		var type = typeSelect ? typeSelect.value : 'bulk';
		sections.forEach(function (section) {
			var forType = section.getAttribute('data-for');
			section.style.display = forType === type || (type === 'scheduled' && forType === 'role') ? '' : 'none';
		});
	}

	function syncScope() {
		var scope = scopeSelect ? scopeSelect.value : 'all';
		if (products) {
			products.style.display = scope === 'products' ? 'block' : 'none';
		}
		if (cats) {
			cats.style.display = scope === 'categories' ? 'grid' : 'none';
		}
	}

	form.addEventListener('change', function (event) {
		if (event.target.name === 'type') {
			syncType();
		}
		if (event.target.name === 'scope') {
			syncScope();
		}
		// The picker's own handler covers .wsp-picker-item; keep the legacy grid
		// working for any other module still rendering .wsp-suite-pick.
		if (event.target.type === 'checkbox' && event.target.closest('.wsp-suite-pick')) {
			event.target.closest('.wsp-suite-pick').classList.toggle('is-on', event.target.checked);
		}
	});

	var tiers = document.getElementById('wsp-dyp-tiers');
	var addTier = document.getElementById('wsp-dyp-add-tier');

	if (addTier && tiers) {
		addTier.addEventListener('click', function () {
			var row = document.createElement('div');
			row.className = 'wsp-dyp-tier';
			row.innerHTML =
				'<input type="number" min="1" name="tier_min[]" placeholder="9" />' +
				'<select name="tier_type[]">' +
					'<option value="percent">% off</option>' +
					'<option value="fixed">fixed off</option>' +
				'</select>' +
				'<input type="number" step="0.01" min="0" name="tier_value[]" placeholder="22" />' +
				'<button type="button" class="wsp-dyp-drop" aria-label="Remove">×</button>';
			tiers.appendChild(row);
			var first = row.querySelector('input');
			if (first) {
				first.focus();
			}
		});

		tiers.addEventListener('click', function (event) {
			if (event.target.closest('.wsp-dyp-drop')) {
				var row = event.target.closest('.wsp-dyp-tier');
				if (tiers.querySelectorAll('.wsp-dyp-tier').length > 1) {
					row.remove();
				}
			}
		});
	}

	syncType();
	syncScope();
})();
