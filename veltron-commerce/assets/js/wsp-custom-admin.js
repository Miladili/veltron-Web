/**
 * Customizer admin — repeatable field builder.
 *
 * @package WSP_Elementor_Product
 */
(function () {
	'use strict';

	var wrap = document.getElementById('wsp-custom-fields');
	var jsonInput = document.getElementById('wsp-custom-json');
	var addButton = document.getElementById('wsp-custom-add');
	var form = document.getElementById('wsp-custom-form');

	if (!wrap || !jsonInput || !form) {
		return;
	}

	var state = [];
	try {
		state = JSON.parse(wrap.getAttribute('data-initial') || '[]') || [];
	} catch (err) {
		state = [];
	}
	if (!Array.isArray(state) || !state.length) {
		state = [{ key: '', label: '', type: 'text', max: 18, price: 12, required: '', help: '', options: '' }];
	}

	var KINDS = [
		['text', 'Text'],
		['textarea', 'Long text'],
		['select', 'Dropdown'],
		['checkbox', 'Checkbox'],
		['file', 'Artwork upload']
	];

	function esc(value) {
		return String(value == null ? '' : value)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function optionsHtml(type) {
		return KINDS.map(function (pair) {
			return '<option value="' + pair[0] + '"' + (type === pair[0] ? ' selected' : '') + '>' + pair[1] + '</option>';
		}).join('');
	}

	function render() {
		wrap.innerHTML = '';

		state.forEach(function (field, index) {
			var box = document.createElement('div');
			box.className = 'wcf-field';
			box.setAttribute('data-index', String(index));

			var html =
				'<div class="wcf-row">' +
					'<input type="text" data-field="label" placeholder="Field label" value="' + esc(field.label) + '" />' +
					'<select data-field="type">' + optionsHtml(field.type || 'text') + '</select>' +
					'<input type="number" step="0.01" min="0" data-field="price" value="' + esc(field.price) + '" title="Price" />' +
					'<button type="button" class="wcf-drop" aria-label="Remove">×</button>' +
				'</div>' +
				'<div class="wcf-extra">' +
					'<label>Key (auto)<input type="text" data-field="key" value="' + esc(field.key) + '" placeholder="engraving" /></label>' +
					'<label>Max characters<input type="number" min="1" max="200" data-field="max" value="' + esc(field.max) + '" /></label>' +
					'<label>Help text<input type="text" data-field="help" value="' + esc(field.help) + '" /></label>' +
					'<label>Required<select data-field="required">' +
						'<option value=""' + (field.required ? '' : ' selected') + '>Optional</option>' +
						'<option value="yes"' + (field.required ? ' selected' : '') + '>Required</option>' +
					'</select></label>' +
				'</div>';

			if ('select' === field.type) {
				html += '<label style="display:block;margin-top:8px;font-size:10.5px;text-transform:uppercase;letter-spacing:.05em;color:#6f6860">' +
					'Options (one per line)<textarea rows="3" data-field="options">' + esc(field.options) + '</textarea></label>';
			}

			box.innerHTML = html;
			wrap.appendChild(box);
		});

		sync();
	}

	function sync() {
		jsonInput.value = JSON.stringify(state);
	}

	function indexOf(el) {
		var box = el.closest('.wcf-field');
		if (!box) {
			return -1;
		}
		var index = parseInt(box.getAttribute('data-index'), 10);
		return isNaN(index) ? -1 : index;
	}

	wrap.addEventListener('input', function (event) {
		var name = event.target.getAttribute('data-field');
		if (!name) {
			return;
		}
		var index = indexOf(event.target);
		if (index < 0 || !state[index]) {
			return;
		}
		if ('price' === name || 'max' === name) {
			state[index][name] = parseFloat(event.target.value) || 0;
		} else {
			state[index][name] = event.target.value;
		}
		sync();
	});

	wrap.addEventListener('change', function (event) {
		if ('type' !== event.target.getAttribute('data-field')) {
			return;
		}
		var index = indexOf(event.target);
		if (index < 0 || !state[index]) {
			return;
		}
		state[index].type = event.target.value;
		render();
	});

	wrap.addEventListener('click', function (event) {
		if (!event.target.closest('.wcf-drop')) {
			return;
		}
		var index = indexOf(event.target);
		if (index < 0) {
			return;
		}
		if (state.length <= 1) {
			window.alert('Keep at least one field, or disable the customizer entirely.');
			return;
		}
		state.splice(index, 1);
		render();
	});

	if (addButton) {
		addButton.addEventListener('click', function () {
			if (state.length >= 10) {
				window.alert('Ten fields is the practical limit on a product page.');
				return;
			}
			state.push({ key: '', label: '', type: 'text', max: 18, price: 0, required: '', help: '', options: '' });
			render();
			var labels = wrap.querySelectorAll('[data-field="label"]');
			if (labels.length) {
				labels[labels.length - 1].focus();
			}
		});
	}

	form.addEventListener('submit', sync);
	render();
})();
