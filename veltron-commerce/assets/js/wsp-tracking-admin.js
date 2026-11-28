/**
 * Order edit — add parcel rows.
 *
 * @package WSP_Elementor_Product
 */
(function ($) {
	'use strict';

	$(function () {
		var wrap = $('#wsp-trk-rows');
		if (!wrap.length) {
			return;
		}

		var index = wrap.find('.wsp-trk-row').length;

		$('#wsp-trk-add').on('click', function (event) {
			event.preventDefault();
			if (index >= 6) {
				window.alert('Six parcels per order is the practical limit.');
				return;
			}
			var carriers = wrap.find('select').first().html();
			var row = $('<p class="wsp-trk-row">' +
				'<select name="wsp_shipment[' + index + '][carrier]">' + carriers + '</select>' +
				'<input type="text" name="wsp_shipment[' + index + '][number]" value="" placeholder="Tracking number or URL" />' +
			'</p>');
			index += 1;
			wrap.append(row);
			row.find('input').trigger('focus');
		});
	});
})(window.jQuery);
