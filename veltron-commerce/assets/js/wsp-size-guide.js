/**
 * Size guide — unit conversion, modal, and measurement → size finder.
 *
 * @package WSP_Elementor_Product
 */
(function () {
	'use strict';

	var roots = document.querySelectorAll('[data-wsp-size]');
	if (!roots.length) {
		return;
	}

	function parseNumber(value) {
		var match = String(value == null ? '' : value).replace(',', '.').match(/-?\d+(\.\d+)?/);
		return match ? parseFloat(match[0]) : null;
	}

	function convert(value, from, to) {
		var number = parseNumber(value);
		if (number === null || from === to) {
			return value;
		}
		var factor = { cm: 10, mm: 1, inch: 25.4 };
		if (!factor[from] || !factor[to]) {
			return value;
		}
		var result = number * factor[from] / factor[to];
		return (to === 'inch' ? result.toFixed(2) : result.toFixed(1)).replace(/\.0$/, '');
	}

	function setup(root) {
		var cfg = {};
		try {
			cfg = JSON.parse(root.getAttribute('data-wsp-size') || '{}') || {};
		} catch (err) {
			return;
		}

		var rows = Array.isArray(cfg.rows) ? cfg.rows : [];
		var fitCol = parseInt(cfg.fitCol, 10) || 1;
		var unit = cfg.unit || 'cm';
		var strings = cfg.strings || {};
		var currentUnit = 'original';

		var table = root.querySelector('.wsp-size-table');
		var modal = root.querySelector('.wsp-size-modal');
		var trigger = root.querySelector('.wsp-size-trigger');
		var closeButtons = root.querySelectorAll('[data-wsp-size-close]');
		var unitButtons = root.querySelectorAll('[data-wsp-unit]');
		var finder = root.querySelector('.wsp-size-finder');
		var resultEl = root.querySelector('.wsp-size-result');

		/* ---------------------------------------------------------- units */

		function applyUnits(mode) {
			currentUnit = mode;
			if (!table) {
				return;
			}
			// Convert every cell that looks numeric, except the size column itself.
			Array.prototype.forEach.call(table.querySelectorAll('td'), function (cell) {
				var col = parseInt(cell.getAttribute('data-col'), 10);
				var original = cell.getAttribute('data-original') || '';
				if (col === 0 || col === fitCol || mode === 'original' || unit === 'inch') {
					cell.textContent = original;
					return;
				}
				// Preserve ranges by converting each side of the dash.
				cell.textContent = original
					.split(/\s*[–-]\s*/)
					.map(function (part) {
						return convert(part, unit, 'inch');
					})
					.join(' – ');
			});

			var placeholder = finder ? finder.querySelector('input') : null;
			if (placeholder) {
				placeholder.setAttribute('placeholder', mode === 'original' ? unit : (unit === 'inch' ? 'cm' : 'inch'));
			}
		}

		Array.prototype.forEach.call(unitButtons, function (button) {
			button.addEventListener('click', function () {
				Array.prototype.forEach.call(unitButtons, function (other) {
					other.classList.remove('is-on');
				});
				button.classList.add('is-on');
				applyUnits(button.getAttribute('data-wsp-unit'));
			});
		});

		/* ---------------------------------------------------------- modal */

		function openModal() {
			if (!modal) {
				return;
			}
			modal.hidden = false;
			document.body.classList.add('wsp-size-open');
		}

		function closeModal() {
			if (!modal) {
				return;
			}
			modal.hidden = true;
			document.body.classList.remove('wsp-size-open');
		}

		if (trigger) {
			trigger.addEventListener('click', openModal);
		}
		Array.prototype.forEach.call(closeButtons, function (button) {
			button.addEventListener('click', closeModal);
		});
		document.addEventListener('keydown', function (event) {
			if (event.key === 'Escape') {
				closeModal();
			}
		});

		/* --------------------------------------------------------- finder */

		if (finder) {
			finder.addEventListener('submit', function (event) {
				event.preventDefault();
				var input = finder.querySelector('input');
				var raw = input ? parseNumber(input.value) : null;

				if (raw === null) {
					if (resultEl) {
						resultEl.textContent = strings.invalid || 'Enter a number.';
						resultEl.classList.add('is-error');
					}
					return;
				}

				// Normalise the measurement to the guide's own unit.
				var measurement = raw;
				var from = currentUnit === 'original' ? unit : (unit === 'inch' ? 'cm' : 'inch');
				if (from !== unit) {
					measurement = parseFloat(convert(String(raw), from, unit));
				}

				if (!rows.length) {
					return;
				}

				// Find the closest row by the fit column's first number.
				var best = null;
				rows.forEach(function (row) {
					var cell = String(row[fitCol] == null ? row[1] : row[fitCol]);
					var value = parseNumber(cell);
					if (value === null) {
						return;
					}
					var distance = Math.abs(value - measurement);
					if (!best || distance < best.distance) {
						best = { size: String(row[0]), distance: distance, cell: cell };
					}
				});

				if (!best) {
					return;
				}

				var template = strings.recommend || 'We suggest size %s';
				var message = template.replace('%s', best.size);
				if (best.distance > 2.5 && measurement > 0) {
					message += ' · ' + (strings.close || '');
				}
				if (resultEl) {
					resultEl.classList.remove('is-error');
					resultEl.innerHTML = '<strong>' + message + '</strong>';

					// Highlight the matching row.
					Array.prototype.forEach.call(table.querySelectorAll('tbody tr'), function (tr) {
						var first = tr.querySelector('td');
						tr.classList.toggle('is-best', !!first && first.textContent.trim() === best.size);
					});
				}
			});
		}

		applyUnits('original');
	}

	Array.prototype.forEach.call(roots, setup);
})();
