/**
 * Spin to Win — admin prize rows.
 *
 * @package WSP_Elementor_Product
 */
(function () {
	'use strict';

	var wrap = document.getElementById('wsp-spin-segments');
	var addButton = document.getElementById('wsp-spin-add-seg');

	if (!wrap || !addButton) {
		return;
	}

	addButton.addEventListener('click', function () {
		if (wrap.querySelectorAll('.wsp-spin-seg-row').length >= 10) {
			window.alert('Ten segments is the practical maximum for a readable wheel.');
			return;
		}
		var row = document.createElement('div');
		row.className = 'wsp-spin-seg-row';
		row.innerHTML =
			'<input type="text" name="seg_label[]" value="" placeholder="Prize label" />' +
			'<select name="seg_type[]">' +
				'<option value="percent">% off</option>' +
				'<option value="fixed">fixed off</option>' +
				'<option value="shipping">free ship</option>' +
				'<option value="none">no prize</option>' +
			'</select>' +
			'<input type="number" step="0.01" min="0" name="seg_value[]" value="10" />' +
			'<input type="number" min="0" name="seg_weight[]" value="10" />' +
			'<button type="button" class="wsp-spin-seg-drop" aria-label="Remove">×</button>';
		wrap.appendChild(row);
		var input = row.querySelector('input');
		if (input) {
			input.focus();
		}
	});

	wrap.addEventListener('click', function (event) {
		var drop = event.target.closest('.wsp-spin-seg-drop');
		if (!drop) {
			return;
		}
		if (wrap.querySelectorAll('.wsp-spin-seg-row').length <= 3) {
			window.alert('A wheel needs at least three prizes.');
			return;
		}
		drop.closest('.wsp-spin-seg-row').remove();
	});
})();
