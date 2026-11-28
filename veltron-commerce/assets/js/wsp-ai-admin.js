/**
 * Veltron AI Hub + module settings — admin behaviours.
 *
 * Small, dependency-free helpers shared by every AI admin screen:
 *  - provider → model/base autofill,
 *  - show/hide the API key,
 *  - one-click copy for shortcodes,
 *  - mode cards highlight & engine-dependent field hints.
 *
 * @package WSP_Elementor_Product
 */
(function () {
	'use strict';

	function ready(fn) {
		if (document.readyState === 'loading') {
			document.addEventListener('DOMContentLoaded', fn);
		} else {
			fn();
		}
	}

	ready(function () {
		/* ------------------------------------------------- provider autofill */
		var provider = document.querySelector('.wai-provider');
		if (provider) {
			provider.addEventListener('change', function () {
				var option = provider.options[provider.selectedIndex];
				var model = document.querySelector('input[name="wsp_ai[model]"]');
				var base = document.querySelector('input[name="wsp_ai[api_base]"]');
				var list = document.getElementById('wai-models');
				if (model && option.dataset.model) {
					model.value = option.dataset.model;
				}
				if (base && option.dataset.base) {
					base.placeholder = option.dataset.base;
				}
				if (list) {
					list.innerHTML = '';
					// The datalist is rendered server-side for the saved provider;
					// clear it so a stale suggestion never wins.
				}
			});
		}

		/* ---------------------------------------------------- key visibility */
		var toggle = document.querySelector('.wai-toggle-key');
		if (toggle) {
			toggle.addEventListener('click', function () {
				var key = document.querySelector('.wai-key');
				if (!key) {
					return;
				}
				var show = key.type === 'password';
				key.type = show ? 'text' : 'password';
				toggle.textContent = show ? '•••' : toggle.dataset.show || 'Show';
			});
		}

		/* ------------------------------------------------------- copy buttons */
		document.querySelectorAll('.wai-copy-btn').forEach(function (button) {
			button.addEventListener('click', function () {
				var target = button.parentElement.querySelector('.wai-copyable');
				if (!target) {
					return;
				}
				var text = target.getAttribute('data-copy') || target.textContent;
				var done = function () {
					var old = button.textContent;
					button.textContent = '✓';
					setTimeout(function () { button.textContent = old; }, 1400);
				};
				if (navigator.clipboard && navigator.clipboard.writeText) {
					navigator.clipboard.writeText(text).then(done).catch(done);
				} else {
					var area = document.createElement('textarea');
					area.value = text;
					document.body.appendChild(area);
					area.select();
					try { document.execCommand('copy'); } catch (err) { /* ignore */ }
					document.body.removeChild(area);
					done();
				}
			});
		});

		/* -------------------------------------------------------- mode cards */
		document.querySelectorAll('.wai-mode input[type="radio"]').forEach(function (radio) {
			radio.addEventListener('change', function () {
				document.querySelectorAll('.wai-mode').forEach(function (card) {
					card.classList.toggle('is-on', card.contains(radio) && radio.checked);
				});
			});
		});

		/* --------------------------------------------- confirm destructive ops */
		document.querySelectorAll('form[data-confirm]').forEach(function (form) {
			form.addEventListener('submit', function (event) {
				if (!window.confirm(form.getAttribute('data-confirm'))) {
					event.preventDefault();
				}
			});
		});
	});
})();
