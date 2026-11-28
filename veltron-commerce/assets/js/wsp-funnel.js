/**
 * Funnel analytics — daily orders chart (pure CSS bars, no library).
 *
 * @package WSP_Elementor_Product
 */
(function () {
	'use strict';

	function money(value) {
		var config = window.wcSettings || {};
		var currency = (config.currency && config.currency.symbol) || '€';
		var decimals = (config.currency && typeof config.currency.minorUnit === 'number') ? config.currency.minorUnit : 2;
		return currency + Number(value).toFixed(decimals).replace('.', ',');
	}

	function build() {
		var host = document.getElementById('wsp-fn-chart');
		var data = (window.WSPFunnel && window.WSPFunnel.daily) || [];
		if (!host) {
			return;
		}
		if (!data.length) {
			host.innerHTML = '<span class="wsp-suite-hint">No orders in this window yet.</span>';
			return;
		}

		var labels = (window.WSPFunnel && window.WSPFunnel.labels) || {};
		var max = 1;
		data.forEach(function (day) {
			max = Math.max(max, Number(day.orders) || 0);
		});

		var html = '';
		data.forEach(function (day) {
			var orders = Number(day.orders) || 0;
			var height = orders > 0 ? Math.max(6, (orders / max) * 100) : 2;
			var tip = day.label + ' — ' + orders + ' ' + (labels.orders || 'orders').toLowerCase() +
				(orders > 0 ? ' · ' + money(day.revenue) : '');
			html += '<div class="wsp-fn-col' + (orders ? '' : ' is-empty') + '" style="height:' + height + '%" role="img" aria-label="' + tip.replace(/"/g, '') + '">' +
				'<span class="wsp-fn-tip">' + tip + '</span></div>';
		});
		host.innerHTML = html;

		if (data.length > 1) {
			var axis = document.createElement('div');
			axis.className = 'wsp-fn-axis';
			axis.innerHTML = '<span>' + data[0].label + '</span><span>' + data[Math.floor(data.length / 2)].label + '</span><span>' + data[data.length - 1].label + '</span>';
			host.parentNode.appendChild(axis);
		}
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', build);
	} else {
		build();
	}
})();
