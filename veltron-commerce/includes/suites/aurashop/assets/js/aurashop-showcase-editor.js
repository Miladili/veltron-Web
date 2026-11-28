/* Veltron Commerce Elementor product autocomplete control. */
(function () {
	'use strict';

	function registerControl() {
		if (!window.elementor || !window.elementor.modules || !window.elementor.modules.controls || !window.jQuery) {
			return;
		}
		var $ = window.jQuery;
		var BaseData = elementor.modules.controls.BaseData;
		var ProductSelect = BaseData.extend({
			onReady: function () {
				if (BaseData.prototype.onReady) { BaseData.prototype.onReady.apply(this, arguments); }
				var self = this;
				var $select = this.$('select.aurashop-product-select');
				if (!$select.length || !$.fn.select2 || !window.AuraShopShowcaseEditor) {
					return;
				}
				var config = window.AuraShopShowcaseEditor;
				var selected = this.getControlValue() || [];
				if (typeof selected === 'string') {
					selected = selected ? selected.split(',') : [];
				}
				selected = $.map(selected, function (id) { return String(id); });

				$select.select2({
					width: '100%',
					multiple: true,
					closeOnSelect: false,
					allowClear: true,
					placeholder: config.placeholder || 'Search products…',
					minimumInputLength: 0,
					ajax: {
						url: config.ajaxUrl,
						dataType: 'json',
						delay: 250,
						data: function (params) {
							return {
								action: config.action,
								nonce: config.nonce,
								s: params.term || '',
								page: params.page || 1
							};
						},
						processResults: function (data) {
							return {
								results: data && data.results ? data.results : [],
								pagination: { more: !!(data && data.pagination && data.pagination.more) }
							};
						},
						cache: true
					}
				});

				$select.on('change.aurashop', function () {
					self.setValue($select.val() || []);
				});

				if (selected.length) {
					$.ajax({
						url: config.ajaxUrl,
						dataType: 'json',
						data: { action: config.action, nonce: config.nonce, ids: selected }
					}).done(function (data) {
						var byId = {};
						if (data && data.results) {
							$.each(data.results, function (_, item) { byId[String(item.id)] = item; });
						}
						$.each(selected, function (_, id) {
							var item = byId[id] || { id: id, text: '#' + id };
							var option = new Option(item.text, item.id, true, true);
							$select.append(option);
						});
						$select.val(selected).trigger('change.select2');
					});
				}
			},
			onBeforeDestroy: function () {
				var $select = this.$('select.aurashop-product-select');
				if ($select.length && $.fn.select2 && $select.hasClass('select2-hidden-accessible')) {
					$select.select2('destroy');
				}
				if (BaseData.prototype.onBeforeDestroy) { BaseData.prototype.onBeforeDestroy.apply(this, arguments); }
			}
		});
		elementor.addControlView('aurashop_product_select', ProductSelect);
	}

	if (window.elementor && window.elementor.modules) {
		registerControl();
	} else if (window.jQuery) {
		window.jQuery(window).on('elementor:init', registerControl);
	}
})();
