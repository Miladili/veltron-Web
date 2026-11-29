/**
 * Veltron AI Live Chat — visitor widget.
 *
 * Talks to the same visitor endpoints the admin desk reads from:
 *   open → { id, token }   poll → { messages[], status }   send → { id }
 * The session token is kept in localStorage so a reload does not lose the thread.
 *
 * @package WSP_Elementor_Product
 */
(function () {
	'use strict';

	var roots = document.querySelectorAll('.wsp-lc');
	if (!roots.length) {
		return;
	}

	var TOKEN_KEY = 'wsp_lc_token';
	var CURSOR_KEY = 'wsp_lc_cursor';

	function el(tag, cls, text) {
		var node = document.createElement(tag);
		if (cls) {
			node.className = cls;
		}
		if (text != null) {
			node.textContent = text;
		}
		return node;
	}

	function store(key, value) {
		try {
			if (value === null) {
				window.localStorage.removeItem(key);
			} else {
				window.localStorage.setItem(key, String(value));
			}
		} catch (err) {
			/* private mode — chat still works for this page view */
		}
	}

	function load(key) {
		try {
			return window.localStorage.getItem(key);
		} catch (err) {
			return null;
		}
	}

	Array.prototype.forEach.call(roots, function (root) {
		if (root.__wspLc) {
			return;
		}
		root.__wspLc = true;

		var cfg = {};
		try {
			cfg = JSON.parse(root.getAttribute('data-wsp-lc') || '{}') || {};
		} catch (err) {
			return;
		}

		var actions = cfg.actions || {};
		var strings = cfg.strings || {};

		var bubble = root.querySelector('.wsp-lc-bubble');
		var panel = root.querySelector('.wsp-lc-panel');
		var log = root.querySelector('.wsp-lc-log');
		var startForm = root.querySelector('.wsp-lc-start');
		var form = root.querySelector('.wsp-lc-form');
		var input = root.querySelector('.wsp-lc-input');
		var minBtn = root.querySelector('.wsp-lc-min');

		var state = {
			open: !root.classList.contains('is-floating'),
			token: load(TOKEN_KEY) || '',
			cursor: parseInt(load(CURSOR_KEY) || '0', 10) || 0,
			timer: null,
			sending: false,
			status: 'open'
		};

		/* ------------------------------------------------------------ network */

		function post(action, payload) {
			var body = new URLSearchParams();
			body.append('action', action);
			body.append('nonce', cfg.nonce || '');
			Object.keys(payload || {}).forEach(function (key) {
				body.append(key, payload[key]);
			});
			return window.fetch(cfg.ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString()
			}).then(function (response) {
				return response.json();
			});
		}

		/* ---------------------------------------------------------- rendering */

		function addMessage(message) {
			var role = message.role || 'agent';
			var wrap = el('div', 'wsp-lc-msg is-' + role);
			var bubbleNode = el('div', 'wsp-lc-bubble-msg');
			bubbleNode.textContent = message.content || '';

			wrap.appendChild(bubbleNode);

			if (message.products && message.products.length) {
				var list = el('div', 'wsp-lc-products');
				message.products.forEach(function (card) {
					var a = el('a', 'wsp-lc-card');
					a.href = card.url || '#';
					if (card.image) {
						var img = el('img');
						img.src = card.image;
						img.alt = '';
						img.loading = 'lazy';
						a.appendChild(img);
					}
					a.appendChild(el('span', 'wsp-lc-card-title', card.title || ''));
					if (card.price_html) {
						var price = el('span', 'wsp-lc-card-price');
						price.innerHTML = card.price_html;
						a.appendChild(price);
					}
					list.appendChild(a);
				});
				wrap.appendChild(list);
			}

			log.appendChild(wrap);
			log.scrollTop = log.scrollHeight;
		}

		function setOpen(open) {
			state.open = open;
			if (root.classList.contains('is-floating')) {
				panel.hidden = !open;
				if (open) {
					root.classList.add('is-open');
					if (input && !form.hidden) {
						input.focus();
					}
				} else {
					root.classList.remove('is-open');
				}
			}
			if (open) {
				pollOnce();
				startTimer();
			} else {
				stopTimer();
			}
		}

		function showThread() {
			startForm.hidden = true;
			form.hidden = false;
			if (input) {
				input.focus();
			}
		}

		function showStart() {
			startForm.hidden = false;
			form.hidden = true;
		}

		/* -------------------------------------------------------------- polling */

		function pollOnce() {
			if (!state.token) {
				return;
			}
			post(actions.poll, { token: state.token, cursor: state.cursor }).then(function (payload) {
				if (!payload || !payload.success || !payload.data) {
					if (payload && payload.data && payload.data.message === 'invalid_token') {
						store(TOKEN_KEY, null);
						store(CURSOR_KEY, null);
						state.token = '';
						state.cursor = 0;
						showStart();
					}
					return;
				}
				var data = payload.data;
				state.status = data.status || 'open';
				(data.messages || []).forEach(function (message) {
					addMessage(message);
					if (message.id) {
						state.cursor = message.id;
					}
				});
				if (state.cursor) {
					store(CURSOR_KEY, state.cursor);
				}
				if (state.status === 'closed') {
					var note = el('div', 'wsp-lc-msg is-system');
					note.textContent = strings.ended || 'This conversation is closed.';
					log.appendChild(note);
					stopTimer();
					form.hidden = true;
				}
			}).catch(function () {
				/* stay quiet — a failed poll must never spam the visitor */
			});
		}

		function startTimer() {
			stopTimer();
			if (!state.token) {
				return;
			}
			state.timer = window.setInterval(pollOnce, Math.max(3000, cfg.poll || 5000));
		}

		function stopTimer() {
			if (state.timer) {
				window.clearInterval(state.timer);
				state.timer = null;
			}
		}

		/* -------------------------------------------------------------- events */

		if (bubble) {
			bubble.addEventListener('click', function () {
				setOpen(!state.open);
			});
		}

		if (minBtn) {
			minBtn.addEventListener('click', function () {
				setOpen(false);
			});
		}

		document.addEventListener('keydown', function (event) {
			if (event.key === 'Escape' && state.open && root.classList.contains('is-floating')) {
				setOpen(false);
			}
		});

		startForm.addEventListener('submit', function (event) {
			event.preventDefault();
			if (state.sending) {
				return;
			}
			// A chat error belongs inside the conversation, not in a browser
			// alert(). alert() is blocking, unstylable, untranslatable by CSS,
			// and on mobile it interrupts the soft keyboard — the shopper closes
			// the dialog and has lost the message they were typing.
			var errorLine = function (message) {
				var text = message || strings.error || 'Error';
				var node = log.querySelector('.wsp-lc-error');
				if (!node) {
					node = el('p', 'wsp-lc-error');
					node.setAttribute('role', 'alert');
					log.appendChild(node);
				}
				node.textContent = text;
				log.scrollTop = log.scrollHeight;
			};
			var clearError = function () {
				var node = log.querySelector('.wsp-lc-error');
				if (node) {
					node.remove();
				}
			};

			var nameField = startForm.querySelector('[name="name"]');
			var emailField = startForm.querySelector('[name="email"]');
			var email = (emailField && emailField.value || '').trim();
			if (cfg.requireEmail && (!email || email.indexOf('@') < 1)) {
				if (emailField) {
					emailField.focus();
					errorLine(strings.emailNeeded || 'Please enter your e-mail so we can reply.');
				}
				return;
			}
			state.sending = true;
			post(actions.open, {
				name: (nameField && nameField.value) || '',
				email: email,
				page_url: cfg.pageUrl || window.location.href
			}).then(function (payload) {
				state.sending = false;
				if (!payload || !payload.success || !payload.data) {
					errorLine(payload && payload.data && payload.data.message);
					return;
				}
				state.token = payload.data.token;
				state.cursor = 0;
				store(TOKEN_KEY, state.token);
				store(CURSOR_KEY, 0);
				showThread();
				var hello = el('div', 'wsp-lc-msg is-agent');
				hello.textContent = cfg.greeting || strings.intro || '';
				if (hello.textContent) {
					log.appendChild(hello);
				}
				startTimer();
			}).catch(function () {
				state.sending = false;
				errorLine();
			});
		});

		form.addEventListener('submit', function (event) {
			event.preventDefault();
			var text = (input.value || '').trim();
			if (!text || state.sending || !state.token) {
				return;
			}
			state.sending = true;
			input.value = '';
			clearError();
			addMessage({ role: 'user', content: text });

			post(actions.send, { token: state.token, message: text }).then(function (payload) {
				state.sending = false;
				if (!payload || !payload.success) {
					errorLine(payload && payload.data && payload.data.message);
				}
				pollOnce();
			}).catch(function () {
				state.sending = false;
				errorLine();
			});
		});

		// Enter sends, Shift+Enter makes a new line.
		input.addEventListener('keydown', function (event) {
			if (event.key === 'Enter' && !event.shiftKey) {
				event.preventDefault();
				form.dispatchEvent(new Event('submit', { cancelable: true }));
			}
		});

		input.addEventListener('input', function () {
			input.style.height = 'auto';
			input.style.height = Math.min(120, input.scrollHeight) + 'px';
		});

		/* ---------------------------------------------------------- boot state */

		if (state.token) {
			showThread();
			pollOnce();
			if (state.open) {
				startTimer();
			}
		} else if (cfg.greeting) {
			var greet = el('div', 'wsp-lc-msg is-agent');
			greet.textContent = cfg.greeting;
			log.appendChild(greet);
		}

		if (state.open) {
			setOpen(true);
		}
	});
})();
