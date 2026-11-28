/**
 * Veltron AI Concierge — front-end chat runtime.
 *
 * Features
 *  - Floating launcher + inline panel share one implementation.
 *  - Real streaming-feel typing indicator while the server answers.
 *  - Product cards with live price, stock and one-click add-to-cart.
 *  - Quick-reply chips, order-lookup form, voice dictation.
 *  - Handoff to the human Live Chat Desk (same session thread).
 *  - Remembers the conversation for the session, in any language.
 *
 * @package WSP_Elementor_Product
 */
(function () {
	'use strict';

	if (window.WSPAIConcierge) {
		return;
	}

	var STORE = 'wsp_aic_';

	function esc(value) {
		return String(value == null ? '' : value)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#39;');
	}

	function el(tag, className, text) {
		var node = document.createElement(tag);
		if (className) {
			node.className = className;
		}
		if (text !== undefined) {
			node.textContent = text;
		}
		return node;
	}

	function parse(node, attr) {
		try {
			return JSON.parse(node.getAttribute(attr) || '{}') || {};
		} catch (err) {
			return {};
		}
	}

	function post(url, data) {
		var body = new FormData();
		Object.keys(data).forEach(function (key) {
			if (data[key] !== undefined && data[key] !== null) {
				body.append(key, data[key]);
			}
		});
		return fetch(url, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (res) {
				return res.json().catch(function () {
					return { success: false, data: { message: 'bad_response' } };
				});
			});
	}

	function uuid() {
		if (window.crypto && window.crypto.randomUUID) {
			return window.crypto.randomUUID().replace(/-/g, '').slice(0, 24);
		}
		return 'c' + Date.now().toString(36) + Math.random().toString(36).slice(2, 10);
	}

	/* ------------------------------------------------------------------ Card */

	function Concierge(root) {
		this.root = root;
		this.cfg = parse(root, 'data-wsp-concierge');
		this.strings = this.cfg.strings || {};
		this.log = root.querySelector('.wsp-aic-log');
		this.input = root.querySelector('.wsp-aic-input');
		this.form = root.querySelector('.wsp-aic-compose');
		this.sendBtn = root.querySelector('.wsp-aic-send');
		this.quick = root.querySelector('.wsp-aic-quick');
		this.orderBox = root.querySelector('.wsp-aic-order');
		this.closeBtn = root.querySelector('.wsp-aic-close');
		this.handoffBtn = root.querySelector('.wsp-aic-handoff-btn');
		this.history = [];
		this.busy = false;
		this.started = false;
		this.sessionKey = STORE + 'history';
		this.tokenKey = STORE + 'token';

		if (!this.log || !this.form) {
			return;
		}

		this.restore();
		this.bind();
	}

	Concierge.prototype.bind = function () {
		var self = this;

		this.form.addEventListener('submit', function (event) {
			event.preventDefault();
			self.send(self.input.value);
		});

		this.input.addEventListener('keydown', function (event) {
			if (event.key === 'Enter' && !event.shiftKey) {
				event.preventDefault();
				self.send(self.input.value);
			}
		});

		this.input.addEventListener('input', function () {
			self.input.style.height = 'auto';
			self.input.style.height = Math.min(120, self.input.scrollHeight) + 'px';
		});

		if (this.quick) {
			this.quick.addEventListener('click', function (event) {
				var chip = event.target.closest('.wsp-aic-chip');
				if (chip) {
					self.send(chip.textContent);
				}
			});
		}

		this.log.addEventListener('click', function (event) {
			var add = event.target.closest('.wsp-aic-add');
			if (add) {
				event.preventDefault();
				self.addToCart(add);
				return;
			}
			var orderTrigger = event.target.closest('[data-aic-order]');
			if (orderTrigger) {
				event.preventDefault();
				self.openOrderForm();
			}
		});

		if (this.orderBox) {
			var go = this.orderBox.querySelector('.wsp-aic-order-go');
			if (go) {
				go.addEventListener('click', function () {
					var id = self.orderBox.querySelector('.wsp-aic-order-id');
					var email = self.orderBox.querySelector('.wsp-aic-order-email');
					self.orderBox.hidden = true;
					self.dispatch((id && id.value.trim()) || '', (email && email.value.trim()) || '');
				});
			}
		}

		var launcher = this.root.querySelector('.wsp-aic-launcher');
		if (launcher) {
			launcher.addEventListener('click', function () {
				self.open();
			});
		}

		if (this.closeBtn) {
			this.closeBtn.addEventListener('click', function () {
				self.hide();
			});
		}

		if (this.handoffBtn) {
			this.handoffBtn.addEventListener('click', function () {
				self.handoff();
			});
		}

		var voice = this.root.querySelector('.wsp-aic-voice');
		if (voice) {
			this.bindVoice(voice);
		}
	};

	Concierge.prototype.bindVoice = function (button) {
		var self = this;
		var Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;
		if (!Recognition) {
			button.hidden = true;
			return;
		}
		button.addEventListener('click', function () {
			var rec = new Recognition();
			rec.lang = self.cfg.lang || document.documentElement.lang || 'en-US';
			rec.interimResults = false;
			rec.onstart = function () {
				button.classList.add('is-listening');
			};
			rec.onend = function () {
				button.classList.remove('is-listening');
			};
			rec.onresult = function (event) {
				var text = event.results[0][0].transcript;
				if (text) {
					self.input.value = text;
					self.input.focus();
				}
			};
			try {
				rec.start();
			} catch (err) {
				button.classList.remove('is-listening');
			}
		});
	};

	Concierge.prototype.open = function () {
		this.root.hidden = false;
		this.root.classList.add('is-open');
		var panel = this.root.querySelector('.wsp-aic-floating-panel');
		if (panel) {
			panel.hidden = false;
		}
		this.start();
		if (this.input) {
			setTimeout(function () { this.input.focus(); }.bind(this), 80);
		}
	};

	Concierge.prototype.hide = function () {
		var panel = this.root.querySelector('.wsp-aic-floating-panel');
		if (panel) {
			panel.hidden = true;
		} else {
			this.root.hidden = true;
		}
	};

	Concierge.prototype.start = function () {
		if (this.started) {
			return;
		}
		this.started = true;
		var self = this;
		post(this.cfg.ajaxUrl, {
			action: this.cfg.bootAction,
			nonce: this.cfg.nonce
		}).then(function (res) {
			if (res && res.success && res.data) {
				self.cfg.cartCount = res.data.cartCount || 0;
			}
		}).catch(function () { /* silent */ });
	};

	/* --------------------------------------------------------------- rendering */

	Concierge.prototype.scroll = function () {
		if (this.log) {
			this.log.scrollTop = this.log.scrollHeight;
		}
	};

	Concierge.prototype.push = function (role, text, options) {
		options = options || {};
		var wrap = el('div', 'wsp-aic-msg is-' + role);
		if (options.typing) {
			wrap.classList.add('wsp-aic-typing');
			wrap.innerHTML = '<div class="wsp-aic-bubble"><i></i><i></i><i></i></div>';
		} else {
			var bubble = el('div', 'wsp-aic-bubble');
			bubble.innerHTML = this.linkify(text || '');
			if (options.time) {
				var time = el('span', 'wsp-aic-time', options.time);
				bubble.appendChild(time);
			}
			wrap.appendChild(bubble);
		}
		this.log.appendChild(wrap);
		this.scroll();
		return wrap;
	};

	Concierge.prototype.linkify = function (text) {
		var safe = esc(text);
		safe = safe.replace(/\n/g, '<br>');
		safe = safe.replace(/(https?:\/\/[^\s<]+)/g, function (url) {
			return '<a href="' + url + '" target="_blank" rel="noopener nofollow">' + url + '</a>';
		});
		safe = safe.replace(/\*\*(.+?)\*\*/g, '<strong>$1</strong>');
		return safe;
	};

	Concierge.prototype.products = function (items) {
		if (!items || !items.length) {
			return;
		}
		var list = el('div', 'wsp-aic-products');
		var style = this.cfg.cardStyle || 'cards';
		if (style === 'carousel') {
			list.classList.add('is-carousel');
		} else if (style === 'list') {
			list.classList.add('is-list');
		}

		items.forEach(function (item) {
			var card = el('div', 'wsp-aic-prod');

			var img = el('img', 'wsp-aic-prod-img');
			img.src = item.image || '';
			img.alt = item.title || '';
			img.loading = 'lazy';
			img.width = 76;
			img.height = 76;
			card.appendChild(img);

			var main = el('div', 'wsp-aic-prod-main');

			var link = el('a', 'wsp-aic-prod-title', item.title || '');
			link.href = item.url || '#';
			main.appendChild(link);

			var meta = el('div', 'wsp-aic-prod-meta');
			var price = el('span', 'wsp-aic-prod-price');
			price.innerHTML = item.price_html || '';
			meta.appendChild(price);
			main.appendChild(meta);

			if (item.in_stock) {
				var stock = el('span', 'wsp-aic-prod-stock');
				var low = typeof item.stock_qty === 'number' && item.stock_qty !== null && item.stock_qty > 0 && item.stock_qty <= 5;
				stock.textContent = low ? (this.strings.lowStock || 'Only a few left') : (this.strings.inStock || 'In stock');
				main.appendChild(stock);
			} else {
				var out = el('span', 'wsp-aic-prod-stock is-out', this.strings.outOfStock || 'Out of stock');
				main.appendChild(out);
			}

			var actions = el('div', 'wsp-aic-prod-actions');
			if (item.addable) {
				var add = el('button', 'wsp-aic-add', this.strings.addToCart || 'Add to cart');
				add.type = 'button';
				add.setAttribute('data-id', item.id);
				actions.appendChild(add);
			}
			var view = el('a', 'wsp-aic-view', this.strings.view || 'Details');
			view.href = item.url || '#';
			actions.appendChild(view);
			main.appendChild(actions);

			card.appendChild(main);
			list.appendChild(card);
		}, this);

		var row = el('div', 'wsp-aic-msg is-bot wsp-aic-msg-products');
		row.appendChild(list);
		this.log.appendChild(row);
		this.scroll();
	};

	Concierge.prototype.typing = function (on) {
		var existing = this.log.querySelector('.wsp-aic-typing-live');
		if (on && !existing) {
			var node = this.push('bot', '', { typing: true });
			node.classList.add('wsp-aic-typing-live');
		} else if (!on && existing) {
			existing.remove();
		}
	};

	Concierge.prototype.historySave = function (role, text) {
		this.history.push({ role: role, content: text });
		if (this.history.length > 24) {
			this.history = this.history.slice(-24);
		}
		try {
			window.sessionStorage.setItem(
				this.sessionKey,
				JSON.stringify({
					history: this.history,
					time: Date.now()
				})
			);
		} catch (err) { /* storage disabled */ }
	};

	Concierge.prototype.restore = function () {
		try {
			var raw = window.sessionStorage.getItem(this.sessionKey);
			if (!raw) {
				return;
			}
			var saved = JSON.parse(raw);
			if (!saved || Date.now() - (saved.time || 0) > 45 * 60 * 1000) {
				window.sessionStorage.removeItem(this.sessionKey);
				return;
			}
			this.history = Array.isArray(saved.history) ? saved.history : [];
			this.history.forEach(function (turn) {
				this.push(turn.role === 'user' ? 'user' : 'bot', turn.content);
			}, this);
			this.scroll();
		} catch (err) { /* ignore */ }
	};

	/* ------------------------------------------------------------------ send */

	Concierge.prototype.send = function (raw) {
		var text = String(raw || '').trim();
		if (!text || this.busy) {
			return;
		}
		this.input.value = '';
		this.input.style.height = 'auto';
		this.push('user', text);
		this.historySave('user', text);
		this.dispatch(text, '');
	};

	Concierge.prototype.dispatch = function (text, email, orderRef) {
		var self = this;
		this.busy = true;
		if (this.sendBtn) {
			this.sendBtn.disabled = true;
		}
		this.typing(true);

		post(this.cfg.ajaxUrl, {
			action: this.cfg.action,
			nonce: this.cfg.nonce,
			message: text,
			order_email: email || '',
			order_ref: orderRef || '',
			lang: this.cfg.lang || ''
		}).then(function (res) {
			self.typing(false);
			self.busy = false;
			if (self.sendBtn) {
				self.sendBtn.disabled = false;
			}

			if (!res || !res.success) {
				var msg = (res && res.data && res.data.message) || self.strings.error || 'Something went wrong. Please try again.';
				self.push('bot', msg);
				return;
			}

			var data = res.data || {};
			var answer = data.text || '';
			if (answer) {
				self.push('bot', answer);
				self.historySave('assistant', answer);
			}
			if (data.products && data.products.length) {
				self.products(data.products);
			}
			if (data.askOrder) {
				self.openOrderForm();
			}
			if (data.handoff) {
				self.handoff(true);
			}
			if (data.suggest && Array.isArray(data.suggest) && self.quick) {
				self.refreshQuick(data.suggest);
			}
			if (self.cfg.sound && window.AudioContext) {
				self.blip();
			}
		}).catch(function () {
			self.typing(false);
			self.busy = false;
			if (self.sendBtn) {
				self.sendBtn.disabled = false;
			}
			self.push('bot', self.strings.error || 'Connection lost. Please try again.');
		});
	};

	Concierge.prototype.refreshQuick = function (items) {
		this.quick.innerHTML = '';
		items.forEach(function (item) {
			var chip = el('button', 'wsp-aic-chip', item);
			chip.type = 'button';
			this.quick.appendChild(chip);
		}, this);
		this.quick.hidden = items.length === 0;
	};

	Concierge.prototype.openOrderForm = function () {
		if (!this.orderBox) {
			return;
		}
		this.orderBox.hidden = false;
		var hint = this.orderBox.querySelector('.wsp-aic-order-hint');
		if (hint) {
			hint.textContent = this.strings.orderHint || 'Enter your order number and the email you used.';
		}
		var id = this.orderBox.querySelector('.wsp-aic-order-id');
		if (id) {
			id.focus();
		}
	};

	/* -------------------------------------------------------------- handoff */

	Concierge.prototype.handoff = function (already) {
		var self = this;
		if (this.handoffBtn) {
			this.handoffBtn.disabled = true;
			this.handoffBtn.classList.add('is-waiting');
		}
		post(this.cfg.ajaxUrl, {
			action: this.cfg.handoffAction,
			nonce: this.cfg.nonce,
			email: (this.cfg.customerEmail || ''),
			name: this.cfg.customerName || '',
			lang: this.cfg.lang || '',
			transcript: this.history.slice(-8).map(function (t) { return t.role + ': ' + t.content; }).join('\n')
		}).then(function (res) {
			if (self.handoffBtn) {
				self.handoffBtn.disabled = false;
				self.handoffBtn.classList.remove('is-waiting');
			}
			var ok = res && res.success;
			var note = self.root.querySelector('.wsp-aic-handoff-note');
			if (!note) {
				note = el('div', 'wsp-aic-handoff-note');
				note.hidden = true;
				var card = self.root.querySelector('.wsp-aic-card');
				if (card) {
					card.appendChild(note);
				}
			}
			if (note) {
				note.hidden = false;
				note.textContent = ok
					? (self.strings.handoffOk || 'You are connected to a human agent. Replies arrive in this chat.')
					: (self.strings.handoffFail || 'The desk is offline. Leave a message and we will email you back.');
			}
			if (!already && ok) {
				self.push('system', self.strings.handoffOk || 'Connected to a human agent.');
			}
		}).catch(function () {
			if (self.handoffBtn) {
				self.handoffBtn.disabled = false;
			}
		});
	};

	/* ------------------------------------------------------------ add to cart */

	Concierge.prototype.addToCart = function (button) {
		var label = button.textContent;
		var id = parseInt(button.getAttribute('data-id'), 10);
		if (!id) {
			return;
		}
		button.disabled = true;
		button.textContent = '…';

		var url = window.wc_add_to_cart_params && window.wc_add_to_cart_params.wc_ajax_url
			? window.wc_add_to_cart_params.wc_ajax_url.replace('%%endpoint%%', 'add_to_cart')
			: '/?wc-ajax=add_to_cart';

		var body = new FormData();
		body.append('product_id', id);
		body.append('quantity', 1);

		fetch(url, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (res) { return res.json(); })
			.then(function (res) {
				if (res && res.error && res.product_url) {
					window.location.href = res.product_url;
					return;
				}
				button.classList.add('is-done');
				button.textContent = '✓ ' + (this.strings.added || 'Added');
				if (window.jQuery) {
					window.jQuery(document.body).trigger('wc_fragment_refresh');
					window.jQuery(document.body).trigger('added_to_cart', [res && res.fragments, res && res.cart_hash, window.jQuery(button)]);
				}
			}.bind(this))
			.catch(function () {
				button.disabled = false;
				button.textContent = label;
			});
	};

	/* ------------------------------------------------------------------ sound */

	Concierge.prototype.blip = function () {
		try {
			var Ctx = window.AudioContext || window.webkitAudioContext;
			var ctx = new Ctx();
			var osc = ctx.createOscillator();
			var gain = ctx.createGain();
			osc.type = 'sine';
			osc.frequency.setValueAtTime(660, ctx.currentTime);
			osc.frequency.exponentialRampToValueAtTime(880, ctx.currentTime + 0.12);
			gain.gain.setValueAtTime(0.0001, ctx.currentTime);
			gain.gain.exponentialRampToValueAtTime(0.06, ctx.currentTime + 0.02);
			gain.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + 0.22);
			osc.connect(gain);
			gain.connect(ctx.destination);
			osc.start();
			osc.stop(ctx.currentTime + 0.24);
			setTimeout(function () { ctx.close(); }, 400);
		} catch (err) { /* no audio */ }
	};

	/* ------------------------------------------------------------------- boot */

	function buildFloating(cfg) {
		var wrap = document.createElement('div');
		wrap.className = 'wsp-ai-concierge wsp-ai-concierge--floating is-' + (cfg.position || 'right') + ' wsp-ai-concierge--' + (cfg.bubbleStyle || 'aurora');
		wrap.style.setProperty('--wsp-aic-accent', cfg.accent || '#ad8348');
		wrap.setAttribute('dir', cfg.rtl ? 'rtl' : 'ltr');
		wrap.hidden = true;
		wrap.innerHTML = '<button type="button" class="wsp-aic-launcher" aria-label="' + esc(cfg.title || 'Open chat') + '">' +
			'<span class="wsp-aic-launcher-orb"></span>' +
			'<span class="wsp-aic-launcher-icon"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3c-4.4 0-8 2.9-8 6.5S7.6 16 12 16c.7 0 1.4-.1 2-.2l3.5 2.2-.6-3.1c1.9-1.2 3.1-3.1 3.1-5.4C20 5.9 16.4 3 12 3Z"></path><path d="M9.5 9.5h.01M12 9.5h.01M14.5 9.5h.01"></path></svg></span>' +
			'<span class="wsp-aic-launcher-label">' + esc(cfg.title || 'Chat') + '</span>' +
			'<span class="wsp-aic-launcher-badge" hidden></span>' +
			'</button>';
		return wrap;
	}

	function boot() {
		var nodes = document.querySelectorAll('[data-wsp-concierge]');
		Array.prototype.forEach.call(nodes, function (node) {
			if (node.__wspConcierge) {
				return;
			}
			node.__wspConcierge = new Concierge(node);
		});

		// Trigger shortcodes open the floating panel.
		var triggers = document.querySelectorAll('[data-wsp-concierge-trigger]');
		Array.prototype.forEach.call(triggers, function (node) {
			node.addEventListener('click', function (event) {
				var button = event.target.closest('.wsp-aic-trigger-btn');
				if (!button) {
					return;
				}
				event.preventDefault();
				var floating = document.querySelector('.wsp-ai-concierge--floating');
				if (!floating) {
					return;
				}
				floating.hidden = false;
				if (floating.__wspConcierge) {
					floating.__wspConcierge.open();
				}
			});
		});
	}

	window.WSPAIConcierge = { boot: boot };

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}

	if (window.jQuery) {
		window.jQuery(window).on('elementor/frontend/init', function () {
			if (window.elementorFrontend && window.elementorFrontend.hooks) {
				window.elementorFrontend.hooks.addAction('frontend/element_ready/wsp_ai_concierge.default', function () {
					boot();
				});
			}
		});
	}
})();
