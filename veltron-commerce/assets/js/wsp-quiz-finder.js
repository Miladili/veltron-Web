/**
 * Product finder quiz — front-end engine.
 *
 * @package WSP_Elementor_Product
 */
(function () {
	'use strict';

	var root = document.querySelector('.wsp-quiz');
	if (!root) {
		return;
	}

	var cfg = {};
	try {
		cfg = JSON.parse(root.getAttribute('data-wsp-quiz') || '{}') || {};
	} catch (err) {
		return;
	}

	var dataEl = root.querySelector('.wsp-quiz-data');
	var data = {};
	try {
		data = JSON.parse(dataEl ? dataEl.textContent : '{}') || {};
	} catch (err) {
		data = {};
	}

	var questions = Array.isArray(data.questions) ? data.questions : [];
	if (!questions.length) {
		return;
	}

	var strings = cfg.strings || {};
	var intro = root.querySelector('.wsp-quiz-intro');
	var body = root.querySelector('.wsp-quiz-body');
	var results = root.querySelector('.wsp-quiz-results');
	var bar = root.querySelector('.wsp-quiz-progress i');
	var stepEl = root.querySelector('.wsp-quiz-step');
	var countEl = root.querySelector('.wsp-quiz-count');
	var questionEl = root.querySelector('.wsp-quiz-question');
	var optionsEl = root.querySelector('.wsp-quiz-options');
	var leadEl = root.querySelector('.wsp-quiz-lead');
	var emailEl = root.querySelector('.wsp-quiz-lead input');
	var backBtn = root.querySelector('.wsp-quiz-back');
	var nextBtn = root.querySelector('.wsp-quiz-next');
	var cardsEl = root.querySelector('.wsp-quiz-cards');
	var titleEl = root.querySelector('.wsp-quiz-results-title');
	var addAllBtn = root.querySelector('.wsp-quiz-addall');
	var againBtn = root.querySelector('.wsp-quiz-again');

	var answers = [];
	var current = 0;
	var loading = false;

	function esc(value) {
		return String(value == null ? '' : value)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function render() {
		var question = questions[current];
		if (!question) {
			return;
		}

		stepEl.textContent = (strings.step || 'Question') + ' ' + (current + 1);
		countEl.textContent = (current + 1) + ' ' + (strings.of || 'of') + ' ' + questions.length;
		questionEl.textContent = question.q || '';
		bar.style.width = ((current + 1) / questions.length) * 100 + '%';

		optionsEl.innerHTML = '';
		(question.options || []).forEach(function (label, index) {
			var button = document.createElement('button');
			button.type = 'button';
			button.className = 'wsp-quiz-option' + (answers[current] === index ? ' is-on' : '');
			button.setAttribute('role', 'radio');
			button.setAttribute('aria-checked', answers[current] === index ? 'true' : 'false');
			button.innerHTML = '<span class="wsp-quiz-dot"></span><span>' + esc(label) + '</span>';
			button.addEventListener('click', function () {
				answers[current] = index;
				Array.prototype.forEach.call(optionsEl.children, function (child, i) {
					child.classList.toggle('is-on', i === index);
					child.setAttribute('aria-checked', i === index ? 'true' : 'false');
				});
			});
			optionsEl.appendChild(button);
		});

		var last = current === questions.length - 1;
		nextBtn.textContent = last ? (strings.seeResults || 'Show my matches') : (strings.next || 'Next');
		backBtn.style.visibility = current === 0 ? 'hidden' : 'visible';
		leadEl.hidden = !(last && cfg.lead);
	}

	function start() {
		intro.hidden = true;
		body.hidden = false;
		results.hidden = true;
		render();
	}

	function step(direction) {
		if (direction > 0 && answers[current] === undefined) {
			window.alert(strings.required || 'Pick an option to continue.');
			return;
		}
		var next = current + direction;
		if (next < 0) {
			return;
		}
		if (next >= questions.length) {
			submit();
			return;
		}
		current = next;
		render();
	}

	function submit() {
		if (loading) {
			return;
		}
		loading = true;
		nextBtn.disabled = true;
		nextBtn.textContent = strings.adding || '…';

		var payload = new window.URLSearchParams();
		payload.append('action', cfg.action);
		payload.append('nonce', cfg.nonce);
		payload.append('quiz', cfg.quiz);
		answers.forEach(function (answer, index) {
			payload.append('answers[' + index + ']', String(answer === undefined ? 0 : answer));
		});
		if (cfg.lead && emailEl && emailEl.value) {
			payload.append('email', emailEl.value);
		}

		window.fetch(cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: payload.toString()
		})
			.then(function (response) {
				return response.json();
			})
			.then(function (response) {
				loading = false;
				nextBtn.disabled = false;
				if (!response || !response.success) {
					window.alert(strings.error || 'Something went wrong.');
					nextBtn.textContent = strings.seeResults || 'Show my matches';
					return;
				}
				showResults(response.data);
			})
			.catch(function () {
				loading = false;
				nextBtn.disabled = false;
				nextBtn.textContent = strings.seeResults || 'Show my matches';
				window.alert(strings.error || 'Something went wrong.');
			});
	}

	function showResults(payload) {
		body.hidden = true;
		results.hidden = false;
		titleEl.textContent = payload.title || '';
		cardsEl.innerHTML = '';

		(payload.cards || []).forEach(function (card) {
			var article = document.createElement('article');
			article.className = 'wsp-quiz-card';
			article.innerHTML =
				'<a class="wsp-quiz-card-img" href="' + esc(card.url) + '"><img src="' + esc(card.image) + '" alt="' + esc(card.title) + '" loading="lazy" /></a>' +
				'<div class="wsp-quiz-card-body">' +
					'<a class="wsp-quiz-card-title" href="' + esc(card.url) + '">' + esc(card.title) + '</a>' +
					'<span class="wsp-quiz-card-price">' + (card.price_html || '') + '</span>' +
					'<button type="button" class="wsp-quiz-add" data-id="' + esc(card.id) + '"' + (card.addable ? '' : ' disabled') + '>' +
						(card.addable ? esc(strings.add || 'Add to cart') : esc(strings.view || 'View')) +
					'</button>' +
				'</div>';
			cardsEl.appendChild(article);
		});

		if (cardsEl.querySelectorAll('.wsp-quiz-add:not([disabled])').length === 0 && addAllBtn) {
			addAllBtn.hidden = true;
		}
		setTimeout(function () {
			results.scrollIntoView({ behavior: 'smooth', block: 'center' });
		}, 60);
	}

	function addToCart(ids, button) {
		var payload = new window.URLSearchParams();
		payload.append('action', 'wsp_quiz_add');
		payload.append('nonce', cfg.nonce);
		ids.forEach(function (id) {
			payload.append('products[]', String(id));
		});

		var original = button.textContent;
		button.disabled = true;
		button.textContent = strings.adding || 'Adding…';

		window.fetch(cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: payload.toString()
		})
			.then(function (response) { return response.json(); })
			.then(function (response) {
				if (response && response.success) {
					button.textContent = strings.added || 'Added';
					button.classList.add('is-done');
					if (window.jQuery) {
						window.jQuery(document.body).trigger('wc_fragment_refresh');
					}
				} else {
					button.disabled = false;
					button.textContent = original;
				}
			})
			.catch(function () {
				button.disabled = false;
				button.textContent = original;
			});
	}

	/* ----------------------------------------------------------------- events */

	var startBtn = root.querySelector('.wsp-quiz-start');
	if (startBtn) {
		startBtn.addEventListener('click', start);
	}
	nextBtn.addEventListener('click', function () {
		step(1);
	});
	backBtn.addEventListener('click', function () {
		step(-1);
	});
	if (againBtn) {
		againBtn.addEventListener('click', function () {
			answers = [];
			current = 0;
			cardsEl.innerHTML = '';
			results.hidden = true;
			intro.hidden = false;
			if (addAllBtn) {
				addAllBtn.hidden = false;
				addAllBtn.disabled = false;
				addAllBtn.textContent = strings.cta || strings.addAll || 'Add the shortlist';
			}
		});
	}
	if (addAllBtn) {
		addAllBtn.addEventListener('click', function () {
			var ids = Array.prototype.map.call(cardsEl.querySelectorAll('.wsp-quiz-add[data-id]:not([disabled])'), function (button) {
				return button.getAttribute('data-id');
			});
			if (ids.length) {
				addToCart(ids, addAllBtn);
			}
		});
	}
	cardsEl.addEventListener('click', function (event) {
		var button = event.target.closest('.wsp-quiz-add');
		if (!button || button.disabled) {
			return;
		}
		addToCart([button.getAttribute('data-id')], button);
	});

	// Keyboard: Enter advances, digits pick an option.
	body.addEventListener('keydown', function (event) {
		if (event.key === 'Enter') {
			event.preventDefault();
			step(1);
		}
	});
})();
