/**
 * SEO & feeds — copy feed URL to clipboard.
 *
 * @package WSP_Elementor_Product
 */
(function () {
	'use strict';

	function init() {
		var buttons = document.querySelectorAll('[data-copy]');
		Array.prototype.forEach.call(buttons, function (button) {
			button.addEventListener('click', function () {
				var value = button.getAttribute('data-copy') || '';
				if (!navigator.clipboard || !value) {
					return;
				}
				navigator.clipboard.writeText(value).then(function () {
					var label = button.getAttribute('data-label') || button.textContent;
					button.setAttribute('data-label', label);
					button.textContent = '✓';
					window.setTimeout(function () {
						button.textContent = label;
					}, 1400);
				});
			});
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
