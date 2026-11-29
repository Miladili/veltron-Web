/**
 * Veltron AI RFM & Risk Guard — admin dashboard.
 *
 * @package WSP_Elementor_Product
 */
(function () {
	'use strict';

	var root = document.getElementById('wsp-rfm-app');
	if (!root) {
		return;
	}

	var cfg = {};
	try {
		cfg = JSON.parse(root.getAttribute('data-wsp-rfm') || '{}') || {};
	} catch (err) {
		cfg = {};
	}

	var actions = cfg.actions || {};
	var i18n = cfg.i18n || {};
	var state = {
		segment: 'all',
		orderby: 'total_spent',
		search: '',
		page: 0,
		limit: 40,
		booted: false
	};

	function q(sel) {
		return root.querySelector(sel);
	}

	function esc(value) {
		return String(value == null ? '' : value)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#39;');
	}

	function money(value) {
		var n = Number(value || 0);
		try {
			return new Intl.NumberFormat(undefined, { maximumFractionDigits: 0 }).format(n);
		} catch (err) {
			return String(Math.round(n));
		}
	}

	function post(data) {
		var body = new FormData();
		body.append('nonce', cfg.nonce);
		Object.keys(data).forEach(function (key) {
			if (data[key] !== undefined && data[key] !== null) {
				body.append(key, data[key]);
			}
		});
		return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (res) { return res.json(); });
	}

	var toastNode = null;
	var toastTimer = null;
	function toast(message) {
		if (!toastNode) {
			toastNode = document.createElement('div');
			toastNode.className = 'wrfm-toast';
			document.body.appendChild(toastNode);
		}
		toastNode.textContent = message;
		requestAnimationFrame(function () { toastNode.classList.add('is-on'); });
		clearTimeout(toastTimer);
		toastTimer = setTimeout(function () {
			toastNode.classList.remove('is-on');
		}, 3200);
	}

	var cards = [
		{ key: 'vip', label: () => i18n.vip || 'VIP', tone: 'gold' },
		{ key: 'loyal', label: () => i18n.loyal || 'Loyal', tone: 'green' },
		{ key: 'second', label: () => i18n.second || '2nd purchase', tone: 'blue' },
		{ key: 'at_risk', label: () => i18n.at_risk || 'At risk', tone: 'amber' },
		{ key: 'churned', label: () => i18n.churned || 'Churned', tone: 'red' },
		{ key: 'new', label: () => i18n.new || 'New', tone: 'teal' },
		{ key: 'promising', label: () => i18n.promising || 'Promising', tone: 'violet' }
	];

	function renderCards(segments) {
		var box = q('.wrfm-cards');
		if (!box) {
			return;
		}
		segments = segments || {};
		var total = 0;
		Object.keys(segments).forEach(function (key) { total += Number(segments[key] || 0); });

		var html = '';
		cards.forEach(function (card) {
			var count = Number(segments[card.key] || 0);
			html += '<button type="button" class="wrfm-card is-' + card.tone +
				(state.segment === card.key ? ' is-active' : '') +
				'" data-segment="' + card.key + '">' +
				'<span class="wrfm-card-label">' + esc(card.label()) + '</span>' +
				'<strong>' + count + '</strong>' +
				'<span class="wrfm-card-bar"><i style="width:' + (total > 0 ? Math.max(2, Math.round(count / total * 100)) : 0) + '%"></i></span>' +
				'</button>';
		});

		html += '<button type="button" class="wrfm-card is-all' + (state.segment === 'all' ? ' is-active' : '') + '" data-segment="all">' +
			'<span class="wrfm-card-label">All</span><strong>' + Object.keys(segments).reduce(function (sum, key) {
				return sum + Number(segments[key] || 0);
			}, 0) + '</strong><span class="wrfm-card-bar"><i style="width:100%"></i></span></button>';

		box.innerHTML = html;

		Array.prototype.forEach.call(box.querySelectorAll('.wrfm-card'), function (button) {
			button.addEventListener('click', function () {
				state.segment = button.getAttribute('data-segment');
				state.page = 0;
				load();
			});
		});
	}

	function riskBar(value, tone) {
		var v = Math.max(0, Math.min(100, Number(value || 0)));
		return '<span class="wrfm-risk is-' + tone + '"><i style="width:' + v + '%"></i></span><em>' + v + '%</em>';
	}

	function renderRows(data) {
		var body = q('.wrfm-table tbody');
		if (!body) {
			return;
		}
		if (!data.items || !data.items.length) {
			body.innerHTML = '<tr><td colspan="7" class="wrfm-empty">' + esc(i18n.empty || 'No customers scored yet.') + '</td></tr>';
			return;
		}
		var html = '';
		data.items.forEach(function (row) {
			var seg = row.segment;
			html += '<tr data-id="' + Number(row.id) + '">' +
				'<td>' +
					'<strong>' + esc(row.name || row.email || '—') + '</strong>' +
					'<span class="wrfm-sub">' + esc(row.email || '') + '</span>' +
				'</td>' +
				'<td><span class="wrfm-rfm" title="R' + row.scores[0] + ' F' + row.scores[1] + ' M' + row.scores[2] + '">' +
					'<i>' + esc(String(seg).replace('_', ' ')) + '</i>' + Number(row.rfm) + '</span></td>' +
				'<td>' + Number(row.orders) + '</td>' +
				'<td>' + money(row.spent) + '</td>' +
				'<td>' + Number(row.recency) + 'd</td>' +
				'<td>' +
					'<div class="wrfm-risk-row"><span>churn</span>' + riskBar(row.churn, row.churn > 60 ? 'red' : 'amber') + '</div>' +
					'<div class="wrfm-risk-row"><span>COD</span>' + riskBar(row.cod_risk, row.cod_risk > 40 ? 'red' : 'green') + '</div>' +
				'</td>' +
				'<td><button type="button" class="button button-small wrfm-winback"' +
					(row.winback_at ? ' disabled title="' + esc(row.winback_at) + '"' : '') +
					'>Win-back</button></td>' +
				'</tr>';
		});
		body.innerHTML = html;

		Array.prototype.forEach.call(body.querySelectorAll('.wrfm-winback'), function (button) {
			button.addEventListener('click', function () {
				var tr = button.closest('tr');
				var id = tr ? parseInt(tr.getAttribute('data-id'), 10) : 0;
				if (!id || !window.confirm(i18n.confirmWinback || 'Send a win-back coupon?')) {
					return;
				}
				button.disabled = true;
				post({ action: actions.winback, id: id }).then(function (res) {
					if (res && res.success) {
						button.textContent = '✓';
						toast((res.data && res.data.message) || i18n.winbackOk || 'Sent.');
					} else {
						button.disabled = false;
						toast((res && res.data && res.data.message) || 'Failed.');
					}
				});
			});
		});
	}

	function load() {
		post({
			action: actions.list,
			segment: state.segment,
			page: state.page,
			limit: state.limit,
			orderby: state.orderby,
			search: state.search
		}).then(function (res) {
			if (!res || !res.success) {
				return;
			}
			var data = res.data || {};
			renderCards(data.segments || {});
			renderRows(data);
		});
	}

	function refresh() {
		var button = q('.wrfm-refresh');
		if (button) {
			button.disabled = true;
			button.dataset.label = button.textContent;
			button.textContent = i18n.refreshing || 'Scoring…';
		}
		post({ action: actions.refresh }).then(function (res) {
			if (button) {
				button.disabled = false;
				button.textContent = button.dataset.label || 'Re-score now';
			}
			if (res && res.success) {
				var segments = (res.data && res.data.segments) || {};
				renderCards(segments);
				load();
				toast('RFM scores updated.');
			}
		}).catch(function () {
			if (button) {
				button.disabled = false;
			}
		});
	}

	function saveConfig() {
		var config = {};
		Array.prototype.forEach.call(root.querySelectorAll('.wrfm-cfg'), function (input) {
			var key = input.getAttribute('data-key');
			if (!key) {
				return;
			}
			config[key] = input.type === 'checkbox' ? (input.checked ? 'yes' : 'no') : input.value;
		});
		// Every panel has its own Save. Binding only the first left the second
		// one looking dead: it submitted, but nothing disabled, nothing toasted
		// its own press, and on a slow save the operator clicked it again.
		var buttons = root.querySelectorAll('.wrfm-save');
		Array.prototype.forEach.call(buttons, function (b) {
			b.disabled = true;
		});
		post({ action: actions.save, config: JSON.stringify(config) }).then(function (res) {
			Array.prototype.forEach.call(buttons, function (b) {
				b.disabled = false;
			});
			if (res && res.success) {
				toast('Saved.');
			}
		});
	}

	function bind() {
		var refreshBtn = q('.wrfm-refresh');
		if (refreshBtn) {
			refreshBtn.addEventListener('click', refresh);
		}

		// Bind every Save button, not just the first. With one automation panel
		// that was invisible; adding the digest panel made its Save button inert.
		Array.prototype.forEach.call(root.querySelectorAll('.wrfm-save'), function (btn) {
			btn.addEventListener('click', saveConfig);
		});

		var orderby = q('.wrfm-orderby');
		if (orderby) {
			orderby.addEventListener('change', function () {
				state.orderby = orderby.value;
				state.page = 0;
				load();
			});
		}

		var search = q('.wrfm-search');
		if (search) {
			var timer = null;
			search.addEventListener('input', function () {
				clearTimeout(timer);
				timer = setTimeout(function () {
					state.search = search.value.trim();
					state.page = 0;
					load();
				}, 320);
			});
		}
	}

	bind();
	load();
})();
