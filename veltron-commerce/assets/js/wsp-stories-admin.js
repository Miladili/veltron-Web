/**
 * Story set editor — media picker + repeatable slide rows.
 *
 * @package WSP_Elementor_Product
 */
(function ($) {
	'use strict';

	$(function () {
		var wrap = $('#wsp-slides');
		if (!wrap.length) {
			return;
		}

		var index = parseInt(wrap.attr('data-next-index'), 10) || 0;

		wrap.on('click', '.wsp-slide-image-pick', function (event) {
			event.preventDefault();
			var slide = $(this).closest('.wsp-slide');
			var frame = wp.media({
				title: 'Choose story image',
				button: { text: 'Use this image' },
				multiple: false,
				library: { type: 'image' }
			});
			frame.on('select', function () {
				var attachment = frame.state().get('selection').first().toJSON();
				var url = attachment.sizes && attachment.sizes.large ? attachment.sizes.large.url : attachment.url;
				slide.find('.wsp-slide-image-input').val(url);
				slide.find('.wsp-slide-preview').attr('src', url).removeAttr('hidden');
			});
			frame.open();
		});

		wrap.on('click', '.wsp-slide-image-clear', function (event) {
			event.preventDefault();
			var slide = $(this).closest('.wsp-slide');
			slide.find('.wsp-slide-image-input').val('');
			slide.find('.wsp-slide-preview').attr('src', '').attr('hidden', 'hidden');
		});

		wrap.on('click', '.wsp-slide-remove', function (event) {
			event.preventDefault();
			var rows = wrap.find('.wsp-slide');
			if (rows.length <= 1) {
				window.alert('A story set needs at least one slide.');
				return;
			}
			$(this).closest('.wsp-slide').remove();
		});

		$('#wsp-slide-add').on('click', function (event) {
			event.preventDefault();
			var template = $('#wsp-slide-template').html();
			if (!template) {
				return;
			}
			var html = template.split('__i__').join(String(index));
			index += 1;
			var node = $(html);
			wrap.append(node);
			node.find('input[type="text"], select').first().trigger('focus');
		});
	});
})(window.jQuery);
