/**
 * Veltron AI Live Chat Desk — admin controller.
 *
 * Genuinely real-time (2–15 s polling with cursor diffs, no full refresh):
 *  - conversation list with unread pills, filters and search,
 *  - thread view that only appends new messages,
 *  - sound + desktop notification when a customer writes,
 *  - product picker with live search and attachments,
 *  - AI co-pilot draft that lands in the composer for the agent to edit,
 *  - visitor context panel with orders, lifetime value and RFM segment,
 *  - close / reopen conversations.
 *
 * @package WSP_Elementor_Product
 */
(function () {
	'use strict';

	var root = document.getElementById('wsp-ai-chat-app');
	if (!root || root.__wspChat) {
		return;
	}
	root.__wspChat = true;

	var cfg = {};
	try {
		cfg = JSON.parse(root.getAttribute('data-wsp-chat') || '{}') || {};
	} catch (err) {
		cfg = {};
	}

	var actions = cfg.actions || {};
	var strings = cfg.strings || {};
	var ajaxUrl = cfg.ajaxUrl;

	var state = {
		sessions: [],
		active: 0,
		cursor: 0,
		status: 'open',
		search: '',
		lastUnread: cfg.unreadTotal || 0,
		attached: [],
		pickerItems: [],
		sending: false,
		timer: null,
		audioCtx: null,
		notified: {}
	};

	/* ------------------------------------------------------------------ utils */

	function esc(value) {
		return String(value == null ? '' : value)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#39;');
	}

	function q(selector, scope) {
		return (scope || root).querySelector(selector);
	}

	function post(data) {
		var body = new FormData();
		body.append('nonce', cfg.nonce);
		Object.keys(data).forEach(function (key) {
			var value = data[key];
			if (Array.isArray(value)) {
				value.forEach(function (item) {
					body.append(key + '[]', item);
				});
			} else if (value !== undefined && value !== null) {
				body.append(key, value);
			}
		});
		return fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (res) {
				return res.json().catch(function () {
					return { success: false, data: {} };
				});
			});
	}

	function initials(name) {
		var parts = String(name || '?').trim().split(/\s+/);
		return (parts[0] || '?').charAt(0) + (parts.length > 1 ? (parts[1] || '').charAt(0) : '');
	}

	function flagFor(lang) {
		var map = {
			en: '🇬🇧', de: '🇩🇪', fr: '🇫🇷', fa: '🇮🇷', ar: '🇸🇦', nl: '🇳🇱',
			es: '🇪🇸', it: '🇮🇹', tr: '🇹🇷', ru: '🇷🇺', pt: '🇵🇹', sv: '🇸🇪'
		};
		return map[String(lang || '').slice(0, 2).toLowerCase()] || '🌐';
	}

	function segmentLabel(segment) {
		var map = {
			vip: 'VIP', loyal: 'Loyal', second: '2nd purchase', new: 'New',
			promising: 'Promising', at_risk: 'At risk', churned: 'Churned'
		};
		return map[segment] || '';
	}

	function notify(message) {
		if (!('Notification' in window)) {
			return;
		}
		if (Notification.permission === 'granted') {
			try {
				new Notification(message);
			} catch (err) { /* ignore */ }
		} else if (Notification.permission === 'default') {
			Notification.requestPermission();
		}
	}

	function blip() {
		if (!cfg.sound) {
			return;
		}
		try {
			var Ctx = window.AudioContext || window.webkitAudioContext;
			if (!state.audioCtx) {
				state.audioCtx = new Ctx();
			}
			var ctx = state.audioCtx;
			var now = ctx.currentTime;
			// Two-tone alert: pleasant, not jarring, works when the tab is idle.
			[880, 1174].forEach(function (freq, index) {
				var osc = ctx.createOscillator();
				var gain = ctx.createGain();
				osc.type = 'sine';
				osc.frequency.setValueAtTime(freq, now + index * 0.14);
				gain.gain.setValueAtTime(0.0001, now + index * 0.14);
				gain.gain.exponentialRampToValueAtTime(0.07, now + index * 0.14 + 0.02);
				gain.gain.exponentialRampToValueAtTime(0.0001, now + index * 0.14 + 0.18);
				osc.connect(gain);
				gain.connect(ctx.destination);
				osc.start(now + index * 0.14);
				osc.stop(now + index * 0.14 + 0.2);
			});
		} catch (err) { /* audio unavailable */ }
	}

	var toastNode = null;
	var toastTimer = null;
	function toast(message, actionLabel, action) {
		if (!toastNode) {
			toastNode = document.createElement('div');
			toastNode.className = 'wac-toast';
			document.body.appendChild(toastNode);
		}
		toastNode.innerHTML = '';
		var text = document.createElement('span');
		text.textContent = message;
		toastNode.appendChild(text);
		if (actionLabel && typeof action === 'function') {
			var button = document.createElement('button');
			button.type = 'button';
			button.textContent = actionLabel;
			button.addEventListener('click', action);
			toastNode.appendChild(button);
		}
		requestAnimationFrame(function () {
			toastNode.classList.add('is-on');
		});
		clearTimeout(toastTimer);
		toastTimer = setTimeout(function () {
			toastNode.classList.remove('is-on');
		}, 5200);
	}

	/* ---------------------------------------------------------------- sidebar */

	function renderSessions() {
		var list = q('.wac-list');
		var counts = q('.wac-counts');
		if (counts) {
			var unread = state.sessions.reduce(function (sum, s) { return sum + (s.unread || 0); }, 0);
			counts.textContent = state.sessions.length + (unread ? ' · ' + unread + ' ' + (strings.unread || 'unread') : '');
		}
		if (!list) {
			return;
		}
		if (!state.sessions.length) {
			list.innerHTML = '<div class="wac-list-empty">' + esc(strings.empty || 'No conversations yet.') + '</div>';
			return;
		}
		var html = '';
		state.sessions.forEach(function (s) {
			html += '<button type="button" class="wac-row' +
				(s.id === state.active ? ' is-active' : '') +
				(s.unread > 0 ? ' has-unread' : '') +
				'" data-id="' + Number(s.id) + '">' +
				'<span class="wac-avatar" style="background:' + avatarColor(s.name) + '">' + esc(initials(s.name)) + '</span>' +
				'<span class="wac-row-body">' +
					'<span class="wac-row-name">' + esc(s.name) + ' <em class="wac-flag">' + flagFor(s.lang) + '</em></span>' +
					'<span class="wac-row-last">' + esc(s.last || '') + '</span>' +
				'</span>' +
				'<span class="wac-row-time">' + esc(s.ago || '') + '</span>' +
				(s.unread > 0 ? '<span class="wac-unread">' + Number(s.unread) + '</span>' : '') +
				'</button>';
		});
		list.innerHTML = html;

		Array.prototype.forEach.call(list.querySelectorAll('.wac-row'), function (row) {
			row.addEventListener('click', function () {
				openSession(parseInt(row.getAttribute('data-id'), 10));
			});
		});
	}

	function avatarColor(name) {
		var palette = ['#8c6a3a', '#4a6a5c', '#6d5a8a', '#8a5a4a', '#3f5a78', '#7a6a3a'];
		var sum = 0;
		String(name || '').split('').forEach(function (ch) { sum += ch.charCodeAt(0); });
		return 'linear-gradient(135deg,' + palette[sum % palette.length] + ',#2f2a24)';
	}

	/* ----------------------------------------------------------------- thread */

	function openSession(id) {
		if (!id) {
			return;
		}
		state.active = id;
		state.cursor = 0;
		state.attached = [];
		renderAttached();

		var thread = q('.wac-thread');
		var empty = q('.wac-empty');
		if (thread) {
			thread.hidden = false;
		}
		if (empty) {
			empty.style.display = 'none';
		}
		var messages = q('.wac-messages');
		if (messages) {
			messages.innerHTML = '<div class="wac-list-empty"><span class="wac-typing"><i></i><i></i><i></i></span></div>';
		}

		renderSessions();

		// Mark read on the server, then pull the whole thread.
		post({ action: actions.read, session: id }).catch(function () {});
		post({ action: actions.poll, status: state.status, search: state.search, active: id, cursor: 0 }).then(function (res) {
			if (!res || !res.success) {
				return;
			}
			var data = res.data || {};
			if (messages) {
				messages.innerHTML = '';
			}
			(data.messages || []).forEach(function (message) {
				appendMessage(message);
			});
			scrollThread();
			renderContext(data.session);
			var closeBtn = q('.wac-close-btn');
			if (closeBtn) {
				var closed = data.session && data.session.status === 'closed';
				closeBtn.textContent = closed ? (strings.reopen || 'Reopen') : (strings.close || 'Close chat');
				closeBtn.setAttribute('data-status', closed ? 'closed' : 'open');
			}
			var input = q('.wac-input');
			if (input) {
				input.focus();
			}
		});
	}

	function scrollThread() {
		var messages = q('.wac-messages');
		if (messages) {
			messages.scrollTop = messages.scrollHeight;
		}
	}

	function timeNow() {
		var d = new Date();
		return String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
	}

	function appendMessage(message) {
		var messages = q('.wac-messages');
		if (!messages) {
			return;
		}
		// Drop the loader placeholder on the first real message.
		var loader = messages.querySelector('.wac-list-empty');
		if (loader) {
			loader.remove();
		}

		var role = message.role === 'agent' ? 'agent' : (message.role === 'bot' ? 'bot' : (message.role === 'system' ? 'system' : 'user'));
		var node = document.createElement('div');
		node.className = 'wac-msg is-' + role;
		node.setAttribute('data-id', message.id);

		var bubble = document.createElement('div');
		bubble.className = 'wac-bubble';
		bubble.innerHTML = linkify(message.content || '');
		node.appendChild(bubble);

		if (message.products && message.products.length) {
			var cards = document.createElement('div');
			cards.className = 'wac-mini-cards';
			message.products.forEach(function (product) {
				var card = document.createElement('a');
				card.className = 'wac-mini-card';
				card.href = product.url || '#';
				card.target = '_blank';
				card.rel = 'noopener';
				card.innerHTML =
					'<img src="' + esc(product.image || '') + '" alt="" loading="lazy" />' +
					'<span><b>' + esc(product.title || '') + '</b><em>' + (product.price_html || '') + '</em></span>';
				cards.appendChild(card);
			});
			node.appendChild(cards);
		}

		var meta = document.createElement('div');
		meta.className = 'wac-meta';
		var label = role === 'agent'
			? (strings.you || 'You') + (message.meta && message.meta.agent_name ? ' · ' + message.meta.agent_name : '')
			: (role === 'bot' ? 'AI' : (role === 'system' ? '—' : (message.meta && message.meta.name ? message.meta.name : '')));
		meta.textContent = (label ? label + ' · ' : '') + (message.time || '');
		node.appendChild(meta);

		messages.appendChild(node);
		if (message.id && message.id > state.cursor) {
			state.cursor = message.id;
		}
	}

	function linkify(text) {
		var safe = esc(text).replace(/\n/g, '<br>');
		safe = safe.replace(/(https?:\/\/[^\s<]+)/g, '<a href="$1" target="_blank" rel="noopener nofollow">$1</a>');
		return safe;
	}

	function renderContext(session) {
		var panel = q('.wac-context');
		var list = q('.wac-context-list');
		var nameEl = q('.wac-visitor-name');
		var metaEl = q('.wac-visitor-meta');
		if (!session) {
			if (panel) {
				panel.hidden = true;
			}
			return;
		}
		if (nameEl) {
			nameEl.textContent = session.name || (strings.guest || 'Guest');
		}
		if (metaEl) {
			metaEl.innerHTML =
				'<span class="wac-tag ' + (session.status === 'closed' ? 'is-closed' : 'is-live') + '">' +
				(session.status === 'closed' ? (strings.closed || 'Closed') : (strings.online || 'Live')) + '</span>' +
				'<span>' + flagFor(session.lang) + ' ' + esc(String(session.lang || '').toUpperCase()) + '</span>' +
				(session.channel ? '<span>' + esc(session.channel) + '</span>' : '') +
				(session.segment ? '<span class="wac-tag is-vip">' + esc(segmentLabel(session.segment)) + '</span>' : '') +
				(session.rfm && session.rfm.cod_risk >= 40 ? '<span class="wac-tag is-risk">COD ' + Number(session.rfm.cod_risk) + '%</span>' : '');
		}

		if (!panel || !list) {
			return;
		}
		panel.hidden = false;

		var rows = [
			[strings.email || 'Email', session.email ? '<a href="mailto:' + esc(session.email) + '">' + esc(session.email) + '</a>' : '—'],
			[strings.phone || 'Phone', session.phone ? '<a href="tel:' + esc(session.phone) + '">' + esc(session.phone) + '</a>' : '—'],
			[strings.order || 'Orders', session.orders !== undefined ? String(session.orders) : '0'],
			[strings.spent || 'Lifetime value', session.spent || '—'],
			[strings.segment || 'AI segment', session.segment ? esc(segmentLabel(session.segment)) + (session.rfm && session.rfm.rfm ? ' · RFM ' + session.rfm.rfm : '') : '—']
		];

		if (session.page) {
			rows.push(['Page', '<a href="' + esc(session.page) + '" target="_blank" rel="noopener">' + esc(prettyUrl(session.page)) + '</a>']);
		}
		if (session.created) {
			rows.push([strings.started || 'Started', esc(session.created)]);
		}

		var html = '';
		rows.forEach(function (row) {
			html += '<dt>' + esc(row[0]) + '</dt><dd>' + row[1] + '</dd>';
		});

		if (session.recent && session.recent.length) {
			html += '<dt>' + esc(strings.recent || 'Recent orders') + '</dt><dd>';
			session.recent.forEach(function (order) {
				var orderLink = (cfg.orderUrl || 'post.php?post=') + order.id + '&action=edit';
				html += '<div class="wac-context-order"><a href="' +
					esc(orderLink) +
					'" target="_blank" rel="noopener">#' + esc(order.id) + '</a><span>' + esc(order.status || '') + ' · ' + esc(order.total || '') + '</span></div>';
			});
			html += '</dd>';
		}

		list.innerHTML = html;
	}

	function prettyUrl(url) {
		try {
			var u = new URL(url);
			return u.pathname.length > 38 ? u.pathname.slice(0, 38) + '…' : u.pathname;
		} catch (err) {
			return url;
		}
	}

	/* ------------------------------------------------------------------- poll */

	function poll() {
		post({
			action: actions.poll,
			status: state.status,
			search: state.search,
			active: state.active,
			cursor: state.cursor
		}).then(function (res) {
			if (!res || !res.success) {
				return;
			}
			var data = res.data || {};
			var sessions = data.sessions || [];

			// Detect genuinely new customer messages.
			var unread = sessions.reduce(function (sum, s) { return sum + (s.unread || 0); }, 0);
			if (unread > state.lastUnread) {
				var fresh = sessions.filter(function (s) { return s.unread > 0 && s.id !== state.active; });
				var who = fresh.length ? fresh[0].name : '';
				blip();
				toast(
					(who ? (strings.newMsg || 'New message from') + ' ' + who : (strings.newMsg || 'New message')),
					strings.open || 'Open',
					function () {
						if (fresh.length) {
							openSession(fresh[0].id);
						}
					}
				);
				if (cfg.desktop && who) {
					notify((strings.newMsg || 'New message from') + ' ' + who);
				}
			}
			state.lastUnread = unread;
			state.sessions = sessions;

			// Message diff for the open thread.
			if (state.active && data.messages && data.messages.length) {
				data.messages.forEach(function (message) {
					if (!q('.wac-msg[data-id="' + message.id + '"]')) {
						appendMessage(message);
					}
				});
				scrollThread();
			}

			renderSessions();
			if (state.active && data.session) {
				renderContext(data.session);
			}
		}).catch(function () { /* keep polling */ }).then(schedule);
	}

	function schedule() {
		clearTimeout(state.timer);
		var interval = Math.max(1500, parseInt(cfg.pollInterval, 10) || 3000);
		// Ease off in background tabs to save server cycles.
		if (document.hidden) {
			interval = Math.min(interval * 4, 30000);
		}
		state.timer = setTimeout(poll, interval);
	}

	/* ------------------------------------------------------------------- send */

	function send() {
		var input = q('.wac-input');
		var text = input ? input.value.trim() : '';
		if (state.sending || (!text && !state.attached.length) || !state.active) {
			return;
		}
		state.sending = true;
		var button = q('.wac-send');
		if (button) {
			button.disabled = true;
		}

		post({
			action: actions.send,
			session: state.active,
			message: text,
			products: state.attached.map(function (item) { return item.id; })
		}).then(function (res) {
			state.sending = false;
			if (button) {
				button.disabled = false;
			}
			if (!res || !res.success) {
				toast((res && res.data && res.data.message) || strings.error || 'Send failed.');
				return;
			}
			if (input) {
				input.value = '';
				input.style.height = 'auto';
			}
			state.attached = [];
			renderAttached();
			poll();
		}).catch(function () {
			state.sending = false;
			if (button) {
				button.disabled = false;
			}
			toast(strings.error || 'Send failed.');
		});
	}

	/* ---------------------------------------------------------- quick replies */

	function renderQuick() {
		var box = q('.wac-quick');
		if (!box) {
			return;
		}
		box.innerHTML = '';
		(cfg.quick || []).forEach(function (text) {
			var chip = document.createElement('button');
			chip.type = 'button';
			chip.className = 'wac-chip';
			chip.textContent = text;
			chip.title = text;
			chip.addEventListener('click', function () {
				var input = q('.wac-input');
				if (input) {
					input.value = text;
					input.focus();
					input.dispatchEvent(new Event('input'));
				}
			});
			box.appendChild(chip);
		});
	}

	/* --------------------------------------------------------------- AI draft */

	function aiDraft(brief) {
		if (!state.active) {
			return;
		}
		var payload = { action: actions.ai, session: state.active };
		if (brief) {
			payload.brief = brief;
		}
		var box = q('.wac-ai-btn');
		var input = q('.wac-input');
		if (box) {
			box.disabled = true;
			box.dataset.label = box.innerHTML;
			box.textContent = strings.aiThinking || 'Drafting…';
		}
		post(payload).then(function (res) {
			if (box) {
				box.disabled = false;
				if (box.dataset.label) {
					box.innerHTML = box.dataset.label;
				}
			}
			if (!res || !res.success || !res.data || !res.data.draft) {
				toast(strings.error || 'AI draft failed.');
				return;
			}
			if (input) {
				input.value = res.data.draft;
				input.focus();
				input.style.height = 'auto';
				input.style.height = Math.min(180, input.scrollHeight) + 'px';
			}
			if (res.data.products && res.data.products.length) {
				res.data.products.forEach(function (product) {
					if (!state.attached.some(function (a) { return a.id === product.id; })) {
						state.attached.push({ id: product.id, title: product.title, image: product.image });
					}
				});
				renderAttached();
			}
		}).catch(function () {
			if (box) {
				box.disabled = false;
			}
			toast(strings.error || 'AI draft failed.');
		});
	}

	/* ------------------------------------------------------------- AI brief */

	function bindBrief() {
		var btn = q('.wac-brief-btn');
		var panel = q('.wac-brief');
		if (!btn || !panel) {
			return;
		}
		var input = q('.wac-brief-input');
		var go = q('.wac-brief-go');
		var cancel = q('.wac-brief-cancel');

		btn.addEventListener('click', function () {
			panel.hidden = !panel.hidden;
			if (!panel.hidden && input) {
				input.focus();
			}
		});

		if (cancel) {
			cancel.addEventListener('click', function () {
				panel.hidden = true;
			});
		}

		if (go) {
			go.addEventListener('click', function () {
				var text = (input && input.value || '').trim();
				if (!text) {
					toast(strings.briefEmpty || 'Paste the customer request first.');
					if (input) {
						input.focus();
					}
					return;
				}
				panel.hidden = true;
				aiDraft(text);
			});
		}

		if (input) {
			input.addEventListener('keydown', function (event) {
				if (event.key === 'Enter' && (event.ctrlKey || event.metaKey)) {
					event.preventDefault();
					if (go) {
						go.click();
					}
				}
			});
		}
	}

	/* ----------------------------------------------------------- attachments */

	function renderAttached() {
		var box = q('.wac-attached');
		if (!box) {
			return;
		}
		box.innerHTML = '';
		state.attached.forEach(function (item, index) {
			var pill = document.createElement('span');
			pill.className = 'wac-attach-pill';
			pill.innerHTML = '<img src="' + esc(item.image || '') + '" alt="" />' + esc(item.title || '');
			var remove = document.createElement('button');
			remove.type = 'button';
			remove.textContent = '×';
			remove.addEventListener('click', function () {
				state.attached.splice(index, 1);
				renderAttached();
			});
			pill.appendChild(remove);
			box.appendChild(pill);
		});
	}

	function togglePicker(force) {
		var picker = q('.wac-picker');
		if (!picker) {
			return;
		}
		var show = typeof force === 'boolean' ? force : picker.hidden;
		picker.hidden = !show;
		if (show) {
			var input = q('.wac-picker-input');
			if (input) {
				input.focus();
			}
			searchProducts(input ? input.value : '');
		}
	}

	var searchTimer = null;
	function searchProducts(query) {
		clearTimeout(searchTimer);
		searchTimer = setTimeout(function () {
			post({ action: actions.search, q: query || '' }).then(function (res) {
				var results = q('.wac-picker-results');
				if (!results) {
					return;
				}
				var items = (res && res.success && res.data && res.data.items) ? res.data.items : [];
				state.pickerItems = items;
				if (!items.length) {
					results.innerHTML = '<div class="wac-list-empty">' + esc(strings.noProducts || 'No matching products.') + '</div>';
					return;
				}
				results.innerHTML = '';
				items.forEach(function (item) {
					var button = document.createElement('button');
					button.type = 'button';
					button.className = 'wac-pick';
					button.innerHTML =
						'<img src="' + esc(item.image || '') + '" alt="" loading="lazy" />' +
						'<span><b>' + esc(item.title || '') + '</b><em>' + (item.stock ? esc(strings.inStock || 'In stock') : esc(strings.outOfStock || 'Out of stock')) + '</em></span>' +
						'<span class="wac-pick-price">' + esc(item.price || '') + '</span>';
					button.addEventListener('click', function () {
						if (!state.attached.some(function (a) { return a.id === item.id; })) {
							state.attached.push({ id: item.id, title: item.title, image: item.image });
						}
						renderAttached();
						togglePicker(false);
					});
					results.appendChild(button);
				});
			});
		}, 200);
	}

	/* ------------------------------------------------------------------- boot */

	function bind() {
		var input = q('.wac-input');
		if (input) {
			input.addEventListener('keydown', function (event) {
				if (event.key === 'Enter' && !event.shiftKey) {
					event.preventDefault();
					send();
				}
			});
			input.addEventListener('input', function () {
				input.style.height = 'auto';
				input.style.height = Math.min(180, input.scrollHeight) + 'px';
			});
		}

		var sendBtn = q('.wac-send');
		if (sendBtn) {
			sendBtn.addEventListener('click', send);
		}

		bindBrief();

		var aiBtn = q('.wac-ai-btn');
		if (aiBtn) {
			aiBtn.addEventListener('click', aiDraft);
		}

		var pickBtn = q('.wac-pick-btn');
		if (pickBtn) {
			pickBtn.addEventListener('click', function (event) {
				event.stopPropagation();
				togglePicker();
			});
		}

		var pickerInput = q('.wac-picker-input');
		if (pickerInput) {
			pickerInput.addEventListener('input', function () {
				searchProducts(pickerInput.value);
			});
			pickerInput.addEventListener('keydown', function (event) {
				if (event.key === 'Escape') {
					togglePicker(false);
				}
			});
		}

		var closeBtn = q('.wac-close-btn');
		if (closeBtn) {
			closeBtn.addEventListener('click', function () {
				if (!state.active) {
					return;
				}
				var status = closeBtn.getAttribute('data-status') === 'closed' ? 'open' : 'closed';
				post({ action: actions.close, session: state.active, status: status }).then(function (res) {
					if (res && res.success) {
						closeBtn.textContent = status === 'closed' ? (strings.reopen || 'Reopen') : (strings.close || 'Close chat');
						closeBtn.setAttribute('data-status', status);
						poll();
					}
				});
			});
		}

		var filter = q('.wac-filter-input');
		if (filter) {
			var filterTimer = null;
			filter.addEventListener('input', function () {
				clearTimeout(filterTimer);
				filterTimer = setTimeout(function () {
					state.search = filter.value.trim();
					poll();
				}, 280);
			});
		}

		var status = q('.wac-filter-status');
		if (status) {
			status.addEventListener('change', function () {
				state.status = status.value;
				poll();
			});
		}

		document.addEventListener('click', function (event) {
			var picker = q('.wac-picker');
			if (!picker || picker.hidden) {
				return;
			}
			if (!picker.contains(event.target) && !event.target.closest('.wac-pick-btn')) {
				togglePicker(false);
			}
		});

		// Sound must be armed by a user gesture in most browsers.
		document.addEventListener('click', function arm() {
			try {
				var Ctx = window.AudioContext || window.webkitAudioContext;
				if (!state.audioCtx && Ctx) {
					state.audioCtx = new Ctx();
					if (state.audioCtx.state === 'suspended') {
						state.audioCtx.resume();
					}
				}
			} catch (err) { /* ignore */ }
			document.removeEventListener('click', arm);
		}, { once: true });

		document.addEventListener('visibilitychange', function () {
			if (!document.hidden) {
				poll();
			}
		});
	}

	function boot() {
		renderQuick();
		bind();
		poll();
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}
})();
