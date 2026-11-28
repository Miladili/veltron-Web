/**
 * Order tracking — validate the lookup form before it leaves the page.
 *
 * @package WSP_Elementor_Product
 */
(function () {
	'use strict';

	function init() {
		var forms = document.querySelectorAll('.wsp-track-form');
		Array.prototype.forEach.call(forms, function (form) {
			form.addEventListener('submit', function (event) {
				var orderInput = form.querySelector('input[name="order"]');
				var emailInput = form.querySelector('input[name="email"]');
				var problems = [];

				if (orderInput) {
					var order = (orderInput.value || '').replace(/[^0-9]/g, '');
					if (!order) {
						problems.push(orderInput);
					} else {
						orderInput.value = order.replace(/^0+/, '');
					}
				}

				if (emailInput && emailInput.required) {
					var email = (emailInput.value || '').trim();
					if (!email || email.indexOf('@') < 1 || email.indexOf('.', email.indexOf('@')) < 0) {
						problems.push(emailInput);
					}
				}

				if (problems.length) {
					event.preventDefault();
					problems[0].focus();
					problems[0].classList.add('is-invalid');
					window.setTimeout(function () {
						problems[0].classList.remove('is-invalid');
					}, 2000);
				}
			});
		});

		// Keep the order number field numeric on mobile keyboards without a pattern attr.
		Array.prototype.forEach.call(document.querySelectorAll('.wsp-track-form input[name="order"]'), function (input) {
			input.setAttribute('inputmode', 'numeric');
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
