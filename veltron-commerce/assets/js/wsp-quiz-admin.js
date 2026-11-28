/**
 * Quiz builder — repeatable questions with scored options.
 *
 * @package WSP_Elementor_Product
 */
(function () {
	'use strict';

	var wrap = document.getElementById('wsp-quiz-questions');
	var jsonInput = document.getElementById('wsp-quiz-questions-json');
	var addQuestion = document.getElementById('wsp-quiz-add-question');
	var form = document.getElementById('wsp-quiz-form');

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
		state = [{ q: '', options: [{ label: '', weights: {} }, { label: '', weights: {} }] }];
	}

	function esc(value) {
		return String(value == null ? '' : value)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function weightsOf(option) {
		return option && option.weights ? option.weights : {};
	}

	function render() {
		wrap.innerHTML = '';

		state.forEach(function (question, qi) {
			var box = document.createElement('div');
			box.className = 'wq-q';

			var optionsHtml = '';
			(question.options || []).forEach(function (option, oi) {
				var weights = weightsOf(option);
				optionsHtml +=
					'<div class="wq-opt" data-q="' + qi + '" data-o="' + oi + '">' +
						'<input type="text" class="wq-opt-label" placeholder="Answer label" value="' + esc(option.label) + '" data-q="' + qi + '" data-o="' + oi + '" data-field="label" />' +
						'<div class="wq-weights">' +
							'<label>tag <input type="text" data-q="' + qi + '" data-o="' + oi + '" data-field="tag" value="' + esc(weights.tag || '') + '" placeholder="everyday" /></label>' +
							'<label>term <input type="text" data-q="' + qi + '" data-o="' + oi + '" data-field="term" value="' + esc(weights.term || '') + '" placeholder="gold" /></label>' +
							'<label>min € <input type="number" data-q="' + qi + '" data-o="' + oi + '" data-field="price_min" value="' + esc(weights.price_min || '') + '" /></label>' +
							'<label>max € <input type="number" data-q="' + qi + '" data-o="' + oi + '" data-field="price_max" value="' + esc(weights.price_max || '') + '" /></label>' +
							'<label>min ★ <input type="number" step="0.1" data-q="' + qi + '" data-o="' + oi + '" data-field="rating_min" value="' + esc(weights.rating_min || '') + '" /></label>' +
						'</div>' +
						'<button type="button" class="wq-drop" data-q="' + qi + '" data-o="' + oi + '" aria-label="Remove option">×</button>' +
					'</div>';
			});

			box.innerHTML =
				'<div class="wq-q-head">' +
					'<input type="text" class="wq-q-text" placeholder="Question ' + (qi + 1) + '" value="' + esc(question.q) + '" data-q="' + qi + '" data-field="q" />' +
					'<button type="button" class="wq-drop-q" data-q="' + qi + '" aria-label="Remove question">Remove</button>' +
				'</div>' +
				'<div class="wq-opts">' + optionsHtml + '</div>' +
				'<button type="button" class="wq-add-opt" data-q="' + qi + '">+ Answer</button>';
			wrap.appendChild(box);
		});
	}

	function sync() {
		jsonInput.value = JSON.stringify(state);
		return jsonInput.value;
	}

	wrap.addEventListener('input', function (event) {
		var el = event.target;
		var qi = parseInt(el.getAttribute('data-q'), 10);
		var oi = parseInt(el.getAttribute('data-o'), 10);
		var field = el.getAttribute('data-field');
		if (isNaN(qi) || !state[qi]) {
			return;
		}
		if (isNaN(oi)) {
			if (field === 'q') {
				state[qi].q = el.value;
			}
			return;
		}
		if (!state[qi].options[oi]) {
			state[qi].options[oi] = { label: '', weights: {} };
		}
		var option = state[qi].options[oi];
		if (field === 'label') {
			option.label = el.value;
			return;
		}
		if (!option.weights) {
			option.weights = {};
		}
		if (el.value === '') {
			delete option.weights[field];
			return;
		}
		option.weights[field] = el.type === 'number' ? parseFloat(el.value) : el.value;
		sync();
	});

	wrap.addEventListener('click', function (event) {
		var addOpt = event.target.closest('.wq-add-opt');
		if (addOpt) {
			state[parseInt(addOpt.getAttribute('data-q'), 10)].options.push({ label: '', weights: {} });
			render();
			sync();
			return;
		}
		var dropOpt = event.target.closest('.wq-drop');
		if (dropOpt) {
			var qi = parseInt(dropOpt.getAttribute('data-q'), 10);
			var oi = parseInt(dropOpt.getAttribute('data-o'), 10);
			if (state[qi].options.length > 2) {
				state[qi].options.splice(oi, 1);
				render();
				sync();
			} else {
				window.alert('A question needs at least two answers.');
			}
			return;
		}
		var dropQ = event.target.closest('.wq-drop-q');
		if (dropQ) {
			var index = parseInt(dropQ.getAttribute('data-q'), 10);
			if (state.length > 1) {
				state.splice(index, 1);
				render();
				sync();
			} else {
				window.alert('A quiz needs at least one question.');
			}
		}
	});

	if (addQuestion) {
		addQuestion.addEventListener('click', function () {
			state.push({ q: '', options: [{ label: '', weights: {} }, { label: '', weights: {} }] });
			render();
			sync();
			var inputs = wrap.querySelectorAll('.wq-q-text');
			if (inputs.length) {
				inputs[inputs.length - 1].focus();
			}
		});
	}

	form.addEventListener('submit', function () {
		sync();
	});

	render();
	sync();
})();
