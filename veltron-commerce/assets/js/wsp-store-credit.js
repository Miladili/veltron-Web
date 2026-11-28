/**
 * Store credit — checkout toggle.
 *
 * Ticking "use store credit" flips the session flag and asks WooCommerce to
 * refresh totals so the fee appears without a page reload.
 *
 * @package WSP_Elementor_Product
 */
(function ($) {
	'use strict';

	if (!window.WSPCredit) {
		return;
	}

	$(document.body).on('change', '#wsp-credit-use', function () {
		var toggle = this;
		var on = !!toggle.checked;
		toggle.disabled = true;

		$.ajax({
			url: window.WSPCredit.ajaxUrl,
			method: 'POST',
			dataType: 'json',
			data: {
				action: window.WSPCredit.action,
				nonce: window.WSPCredit.nonce,
				on: on ? 1 : 0
			}
		}).always(function () {
			toggle.disabled = false;
			// Recalculate totals without a hard reload.
			$(document.body).trigger('update_checkout');
			if (window.wc_cart_fragments_params) {
				$(document.body).trigger('wc_fragment_refresh');
			}
		});
	});

	// WooCommerce re-renders the totals block after recalculation; keep the
	// toggle in sync with the session state.
	$(document.body).on('updated_cart_totals updated_checkout', function () {
		var row = $('#wsp-credit-use');
		if (row.length) {
			row.prop('disabled', false);
		}
	});
})(window.jQuery);
