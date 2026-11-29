/**
 * Veltron AI Smart Search — front-end controller.
 *
 * Real behaviour, no dependencies:
 *  - debounced async search against admin-ajax (wsp_ai_search),
 *  - keyboard navigation (↑ ↓ Enter Esc) with proper ARIA,
 *  - typo suggestion ("did you mean") that re-runs the corrected query,
 *  - voice search through SpeechRecognition / webkitSpeechRecognition,
 *  - image search: the picture is decoded on a <canvas>, the dominant colour is
 *    computed locally and only the RGB triple + optional caption is sent,
 *  - quick add-to-cart for simple products via WooCommerce's own AJAX endpoint,
 *  - cart-fragment refresh so drawers/counters update instantly.
 *
 * @package WSP_Elementor_Product
 */
(function () {
	'use strict';

	if (window.WSPAISearch) {
		return;
	}

	var instances = [];
	var toastEl = null;
	var toastTimer = null;

	/* ------------------------------------------------------------------ utils */

	function esc(value) {
		return String(value == null ? '' : value)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#39;');
	}

	function el(tag, className, html) {
		var node = document.createElement(tag);
		if (className) {
			node.className = className;
		}
		if (html !== undefined) {
			node.innerHTML = html;
		}
		return node;
	}

	function toast(message) {
		if (!message) {
			return;
		}
		if (!toastEl) {
			toastEl = el('div', 'was-toast', '');
			toastEl.setAttribute('role', 'status');
			document.body.appendChild(toastEl);
		}
		toastEl.textContent = message;
		requestAnimationFrame(function () {
			toastEl.classList.add('is-on');
		});
		clearTimeout(toastTimer);
		toastTimer = setTimeout(function () {
			toastEl.classList.remove('is-on');
		}, 2600);
	}

	function debounce(fn, wait) {
		var timer = null;
		return function () {
			var args = arguments;
			var self = this;
			clearTimeout(timer);
			timer = setTimeout(function () {
				fn.apply(self, args);
			}, wait);
		};
	}

	function post(url, data) {
		var body = new FormData();
		Object.keys(data).forEach(function (key) {
			var value = data[key];
			if (Array.isArray(value)) {
				value.forEach(function (v) {
					body.append(key + '[]', v);
				});
			} else if (value !== undefined && value !== null) {
				body.append(key, value);
			}
		});
		return fetch(url, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (res) {
				return res.json().catch(function () {
					return { success: false, data: { message: 'bad_response' } };
				});
			});
	}

	/* ------------------------------------------------------------- add to cart */

	function addToCart(id, button) {
		var label = button.textContent;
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
				button.textContent = '✓';
				if (window.jQuery) {
					window.jQuery(document.body).trigger('wc_fragment_refresh');
					window.jQuery(document.body).trigger('added_to_cart', [res && res.fragments, res && res.cart_hash, window.jQuery(button)]);
				}
				toast((instanceOf(button) || {}).addedText || label);
			})
			.catch(function () {
				button.disabled = false;
				button.textContent = label;
			});
	}

	function instanceOf(node) {
		var root = node && node.closest('.wsp-ai-search');
		if (!root) {
			return null;
		}
		return root.__wspInstance || null;
	}

	/* ------------------------------------------------------- colour extraction */

	function extractColour(file) {
		return new Promise(function (resolve, reject) {
			var reader = new FileReader();
			reader.onerror = function () { reject(new Error('read')); };
			reader.onload = function () {
				var img = new Image();
				img.onerror = function () { reject(new Error('decode')); };
				img.onload = function () {
					try {
						var size = 64;
						var canvas = document.createElement('canvas');
						canvas.width = size;
						canvas.height = size;
						var ctx = canvas.getContext('2d', { willReadFrequently: true });
						ctx.drawImage(img, 0, 0, size, size);
						var data = ctx.getImageData(0, 0, size, size).data;
						var buckets = {};
						var best = null;
						for (var i = 0; i < data.length; i += 4) {
							var a = data[i + 3];
							if (a < 120) { continue; }
							var r = data[i], g = data[i + 1], b = data[i + 2];
							var max = Math.max(r, g, b);
							var min = Math.min(r, g, b);
							// Ignore near-white / near-black pixels: they are usually background.
							if (max > 240 && min > 232) { continue; }
							if (max < 26) { continue; }
							var key = (r >> 4) + '-' + (g >> 4) + '-' + (b >> 4);
							if (!buckets[key]) {
								buckets[key] = { n: 0, r: 0, g: 0, b: 0 };
							}
							var bucket = buckets[key];
							bucket.n += 1;
							bucket.r += r;
							bucket.g += g;
							bucket.b += b;
							if (!best || bucket.n > best.n) {
								best = bucket;
							}
						}
						if (!best || !best.n) {
							reject(new Error('empty'));
							return;
						}
						resolve({
							r: Math.round(best.r / best.n),
							g: Math.round(best.g / best.n),
							b: Math.round(best.b / best.n),
							preview: img.src
						});
					} catch (err) {
						reject(err);
					}
				};
				img.src = reader.result;
			};
			reader.readAsDataURL(file);
		});
	}

	/* ------------------------------------------------------------- the widget */

	function Widget(root) {
		this.root = root;
		this.cfg = {};
		try {
			this.cfg = JSON.parse(root.getAttribute('data-wsp-ai-search') || '{}') || {};
		} catch (err) {
			this.cfg = {};
		}
		this.strings = this.cfg.strings || {};
		this.input = root.querySelector('.was-input');
		this.panel = root.querySelector('.was-panel');
		this.results = root.querySelector('.was-results');
		this.head = root.querySelector('.was-panel-head');
		this.clear = root.querySelector('.was-clear');
		this.voice = root.querySelector('.was-voice');
		this.vision = root.querySelector('.was-vision');
		this.file = root.querySelector('.was-vision-file');
		this.spinner = root.querySelector('.was-spinner');
		this.popular = root.querySelector('.was-popular');
		this.chips = root.querySelector('.was-chips');
		this.foot = root.querySelector('.was-foot');
		this.viewAll = root.querySelector('.was-view-all');
		this.veil = root.querySelector('.was-vision-veil');
		this.items = [];
		this.active = -1;
		this.seq = 0;
		this.lastQuery = '';
		this.visual = null;
		this.abort = null;
		this.addedText = this.strings.added || 'Added to cart';

		if (!this.input || !this.panel) {
			return;
		}

		this.root.__wspInstance = this;
		this.bind();
		this.renderPopular(this.cfg.popularTerms || []);
	}

	Widget.prototype.bind = function () {
		var self = this;

		this.run = debounce(function () {
			self.search();
		}, Math.max(90, parseInt(this.cfg.debounce, 10) || 260));

		this.input.addEventListener('input', function () {
			var value = self.input.value.trim();
			if (self.clear) {
				self.clear.hidden = value.length === 0;
			}
			if (value.length < (parseInt(self.cfg.minChars, 10) || 2)) {
				self.close();
				self.renderPopular(self.cfg.popularTerms || []);
				return;
			}
			self.open();
			self.showSkeleton();
			self.run();
		});

		this.input.addEventListener('focus', function () {
			if (self.input.value.trim().length >= 2 && self.results.children.length) {
				self.open();
			}
		});

		this.input.addEventListener('keydown', function (event) {
			if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
				event.preventDefault();
				self.move(event.key === 'ArrowDown' ? 1 : -1);
			} else if (event.key === 'Enter') {
				if (self.active > -1 && self.items[self.active]) {
					event.preventDefault();
					var item = self.items[self.active];
					window.location.href = item.url || ('?s=' + encodeURIComponent(self.input.value) + '&post_type=product');
				} else if (self.input.value.trim()) {
					event.preventDefault();
					self.goToResults();
				}
			} else if (event.key === 'Escape') {
				self.close();
				self.input.blur();
			}
		});

		document.addEventListener('click', function (event) {
			if (!self.root.contains(event.target)) {
				self.close();
			}
		});

		if (this.clear) {
			this.clear.addEventListener('click', function () {
				self.input.value = '';
				self.clear.hidden = true;
				self.close();
				self.input.focus();
			});
		}

		this.results.addEventListener('click', function (event) {
			var fix = event.target.closest('.was-fix');
			if (fix) {
				event.preventDefault();
				self.input.value = fix.getAttribute('data-query') || '';
				self.clear.hidden = false;
				self.search();
				return;
			}
			var add = event.target.closest('.was-add');
			if (add) {
				event.preventDefault();
				event.stopPropagation();
				addToCart(parseInt(add.getAttribute('data-id'), 10), add);
				return;
			}
			var item = event.target.closest('.was-item');
			if (item) {
				var index = parseInt(item.getAttribute('data-index'), 10);
				if (self.items[index] && self.items[index].url) {
					window.location.href = self.items[index].url;
				}
			}
		});

		this.results.addEventListener('mousemove', function (event) {
			var item = event.target.closest('.was-item');
			if (!item) {
				return;
			}
			var index = parseInt(item.getAttribute('data-index'), 10);
			if (index !== self.active) {
				self.setActive(index);
			}
		});

		if (this.chips) {
			this.chips.addEventListener('click', function (event) {
				var chip = event.target.closest('.was-chip');
				if (!chip) {
					return;
				}
				self.input.value = chip.textContent;
				if (self.clear) {
					self.clear.hidden = false;
				}
				self.search();
				self.input.focus();
			});
		}

		if (this.voice) {
			this.bindVoice();
		}

		if (this.vision && this.file) {
			this.vision.addEventListener('click', function () {
				self.file.click();
			});
			this.file.addEventListener('change', function () {
				if (self.file.files && self.file.files[0]) {
					self.visualSearch(self.file.files[0]);
				}
			});
		}

		if (this.veil) {
			this.veil.addEventListener('click', function (event) {
				if (event.target === self.veil || event.target.closest('.was-vision-close')) {
					self.veil.hidden = true;
				}
			});
		}
	};

	Widget.prototype.bindVoice = function () {
		var self = this;
		var Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;

		if (!Recognition) {
			this.voice.hidden = true;
			return;
		}

		this.voice.addEventListener('click', function () {
			var rec = new Recognition();
			rec.lang = self.cfg.lang || document.documentElement.lang || 'en-US';
			rec.interimResults = false;
			rec.maxAlternatives = 1;
			rec.continuous = false;

			rec.onstart = function () {
				self.voice.classList.add('is-listening');
				self.input.placeholder = self.strings.listening || 'Listening…';
				self.voice.setAttribute('aria-pressed', 'true');
			};
			rec.onerror = function () {
				self.voice.classList.remove('is-listening');
				self.voice.setAttribute('aria-pressed', 'false');
				toast(self.strings.voiceError || 'Voice search is unavailable.');
			};
			rec.onend = function () {
				self.voice.classList.remove('is-listening');
				self.voice.setAttribute('aria-pressed', 'false');
				self.input.placeholder = self.cfg.placeholder || '';
			};
			rec.onresult = function (event) {
				var transcript = '';
				for (var i = event.resultIndex; i < event.results.length; i += 1) {
					transcript += event.results[i][0].transcript;
				}
				transcript = transcript.trim();
				if (!transcript) {
					return;
				}
				self.input.value = transcript;
				if (self.clear) {
					self.clear.hidden = false;
				}
				self.search();
			};
			try {
				rec.start();
			} catch (err) {
				toast(self.strings.voiceError || 'Voice search is unavailable.');
			}
		});
	};

	Widget.prototype.visualSearch = function (file) {
		var self = this;
		if (this.veil) {
			this.veil.hidden = false;
			var text = this.veil.querySelector('.was-vision-text');
			var swatch = this.veil.querySelector('.was-vision-swatch');
			if (text) {
				text.textContent = this.strings.visionReady || 'Analysing image colours…';
			}
			if (swatch) {
				swatch.style.background = 'var(--was-soft)';
			}
		}

		extractColour(file).then(function (colour) {
			if (self.veil) {
				var sw = self.veil.querySelector('.was-vision-swatch');
				if (sw) {
					sw.style.background = 'rgb(' + colour.r + ',' + colour.g + ',' + colour.b + ')';
				}
			}
			self.visual = colour;
			var words = (self.input.value || '').trim();

			return post(self.cfg.ajaxUrl, {
				action: self.cfg.visualAction,
				nonce: self.cfg.nonce,
				r: colour.r,
				g: colour.g,
				b: colour.b,
				words: words.slice(0, 120)
			});
		}).then(function (res) {
			if (self.veil) {
				self.veil.hidden = true;
			}
			if (self.file) {
				self.file.value = '';
			}
			if (!res || !res.success) {
				toast((res && res.data && res.data.message) || self.strings.visionError || 'Image search failed.');
				return;
			}
			var data = res.data || {};
			self.open();
			self.head.hidden = false;
			self.head.innerHTML = '';

			var dot = el('span', 'was-item-dot');
			dot.style.cssText = 'width:12px;height:12px;border-radius:50%;display:inline-block;margin-inline-end:7px;box-shadow:inset 0 0 0 1px rgba(0,0,0,.12);background:rgb(' + colour.r + ',' + colour.g + ',' + colour.b + ')';

			var title = el('b');
			title.appendChild(dot);
			title.appendChild(document.createTextNode(data.color && data.color.label ? data.color.label : ''));
			self.head.appendChild(title);

			var meta = el('span');
			meta.textContent = (data.items || []).length + ' ' + (self.strings.resultsFor || 'results');
			self.head.appendChild(meta);

			self.renderItems(data.items || []);
		}).catch(function () {
			if (self.veil) {
				self.veil.hidden = true;
			}
			toast(self.strings.visionError || 'Image search failed.');
		});
	};

	Widget.prototype.search = function () {
		var self = this;
		var query = this.input.value.trim();

		if (query.length < (parseInt(this.cfg.minChars, 10) || 2)) {
			return;
		}

		this.lastQuery = query;
		var seq = ++this.seq;
		if (this.abort) {
			try { this.abort.abort(); } catch (err) { /* noop */ }
		}
		this.showSkeleton();

		post(this.cfg.ajaxUrl, {
			action: this.cfg.action,
			nonce: this.cfg.nonce,
			q: query,
			limit: this.cfg.limit || 8
		}).then(function (res) {
			if (seq !== self.seq) {
				return;
			}
			if (!res || !res.success) {
				self.renderEmpty((res && res.data && res.data.message) || self.strings.noResults);
				return;
			}
			self.render(res.data || {});
		}).catch(function () {
			if (seq === self.seq) {
				self.renderEmpty(self.strings.noResults);
			}
		});
	};

	Widget.prototype.render = function (data) {
		this.items = data.items || [];
		this.open();

		this.head.hidden = false;
		this.head.innerHTML = '';

		var left = el('span');
		if (data.summary) {
			left.textContent = data.summary;
		} else {
			var strong = el('b');
			strong.textContent = data.total || this.items.length;
			left.appendChild(strong);
			left.appendChild(document.createTextNode(' ' + (this.strings.resultsFor || 'results for') + ' “' + (data.query || this.input.value) + '”'));
		}
		this.head.appendChild(left);

		if (data.elapsed) {
			var speed = el('span');
			speed.textContent = data.elapsed + ' ms';
			this.head.appendChild(speed);
		}

		this.renderItems(this.items);

		if (this.viewAll && this.foot) {
			this.viewAll.textContent = this.strings.viewAll || 'View all results';
			this.viewAll.href = this.resultsUrl(this.input.value);
			this.foot.hidden = this.items.length === 0;
		}

		if (!this.items.length) {
			this.renderEmpty(this.strings.noResults, data.corrected);
		}
	};

	Widget.prototype.resultsUrl = function (query) {
		var url = new URL(window.location.href);
		url.search = '';
		url.searchParams.set('s', query);
		url.searchParams.set('post_type', 'product');
		return url.pathname + url.search;
	};

	Widget.prototype.renderItems = function (items) {
		var self = this;
		this.results.innerHTML = '';

		items.forEach(function (item, index) {
			var row = el('a', 'was-item');
			row.href = item.url || '#';
			row.setAttribute('data-index', index);
			row.setAttribute('role', 'option');
			row.setAttribute('aria-selected', 'false');

			var img = el('img', 'was-thumb');
			img.src = item.image || '';
			img.alt = '';
			img.loading = 'lazy';
			img.width = 56;
			img.height = 56;
			row.appendChild(img);

			var main = el('div', 'was-item-main');
			var title = el('span', 'was-title');
			if (item.is_best) {
				var best = el('span', 'was-reason');
				best.textContent = self.strings.semantic || 'AI pick';
				main.appendChild(best);
			}
			title.textContent = item.title || '';
			main.appendChild(title);

			var meta = el('span', 'was-meta');
			if (item.in_stock) {
				var stock = el('span', 'was-stock');
				var low = typeof item.stock_qty === 'number' && item.stock_qty !== null && item.stock_qty > 0 && item.stock_qty <= 5;
				stock.textContent = low
					? (self.strings.onlyLeft || 'Only a few left')
					: (self.strings.inStock || 'In stock');
				meta.appendChild(stock);
			} else {
				var out = el('span', 'was-stock is-out');
				out.textContent = self.strings.outOfStock || 'Out of stock';
				meta.appendChild(out);
			}
			if (item.on_sale) {
				var save = el('span', 'was-save');
				save.textContent = 'SALE';
				meta.appendChild(save);
			}
			if (item.rating > 0 && item.reviews > 0) {
				var rating = el('span');
				rating.textContent = '★ ' + Number(item.rating).toFixed(1) + ' (' + item.reviews + ')';
				meta.appendChild(rating);
			}
			if (self.cfg.showReasons && item.reason) {
				var reason = el('span', 'was-meta');
				reason.style.color = 'var(--was-accent)';
				reason.textContent = item.reason;
				main.appendChild(reason);
			}
			main.appendChild(meta);
			row.appendChild(main);

			var side = el('div', 'was-item-side');
			var price = el('span', 'was-price');
			price.innerHTML = item.price_html || '';
			side.appendChild(price);

			if (self.cfg.ajaxAdd && item.addable) {
				var add = el('button', 'was-add');
				add.type = 'button';
				add.setAttribute('data-id', item.id);
				add.textContent = (self.strings.addToCart || 'Add').replace(' to cart', '');
				side.appendChild(add);
			}
			row.appendChild(side);
			self.results.appendChild(row);
		});
	};

	Widget.prototype.showSkeleton = function () {
		this.open();
		if (!this.results.children.length) {
			this.results.innerHTML = '<div class="was-empty"><span class="was-spinner" style="display:inline-block"></span> ' +
				esc(this.strings.searching || 'Searching…') + '</div>';
		}
		if (this.spinner) {
			this.spinner.hidden = false;
		}
	};

	Widget.prototype.renderEmpty = function (message, corrected) {
		this.head.hidden = true;
		this.results.innerHTML = '';
		var box = el('div', 'was-empty');
		var text = el('span');
		text.textContent = message || this.strings.noResults || 'No results.';
		box.appendChild(text);

		if (corrected && corrected !== this.input.value) {
			var fix = el('button', 'was-fix');
			fix.type = 'button';
			fix.setAttribute('data-query', corrected);
			fix.textContent = '“' + corrected + '”';
			box.appendChild(document.createElement('br'));
			box.appendChild(fix);
		}
		this.results.appendChild(box);
		if (this.spinner) {
			this.spinner.hidden = true;
		}
		if (this.foot) {
			this.foot.hidden = true;
		}
		this.open();
	};

	Widget.prototype.renderPopular = function (terms) {
		if (!this.chips) {
			return;
		}
		this.chips.innerHTML = '';
		(terms || []).forEach(function (term) {
			var chip = el('button', 'was-chip');
			chip.type = 'button';
			chip.textContent = term;
			this.chips.appendChild(chip);
		}, this);
		if (this.popular) {
			this.popular.hidden = !(terms && terms.length);
		}
	};

	Widget.prototype.open = function () {
		if (this.panel) {
			this.panel.hidden = false;
		}
	};

	Widget.prototype.close = function () {
		if (this.panel) {
			this.panel.hidden = true;
		}
		this.active = -1;
	};

	Widget.prototype.move = function (delta) {
		if (!this.items.length) {
			return;
		}
		var next = this.active + delta;
		if (next < 0) {
			next = this.items.length - 1;
		}
		if (next >= this.items.length) {
			next = 0;
		}
		this.setActive(next);
	};

	Widget.prototype.setActive = function (index) {
		var rows = this.results.querySelectorAll('.was-item');
		rows.forEach(function (row, i) {
			row.classList.toggle('is-active', i === index);
			row.setAttribute('aria-selected', i === index ? 'true' : 'false');
			if (i === index) {
				row.style.background = 'var(--was-soft)';
				if (row.scrollIntoView) {
					row.scrollIntoView({ block: 'nearest' });
				}
			} else {
				row.style.background = '';
			}
		});
		this.active = index;
	};

	Widget.prototype.goToResults = function () {
		window.location.href = this.resultsUrl(this.input.value.trim());
	};

	/* ------------------------------------------------------------------- boot */

	function boot() {
		var nodes = document.querySelectorAll('[data-wsp-ai-search]');
		Array.prototype.forEach.call(nodes, function (node) {
			if (node.__wspInstance) {
				return;
			}
			var widget = new Widget(node);
			if (widget.input) {
				instances.push(widget);
			}
		});
	}

	window.WSPAISearch = { boot: boot, instances: instances };

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', boot);
	} else {
		boot();
	}

	// Elementor editor / AJAX-loaded content.
	if (window.jQuery) {
		window.jQuery(window).on('elementor/frontend/init', function () {
			if (window.elementorFrontend && window.elementorFrontend.hooks) {
				window.elementorFrontend.hooks.addAction('frontend/element_ready/wsp_ai_search.default', function () {
					boot();
				});
			}
		});
	}
})();

/* ---------------------------------------------------------------------------
 * Auto-placed search overlay.
 *
 * The search widget already knows how to search; this only owns open/close,
 * focus and the "/" shortcut. Kept separate so the widget can be embedded via
 * shortcode without dragging overlay behaviour along with it.
 * ------------------------------------------------------------------------- */
(function () {
	'use strict';

	function init() {
		var root = document.querySelector('[data-wsp-as-overlay]');
		if (!root || root.dataset.wspOvBound === '1') {
			return;
		}
		root.dataset.wspOvBound = '1';

		var trigger = root.querySelector('.wsp-as-ov-trigger');
		var sheet = root.querySelector('.wsp-as-ov-sheet');
		var veil = root.querySelector('.wsp-as-ov-veil');
		var close = root.querySelector('.wsp-as-ov-close');
		var input = root.querySelector('.was-input');
		var lastFocus = null;

		if (!trigger || !sheet || !veil) {
			return;
		}

		function open() {
			lastFocus = document.activeElement;
			veil.hidden = false;
			sheet.hidden = false;
			document.body.classList.add('wsp-as-ov-open');
			trigger.setAttribute('aria-expanded', 'true');
			if (input) {
				// Wait a frame so the sheet is laid out before focusing,
				// otherwise iOS refuses to raise the keyboard.
				window.requestAnimationFrame(function () {
					input.focus();
					if (input.value) {
						input.dispatchEvent(new Event('input', { bubbles: true }));
					}
				});
			}
		}

		function shut() {
			veil.hidden = true;
			sheet.hidden = true;
			document.body.classList.remove('wsp-as-ov-open');
			trigger.setAttribute('aria-expanded', 'false');
			if (lastFocus && typeof lastFocus.focus === 'function') {
				lastFocus.focus();
			}
		}

		trigger.addEventListener('click', open);
		if (close) {
			close.addEventListener('click', shut);
		}
		veil.addEventListener('click', shut);

		document.addEventListener('keydown', function (event) {
			var typing = event.target && (
				/^(INPUT|TEXTAREA|SELECT)$/.test(event.target.tagName) ||
				event.target.isContentEditable
			);

			if (event.key === '/' && !typing && sheet.hidden) {
				event.preventDefault();
				open();
				return;
			}
			if (event.key === 'Escape' && !sheet.hidden) {
				event.preventDefault();
				shut();
			}
		});

		// Keep keyboard focus inside the dialog while it is open.
		sheet.addEventListener('keydown', function (event) {
			if (event.key !== 'Tab') {
				return;
			}
			var focusable = sheet.querySelectorAll(
				'a[href], button:not([disabled]), input:not([type="hidden"]):not([disabled]), [tabindex]:not([tabindex="-1"])'
			);
			if (!focusable.length) {
				return;
			}
			var first = focusable[0];
			var last = focusable[focusable.length - 1];
			if (event.shiftKey && document.activeElement === first) {
				event.preventDefault();
				last.focus();
			} else if (!event.shiftKey && document.activeElement === last) {
				event.preventDefault();
				first.focus();
			}
		});
	}

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
})();
