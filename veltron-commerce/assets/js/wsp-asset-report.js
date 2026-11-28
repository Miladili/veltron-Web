/**
 * Asset optimizer — measured page report.
 *
 * @package WSP_Elementor_Product
 */
(function () {
	'use strict';

	function kb(bytes) {
		var value = Number(bytes) || 0;
		if (value >= 1048576) {
			return (value / 1048576).toFixed(1) + ' MB';
		}
		return Math.round(value / 1024) + ' KB';
	}

	function row(label, value, tone) {
		return '<div class="wsp-ar-row' + (tone ? ' is-' + tone : '') + '">' +
			'<span>' + label + '</span><strong>' + value + '</strong></div>';
	}

	function render(host, cfg, data) {
		var labels = cfg.labels || {};
		var html = '<div class="wsp-ar-head"><span>' + (cfg.source || 'Report') + '</span><span>' + (data.url || '') + '</span></div>';
		html += row(labels.scripts || 'scripts', data.scripts + ' · ' + data.deferred + ' ' + (labels.deferred || 'deferred'), data.deferred === data.scripts ? 'ok' : '');
		html += row(labels.stylesheets || 'stylesheets', data.styles, '');
		html += row(labels.inlineCss || 'inline CSS', kb(data.inline_css), data.inline_css > 60000 ? 'warn' : 'ok');
		html += row(labels.assets || 'local assets', kb(data.local_bytes), data.local_bytes > 1500000 ? 'warn' : 'ok');
		html += row(labels.html || 'HTML', kb(data.html_bytes), '');
		html += row(labels.images || 'images', data.images + ' · ' + data.lazy_images + ' ' + (labels.lazy || 'lazy'), '');
		if (data.missing_alt > 0) {
			html += row(labels.noAlt || 'without alt text', data.missing_alt, 'warn');
		}
		if (data.external && data.external.length) {
			html += row(labels.external || 'external hosts', data.external.join(', '), '');
		}
		host.innerHTML = html;
	}

	function init() {
		var button = document.getElementById('wsp-asset-scan');
		var host = document.getElementById('wsp-asset-out');
		var input = document.getElementById('wsp-asset-url');
		var cfg = window.WSPAsset || {};
		if (!button || !host || !cfg.ajaxUrl) {
			return;
		}

		button.addEventListener('click', function () {
			var body = new URLSearchParams();
			body.append('action', cfg.action);
			body.append('nonce', cfg.nonce);
			body.append('url', (input && input.value) || cfg.home || '');

			button.disabled = true;
			host.innerHTML = '<p class="wsp-ar-wait">' + (cfg.rest || 'Scanning…') + '</p>';

			window.fetch(cfg.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString()
			}).then(function (response) {
				return response.json();
			}).then(function (payload) {
				if (payload && payload.success && payload.data) {
					render(host, cfg, payload.data);
				} else {
					host.innerHTML = '<p class="wsp-ar-error">' + (cfg.error || 'Failed:') + ' ' +
						((payload && payload.data && payload.data.message) || '') + '</p>';
				}
			}).catch(function (error) {
				host.innerHTML = '<p class="wsp-ar-error">' + (cfg.error || 'Failed:') + ' ' + error.message + '</p>';
			}).then(function () {
				button.disabled = false;
			});
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
