/**
 * Veltron Commerce standalone showcase: responsive grid, accessible carousel, AJAX tabs and 3D tilt.
 * No jQuery, Swiper or other frontend dependency.
 */
(function () {
	'use strict';

	function getConfig(root) {
		var sc = window.AuraShopShowcaseConfig || {};
		var as = window.AuraShopConfig || {};
		var endpoint = (root && root.getAttribute && root.getAttribute('data-as-endpoint')) || '';
		return {
			ajaxUrl: sc.ajaxUrl || as.ajaxUrl || endpoint || '',
			nonce: sc.nonce || as.nonce || '',
			lang: sc.lang || as.lang || '',
			strings: sc.strings || as.i18n || {}
		};
	}

	function parseJSON(value, fallback) {
		try { return value ? JSON.parse(value) : fallback; } catch (e) { return fallback; }
	}

	function clamp(value, min, max) {
		return Math.min(max, Math.max(min, value));
	}

	function formatNumber(value) {
		var text = String(value);
		if ((getConfig().lang || '') === 'fa') {
			var fa = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
			text = text.replace(/[0-9]/g, function (digit) { return fa[Number(digit)]; });
		}
		return text;
	}

	function Showcase(root) {
		this.root = root;
		this.track = root.querySelector('[data-as-showcase-track]');
		this.settingsRaw = root.getAttribute('data-as-showcase-settings') || '{}';
		this.settings = parseJSON(this.settingsRaw, {});
		this.signature = root.getAttribute('data-as-showcase-signature') || '';
		this.config = parseJSON(root.getAttribute('data-as-showcase-config'), {});
		this.slides = [];
		this.current = 0;
		this.visible = 1;
		this.maxIndex = 0;
		this.stepSize = 1;
		this.animationFrame = 0;
		this.scrollFrame = 0;
		this.autoplayTimer = 0;
		this.abortController = null;
		this.requestSerial = 0;
		this.paused = false;
		this.inView = true;
		this.isRtl = getComputedStyle(root).direction === 'rtl';
		this.reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
		this.paginationSignature = '';
		this.drag = null;
		this.catDrag = null;
		this.catScrollFrame = 0;
		this.destroyed = false;
		this.categoryCache = {};
		this.prefetchInFlight = {};
		var activeTab = root.querySelector('[data-as-showcase-category].is-active');
		this.activeCategory = activeTab ? (activeTab.getAttribute('data-as-showcase-category') || '0') : '0';
		this.catWrap = root.querySelector('[data-as-showcase-categories-wrap]');
		this.catNav = root.querySelector('[data-as-showcase-categories]');
		if (!this.track) { return; }
		if (this.config.layout === 'carousel') {
			var snap = this.config.snap || 'mandatory';
			this.track.style.scrollSnapType = 'none' === snap ? 'none' : 'x ' + snap;
		}
		// Snapshot initial SSR slides under the initial active category for instant 0ms back-navigation.
		try {
			var initSlides = Array.prototype.slice.call(this.track.querySelectorAll('[data-as-showcase-slide]'));
			if (initSlides.length) {
				var snapHtml = initSlides.map(function (el) { return el.outerHTML; }).join('');
				this.categoryCache[this.activeCategory] = { html: snapHtml, count: initSlides.length };
			}
		} catch (e) {}
		this.bind();
		this.bindCategoryNav();
		this.setupCards();
		this.observe();
		this.updateLayout();
		this.restartAutoplay();
		this.scheduleInitialPrefetch();
		root.classList.add('is-showcase-ready');
	}

	Showcase.prototype.bind = function () {
		var self = this;
		this.root.addEventListener('click', function (event) {
			var prev = event.target.closest('[data-as-showcase-prev]');
			var next = event.target.closest('[data-as-showcase-next]');
			var dot = event.target.closest('[data-as-showcase-dot]');
			var category = event.target.closest('[data-as-showcase-category]');
			if (prev && self.root.contains(prev)) {
				event.preventDefault(); self.next(-1, true); return;
			}
			if (next && self.root.contains(next)) {
				event.preventDefault(); self.next(1, true); return;
			}
			if (dot && self.root.contains(dot)) {
				event.preventDefault(); self.goTo(Number(dot.getAttribute('data-as-showcase-dot')) || 0, true, true); return;
			}
			if (category && self.root.contains(category) && category.tagName === 'BUTTON') {
				event.preventDefault(); self.filterCategory(category); return;
			}
		});

		// Instant hover/touch-start prefetch for zero-wait category switching.
		this.root.addEventListener('pointerenter', function (event) {
			var target = event.target;
			if (target && target.nodeType === 1 && target.matches && target.matches('[data-as-showcase-category]') && target.tagName === 'BUTTON' && self.root.contains(target)) {
				self.prefetchCategory(target.getAttribute('data-as-showcase-category') || '0');
			}
		}, true);

		this.track.addEventListener('scroll', function () {
			if (self.scrollFrame || self.animationFrame) { return; }
			self.scrollFrame = requestAnimationFrame(function () {
				self.scrollFrame = 0;
				if (self.animationFrame) { return; }
				if (!self.drag || !self.drag.moved) {
					self.current = self.nearestIndex();
				}
				self.updateUI();
			});
		}, { passive: true });

		this.track.addEventListener('keydown', function (event) {
			if (!self.config.keyboard || self.config.layout !== 'carousel') { return; }
			var nextKey = self.isRtl ? 'ArrowLeft' : 'ArrowRight';
			var prevKey = self.isRtl ? 'ArrowRight' : 'ArrowLeft';
			if (event.key === nextKey) { event.preventDefault(); self.next(1, true); }
			if (event.key === prevKey) { event.preventDefault(); self.next(-1, true); }
			if (event.key === 'Home') { event.preventDefault(); self.goTo(0, true, true); }
			if (event.key === 'End') { event.preventDefault(); self.goTo(self.maxIndex, true, true); }
		});

		if (this.config.pauseOnHover) {
			this.root.addEventListener('mouseenter', function () { self.paused = true; });
			this.root.addEventListener('mouseleave', function () { self.paused = false; });
			this.root.addEventListener('focusin', function () { self.paused = true; });
			this.root.addEventListener('focusout', function (event) {
				if (!self.root.contains(event.relatedTarget)) { self.paused = false; }
			});
		}

		document.addEventListener('visibilitychange', function () {
			if (document.hidden) { self.stopAnimation(); }
		});
		this.bindDrag();
	};

	Showcase.prototype.observe = function () {
		var self = this;
		if (window.ResizeObserver) {
			this.resizeObserver = new ResizeObserver(function () { self.updateLayout(); });
			this.resizeObserver.observe(this.root);
		} else {
			this.resizeHandler = function () { self.updateLayout(); };
			window.addEventListener('resize', this.resizeHandler, { passive: true });
		}
		if (window.IntersectionObserver) {
			this.intersectionObserver = new IntersectionObserver(function (entries) {
				self.inView = !!(entries[0] && entries[0].isIntersecting);
			}, { rootMargin: '120px' });
			this.intersectionObserver.observe(this.root);
		}
	};

	Showcase.prototype.setupCards = function () {
		var self = this;
		// Swatches are already in their final server-rendered location; no layout reads
		// or DOM reparenting on startup or after an AJAX filter.
		if (this.config.tilt && !this.reduceMotion) {
			this.root.querySelectorAll('.as-product-card').forEach(function (card) { self.bindTilt(card); });
		}
		this.setupSwatchRows();
	};

	/* v4.3.0 — one-line swipeable swatch rows: width = N visible swatches, drag / swipe for the rest. */
	Showcase.prototype.setupSwatchRows = function () {
		var self = this;
		var rows = Array.prototype.slice.call(this.root.querySelectorAll('.as-card-swatches.as-swatches-scroll'));
		if (!rows.length) { return; }
		var fresh = false;
		rows.forEach(function (row) {
			if (row._auraSwatchScroll) { return; }
			fresh = true;
			row._auraSwatchScroll = true;
			row.addEventListener('scroll', function () { self.updateSwatchFade(row); }, { passive: true });
			var drag = null;
			row.addEventListener('pointerdown', function (event) {
				event.stopPropagation(); // never start the product-carousel drag from here
				if (event.pointerType !== 'mouse' || event.button !== 0) { return; }
				drag = { x: event.clientX, left: row.scrollLeft, moved: false, id: event.pointerId };
			});
			row.addEventListener('pointermove', function (event) {
				if (!drag) { return; }
				var dx = event.clientX - drag.x;
				if (!drag.moved && Math.abs(dx) > 5) {
					drag.moved = true;
					row.classList.add('is-dragging');
					try { row.setPointerCapture(drag.id); } catch (e) {}
				}
				if (drag.moved) { row.scrollLeft = drag.left - dx; }
			});
			var finish = function () {
				if (!drag) { return; }
				var moved = drag.moved;
				drag = null;
				row.classList.remove('is-dragging');
				if (moved) {
					row.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); }, { capture: true, once: true });
				}
			};
			row.addEventListener('pointerup', finish);
			row.addEventListener('pointercancel', finish);
		});
		// Re-fit only when the widget width changed or new rows arrived.
		var width = this.root.clientWidth;
		if (!fresh && width === this._swatchFitWidth) { return; }
		this._swatchFitWidth = width;
		if (this._swatchFitFrame) { cancelAnimationFrame(this._swatchFitFrame); }
		this._swatchFitFrame = requestAnimationFrame(function () {
			self._swatchFitFrame = 0;
			self.fitSwatchRows(rows);
		});
	};

	// write (reset) -> read (measure) -> write (apply): three phases = ONE layout for every row.
	Showcase.prototype.fitSwatchRows = function (rows) {
		var plan = [];
		rows.forEach(function (row) { row.style.maxWidth = ''; });
		rows.forEach(function (row) {
			var visible = parseInt(row.getAttribute('data-as-visible'), 10) || 0;
			var items = [];
			for (var i = 0; i < row.children.length; i++) {
				if (row.children[i].classList.contains('as-card-swatch')) { items.push(row.children[i]); }
			}
			var width = 0;
			if (visible > 0 && items.length > visible) {
				var a = items[0].getBoundingClientRect();
				var b = items[visible - 1].getBoundingClientRect();
				if (a.width > 0 && b.width > 0) { width = Math.ceil(Math.max(a.right, b.right) - Math.min(a.left, b.left) + 10); }
			}
			plan.push(width);
		});
		rows.forEach(function (row, i) { if (plan[i] > 0) { row.style.maxWidth = plan[i] + 'px'; } });
		var self = this;
		requestAnimationFrame(function () { rows.forEach(function (row) { self.updateSwatchFade(row); }); });
	};

	Showcase.prototype.updateSwatchFade = function (row) {
		var max = row.scrollWidth - row.clientWidth;
		var fl = 0, fr = 0;
		if (max > 2) {
			var rtl = window.getComputedStyle(row).direction === 'rtl';
			var off = rtl ? (max + row.scrollLeft) : row.scrollLeft; // physical distance from the left edge
			fl = off > 2 ? 16 : 0;
			fr = off < max - 2 ? 16 : 0;
		}
		if (row._fl === fl && row._fr === fr) { return; }
		row._fl = fl; row._fr = fr;
		row.style.setProperty('--as-fl', fl + 'px');
		row.style.setProperty('--as-fr', fr + 'px');
		row.classList.toggle('has-fade', fl > 0 || fr > 0);
	};

	Showcase.prototype.bindTilt = function (card) {
		if (card._auraShowcaseTilt || !window.matchMedia || !window.matchMedia('(hover: hover) and (pointer: fine)').matches) { return; }
		card._auraShowcaseTilt = true;
		var frame = 0;
		var strength = Number(this.config.tiltStrength) || 7;
		card.addEventListener('pointermove', function (event) {
			if (frame) { cancelAnimationFrame(frame); }
			frame = requestAnimationFrame(function () {
				var rect = card.getBoundingClientRect();
				var x = clamp((event.clientX - rect.left) / rect.width, 0, 1);
				var y = clamp((event.clientY - rect.top) / rect.height, 0, 1);
				card.style.setProperty('--as-sc-ry', ((x - 0.5) * strength * 2).toFixed(2) + 'deg');
				card.style.setProperty('--as-sc-rx', ((0.5 - y) * strength * 2).toFixed(2) + 'deg');
				card.style.setProperty('--as-sc-shine-x', (x * 100).toFixed(1) + '%');
				card.style.setProperty('--as-sc-shine-y', (y * 100).toFixed(1) + '%');
			});
		}, { passive: true });
		card.addEventListener('pointerleave', function () {
			if (frame) { cancelAnimationFrame(frame); frame = 0; }
			card.style.setProperty('--as-sc-rx', '0deg');
			card.style.setProperty('--as-sc-ry', '0deg');
			card.style.setProperty('--as-sc-shine-x', '50%');
			card.style.setProperty('--as-sc-shine-y', '20%');
		});
	};

	Showcase.prototype.bindDrag = function () {
		var self = this;
		this.track.addEventListener('pointerdown', function (event) {
			if (!self.config.drag || self.config.layout !== 'carousel' || event.pointerType !== 'mouse' || event.button !== 0) { return; }
			if (event.target.closest('a,button,input,select,textarea,label')) { return; }
			self.stopAnimation();
			self.drag = { x: event.clientX, scroll: self.getPhysicalScroll(), moved: false };
			self.track.classList.add('is-dragging');
			try { self.track.setPointerCapture(event.pointerId); } catch (e) {}
		});
		this.track.addEventListener('pointermove', function (event) {
			if (!self.drag) { return; }
			var distance = event.clientX - self.drag.x;
			if (Math.abs(distance) > 4) { self.drag.moved = true; }
			if (self.drag.moved) {
				event.preventDefault();
				self.setPhysicalScroll(self.drag.scroll - distance);
			}
		});
		function finish(event) {
			if (!self.drag) { return; }
			var moved = self.drag.moved;
			self.drag = null;
			self.track.classList.remove('is-dragging');
			try { self.track.releasePointerCapture(event.pointerId); } catch (e) {}
			if (moved) {
				self.current = self.nearestIndex();
				if (!self.config.freeScroll) { self.goTo(self.current, true, false); }
				self.track.addEventListener('click', function (clickEvent) {
					clickEvent.preventDefault(); clickEvent.stopPropagation();
				}, { capture: true, once: true });
			}
		}
		this.track.addEventListener('pointerup', finish);
		this.track.addEventListener('pointercancel', finish);
	};

	Showcase.prototype.bindCategoryNav = function () {
		var self = this;
		var nav = this.catNav;
		if (!nav) { return; }

		// Never let native browser link/image ghost-drag hijack desktop mouse dragging.
		nav.addEventListener('dragstart', function (event) { event.preventDefault(); });

		nav.addEventListener('scroll', function () {
			if (self.catScrollFrame) { return; }
			self.catScrollFrame = requestAnimationFrame(function () {
				self.catScrollFrame = 0;
				self.updateCategoryNavEdges();
			});
		}, { passive: true });

		// Desktop mouse wheel horizontal scrolling across overflowing category tabs (LTR + RTL safe).
		nav.addEventListener('wheel', function (event) {
			if (event.ctrlKey || nav.scrollWidth <= nav.clientWidth + 2) { return; }
			if (Math.abs(event.deltaY) <= Math.abs(event.deltaX) || event.deltaY === 0) { return; }
			var delta = event.deltaY;
			if (event.deltaMode === 1) { delta *= 16; }
			else if (event.deltaMode === 2) { delta *= (nav.clientWidth || 300); }
			var prevBehavior = nav.style.scrollBehavior;
			nav.style.scrollBehavior = 'auto';
			var before = nav.scrollLeft;
			nav.scrollLeft = before + (self.isRtl ? -delta : delta);
			var moved = Math.abs(nav.scrollLeft - before) >= 0.5;
			if (!moved && self.isRtl) {
				nav.scrollLeft = before + delta;
				moved = Math.abs(nav.scrollLeft - before) >= 0.5;
			}
			nav.style.scrollBehavior = prevBehavior;
			if (moved) {
				event.preventDefault();
				self.updateCategoryNavEdges();
			}
		}, { passive: false });

		// Desktop click-and-drag horizontal scrolling on the category tabs bar.
		var onMove = function (event) {
			var d = self.catDrag;
			if (!d) { return; }
			var dx = event.clientX - d.x;
			if (!d.moved && Math.abs(dx) > 5) {
				d.moved = true;
				nav.classList.add('is-dragging');
			}
			if (d.moved) {
				event.preventDefault();
				nav.scrollLeft = d.left - dx;
				self.updateCategoryNavEdges();
			}
		};
		var onEnd = function () {
			window.removeEventListener('pointermove', onMove);
			window.removeEventListener('pointerup', onEnd);
			window.removeEventListener('pointercancel', onEnd);
			var d = self.catDrag;
			if (!d) { return; }
			var moved = d.moved;
			self.catDrag = null;
			nav.classList.remove('is-dragging');
			if (moved) {
				var suppressClick = function (e) { e.preventDefault(); e.stopPropagation(); };
				nav.addEventListener('click', suppressClick, { capture: true, once: true });
				window.setTimeout(function () { nav.removeEventListener('click', suppressClick, { capture: true }); }, 90);
			}
		};
		nav.addEventListener('pointerdown', function (event) {
			if (event.pointerType !== 'mouse' || event.button !== 0) { return; }
			if (nav.scrollWidth <= nav.clientWidth + 2) { return; }
			self.catDrag = { x: event.clientX, left: nav.scrollLeft, moved: false };
			window.addEventListener('pointermove', onMove, { passive: false });
			window.addEventListener('pointerup', onEnd);
			window.addEventListener('pointercancel', onEnd);
		});

		if (this.catWrap) {
			this.catWrap.addEventListener('click', function (event) {
				var btn = event.target.closest('[data-as-cat-prev], [data-as-cat-next]');
				if (!btn || !self.catWrap.contains(btn)) { return; }
				event.preventDefault();
				var isNext = btn.hasAttribute('data-as-cat-next');
				var step = Math.max(160, Math.round((nav.clientWidth || 320) * 0.62));
				var signed = (isNext ? 1 : -1) * (self.isRtl ? -1 : 1) * step;
				if (nav.scrollBy) {
					nav.scrollBy({ left: signed, behavior: self.reduceMotion ? 'auto' : 'smooth' });
				} else {
					nav.scrollLeft += signed;
				}
			});
		}
		this.updateCategoryNavEdges();
	};

	Showcase.prototype.updateCategoryNavEdges = function () {
		var nav = this.catNav;
		if (!nav) { return; }
		var max = Math.max(0, nav.scrollWidth - nav.clientWidth);
		var isScrollable = max > 2;
		var sl = nav.scrollLeft;
		var off = this.isRtl ? (sl <= 0 ? -sl : (max - sl)) : sl;
		off = clamp(off, 0, max);
		var canPrev = isScrollable && off > 2;
		var canNext = isScrollable && off < max - 2;
		var fl = isScrollable ? (this.isRtl ? (canNext ? 22 : 0) : (canPrev ? 22 : 0)) : 0;
		var fr = isScrollable ? (this.isRtl ? (canPrev ? 22 : 0) : (canNext ? 22 : 0)) : 0;
		nav.classList.toggle('is-scrollable', isScrollable);
		nav.classList.toggle('can-scroll-prev', canPrev);
		nav.classList.toggle('can-scroll-next', canNext);
		nav.classList.toggle('has-fade', fl > 0 || fr > 0);
		nav.style.setProperty('--as-cat-fl', fl + 'px');
		nav.style.setProperty('--as-cat-fr', fr + 'px');
		if (this.catWrap) {
			this.catWrap.classList.toggle('is-scrollable', isScrollable);
			this.catWrap.classList.toggle('can-scroll-prev', canPrev);
			this.catWrap.classList.toggle('can-scroll-next', canNext);
			var prevBtn = this.catWrap.querySelector('[data-as-cat-prev]');
			var nextBtn = this.catWrap.querySelector('[data-as-cat-next]');
			if (prevBtn) { prevBtn.disabled = !canPrev; }
			if (nextBtn) { nextBtn.disabled = !canNext; }
		}
	};

	Showcase.prototype.getGap = function () {
		var gap = parseFloat(getComputedStyle(this.track).columnGap);
		return isNaN(gap) ? 0 : gap;
	};

	Showcase.prototype.updateLayout = function () {
		if (this.destroyed || !this.track) { return; }
		this.updateCategoryNavEdges();
		this.slides = Array.prototype.slice.call(this.track.querySelectorAll('[data-as-showcase-slide]'));
		if (this.config.layout !== 'carousel') {
			this.root.classList.remove('as-showcase-has-peek');
			this.track.style.removeProperty('--as-sc-slide-size');
			this.stopAutoplay();
			this.setupCards();
			return;
		}
		var gap = this.getGap();
		var visible;
		if (this.config.autoSlides) {
			var probeWidth = this.track.clientWidth || this.root.clientWidth;
			var minimum = Math.max(120, Number(this.config.minCardWidth) || 250);
			visible = Math.max(1, Math.floor((probeWidth + gap) / (minimum + gap)));
		} else {
			// Use the real Elementor container width, not only the browser viewport.
			var viewport = this.root.clientWidth || window.innerWidth || document.documentElement.clientWidth;
			var device = viewport <= 480 ? 'mobile' : (viewport <= 900 ? 'tablet' : 'desktop');
			visible = Number(this.config.slides && this.config.slides[device]) || 1;
		}
		visible = Math.max(1, visible);
		// Detect fractional slides (e.g. 1.5, 2.5) BEFORE measuring track width so edge-bleed applies accurately.
		var hasPeek = Math.abs(visible - Math.round(visible)) > 0.04;
		this.root.classList.toggle('as-showcase-has-peek', hasPeek);
		var width = this.track.clientWidth;
		if (!width) { return; }
		var basis = Math.max(80, (width - ((visible - 1) * gap)) / visible);
		this.track.style.setProperty('--as-sc-slide-size', basis.toFixed(3) + 'px');
		this.visible = visible;
		this.maxIndex = Math.max(0, this.slides.length - Math.floor(visible));
		this.current = clamp(this.current, 0, this.maxIndex);
		if (this.config.step === 'smooth') {
			this.stepSize = visible >= 3.4 ? 2 : 1;
		} else {
			this.stepSize = this.config.step === 'item' ? 1 : Math.max(1, Math.round(visible));
		}
		this.buildPagination();
		this.updateUI();
		this.setupCards();
	};

	Showcase.prototype.getPhysicalScroll = function () {
		var value = this.isRtl ? -this.track.scrollLeft : this.track.scrollLeft;
		return clamp(value, 0, Math.max(0, this.track.scrollWidth - this.track.clientWidth));
	};

	Showcase.prototype.setPhysicalScroll = function (value) {
		var max = Math.max(0, this.track.scrollWidth - this.track.clientWidth);
		value = clamp(value, 0, max);
		this.track.scrollLeft = this.isRtl ? -value : value;
	};

	Showcase.prototype.restoreSnapType = function () {
		if (!this.track || this.config.layout !== 'carousel') { return; }
		var snap = this.config.snap || 'proximity';
		this.track.style.scrollSnapType = 'none' === snap ? 'none' : 'x ' + snap;
	};

	Showcase.prototype.stopAnimation = function () {
		if (this.animationFrame) {
			cancelAnimationFrame(this.animationFrame);
			this.animationFrame = 0;
		}
		if (this.track) {
			this.track.classList.remove('is-animating');
			this.restoreSnapType();
		}
	};

	Showcase.prototype.animateTo = function (target) {
		var self = this;
		this.stopAnimation();
		var start = this.getPhysicalScroll();
		var baseSpeed = Number(this.config.speed);
		if (isNaN(baseSpeed)) { baseSpeed = 680; }
		var duration = this.reduceMotion ? 0 : (baseSpeed <= 0 ? 0 : clamp(baseSpeed, 420, 880));
		if (!duration || Math.abs(target - start) < 1) {
			this.setPhysicalScroll(target);
			this.current = this.nearestIndex();
			this.updateUI();
			return;
		}
		this.track.classList.add('is-animating');
		this.track.style.scrollSnapType = 'none';
		var started = 0;
		function tick(time) {
			if (!started) { started = time; }
			var progress = clamp((time - started) / duration, 0, 1);
			// Smooth luxury easeInOutCubic — zero abrupt snap jump on start or arrival.
			var eased = progress < 0.5
				? 4 * progress * progress * progress
				: 1 - (Math.pow(-2 * progress + 2, 3) / 2);
			self.setPhysicalScroll(start + ((target - start) * eased));
			if (progress < 1) {
				self.animationFrame = requestAnimationFrame(tick);
			} else {
				self.animationFrame = 0;
				self.setPhysicalScroll(target);
				self.current = self.nearestIndex();
				self.updateUI();
				requestAnimationFrame(function () {
					if (self.track) {
						self.track.classList.remove('is-animating');
						self.restoreSnapType();
					}
				});
			}
		}
		this.animationFrame = requestAnimationFrame(tick);
	};

	Showcase.prototype.goTo = function (index, animate, announce) {
		if (!this.slides.length || this.config.layout !== 'carousel') { return; }
		index = clamp(Math.round(index), 0, this.maxIndex);
		var slide = this.slides[index];
		if (!slide) { return; }
		var trackRect = this.track.getBoundingClientRect();
		var slideRect = slide.getBoundingClientRect();
		var delta = this.isRtl ? (trackRect.right - slideRect.right) : (slideRect.left - trackRect.left);
		if (this.config.center) { delta -= (trackRect.width - slideRect.width) / 2; }
		var target = this.getPhysicalScroll() + delta;
		this.current = index;
		if (animate === false || this.config.freeScroll) { this.setPhysicalScroll(target); this.updateUI(); }
		else { this.animateTo(target); }
		if (announce) { this.announce((index + 1) + ' / ' + this.slides.length); }
	};

	Showcase.prototype.nearestIndex = function () {
		if (!this.slides.length) { return 0; }
		var trackRect = this.track.getBoundingClientRect();
		var nearest = 0;
		var distance = Infinity;
		for (var i = 0; i < this.slides.length; i++) {
			var rect = this.slides[i].getBoundingClientRect();
			var delta = this.isRtl ? (trackRect.right - rect.right) : (rect.left - trackRect.left);
			if (this.config.center) { delta -= (trackRect.width - rect.width) / 2; }
			if (Math.abs(delta) < distance) { distance = Math.abs(delta); nearest = i; }
		}
		return clamp(nearest, 0, this.maxIndex);
	};

	Showcase.prototype.next = function (direction, announce) {
		if (!this.slides.length) { return; }
		var target = this.current + (direction * this.stepSize);
		if (target > this.maxIndex) { target = this.config.loop ? 0 : this.maxIndex; }
		if (target < 0) { target = this.config.loop ? this.maxIndex : 0; }
		this.goTo(target, true, announce);
	};

	Showcase.prototype.buildPagination = function () {
		if (this.config.pagination !== 'dots') { return; }
		var container = this.root.querySelector('[data-as-showcase-pagination]');
		if (!container) { return; }
		var signature = [this.slides.length, this.stepSize, this.maxIndex].join(':');
		if (signature === this.paginationSignature) { return; }
		this.paginationSignature = signature;
		container.innerHTML = '';
		var pages = this.slides.length ? Math.max(1, Math.ceil(this.slides.length / this.stepSize)) : 0;
		for (var i = 0; i < pages; i++) {
			var target = Math.min(i * this.stepSize, this.maxIndex);
			var button = document.createElement('button');
			button.type = 'button';
			button.className = 'as-btn-reset as-showcase-dot';
			button.setAttribute('data-as-showcase-dot', String(target));
			button.setAttribute('aria-label', formatNumber(i + 1) + ' / ' + formatNumber(pages));
			container.appendChild(button);
		}
	};

	Showcase.prototype.updateUI = function () {
		var noOverflow = this.slides.length <= Math.floor(this.visible);
		var loop = !!this.config.loop;
		var cur = this.current;
		var maxIdx = this.maxIndex;
		this.root.querySelectorAll('[data-as-showcase-prev]').forEach(function (prev) {
			prev.disabled = noOverflow || (!loop && cur <= 0);
		});
		this.root.querySelectorAll('[data-as-showcase-next]').forEach(function (next) {
			next.disabled = noOverflow || (!loop && cur >= maxIdx);
		});
		var activeTarget = this.maxIndex ? Math.min(Math.round(this.current / this.stepSize) * this.stepSize, this.maxIndex) : 0;
		this.root.querySelectorAll('[data-as-showcase-dot]').forEach(function (dot) {
			var active = Number(dot.getAttribute('data-as-showcase-dot')) === activeTarget;
			dot.classList.toggle('is-active', active);
			if (active) { dot.setAttribute('aria-current', 'true'); }
			else { dot.removeAttribute('aria-current'); }
		});
		var progress = this.root.querySelector('[data-as-showcase-progress]');
		if (progress) {
			var ratio = this.maxIndex ? this.current / this.maxIndex : 1;
			progress.style.transform = 'scaleX(' + clamp(ratio, 0, 1) + ')';
		}
		var fraction = this.root.querySelector('[data-as-showcase-fraction]');
		if (fraction) {
			fraction.textContent = formatNumber(this.slides.length ? this.current + 1 : 0) + ' / ' + formatNumber(this.slides.length);
		}
	};

	Showcase.prototype.restartAutoplay = function () {
		var self = this;
		this.stopAutoplay();
		if (!this.config.autoplay || this.config.layout !== 'carousel' || this.reduceMotion) { return; }
		this.autoplayTimer = window.setInterval(function () {
			if (self.paused || !self.inView || document.hidden || self.drag || self.root.classList.contains('is-loading')) { return; }
			if (self.slides.length <= Math.floor(self.visible)) { return; }
			self.next(1, false);
		}, Math.max(1000, Number(this.config.delay) || 4500));
	};

	Showcase.prototype.stopAutoplay = function () {
		if (this.autoplayTimer) { clearInterval(this.autoplayTimer); this.autoplayTimer = 0; }
	};

	Showcase.prototype.announce = function (message) {
		var status = this.root.querySelector('[data-as-showcase-status]');
		if (status) { status.textContent = formatNumber(message); }
	};

	Showcase.prototype.ensureSkeletonOverlay = function () {
		var shell = this.root.querySelector('.as-showcase-shell');
		if (!shell) { return null; }
		var overlay = shell.querySelector('[data-as-showcase-loader]');
		var isCarousel = this.config.layout === 'carousel';
		var count = isCarousel ? Math.max(2, Math.ceil(this.visible || 4) + 1) : Math.max(2, Math.min(8, this.slides.length || 4));
		var slideSize = this.track ? this.track.style.getPropertyValue('--as-sc-slide-size') : '';
		if (overlay) {
			if (slideSize) { overlay.style.setProperty('--as-sc-skel-slide', slideSize); }
			return overlay;
		}
		overlay = document.createElement('div');
		overlay.className = 'as-showcase-loader-overlay';
		overlay.setAttribute('data-as-showcase-loader', '1');
		overlay.setAttribute('aria-hidden', 'true');
		if (slideSize) { overlay.style.setProperty('--as-sc-skel-slide', slideSize); }
		var cards = '';
		for (var i = 0; i < count; i++) {
			cards += '<div class="as-sc-skel-card">'
				+ '<div class="as-sc-skel-media"></div>'
				+ '<div class="as-sc-skel-body">'
				+ '<div class="as-sc-skel-line is-title"></div>'
				+ '<div class="as-sc-skel-line is-short"></div>'
				+ '<div class="as-sc-skel-foot">'
				+ '<div class="as-sc-skel-line is-price"></div>'
				+ '<div class="as-sc-skel-btn"></div>'
				+ '</div>'
				+ '</div>'
				+ '</div>';
		}
		var bar = document.createElement('div');
		bar.className = 'as-sc-loader-bar';
		bar.appendChild(document.createElement('span'));
		var row = document.createElement('div');
		row.className = 'as-sc-skel-row' + (isCarousel ? ' is-carousel' : ' is-grid');
		row.innerHTML = cards;
		overlay.appendChild(bar);
		overlay.appendChild(row);
		shell.appendChild(overlay);
		return overlay;
	};

	Showcase.prototype.prefetchCategory = function (catId) {
		var self = this;
		if (!catId || catId === '0' || this.categoryCache[catId] || this.prefetchInFlight[catId] || !window.fetch || !window.FormData) { return; }
		var cfg = getConfig(this.root);
		var ajaxUrl = cfg.ajaxUrl;
		if (!ajaxUrl) { return; }
		var body = new FormData();
		body.append('action', 'aurashop_showcase_filter');
		body.append('nonce', cfg.nonce || '');
		body.append('lang', this.config.lang || cfg.lang || '');
		body.append('category_id', catId);
		body.append('settings', this.settingsRaw);
		body.append('signature', this.signature);
		this.prefetchInFlight[catId] = fetch(ajaxUrl, { method: 'POST', body: body, credentials: 'same-origin' })
			.then(function (r) { if (!r.ok) { throw new Error('HTTP ' + r.status); } return r.json(); })
			.then(function (res) {
				if (res && res.success && res.data && typeof res.data.html === 'string') {
					self.categoryCache[catId] = { html: res.data.html, count: res.data.count || 0 };
				}
			})
			.catch(function () {})
			.finally(function () { delete self.prefetchInFlight[catId]; });
	};

	Showcase.prototype.scheduleInitialPrefetch = function () {
		var self = this;
		var firstCat = this.root.querySelector('[data-as-showcase-category]:not(.is-active):not([data-as-showcase-category="0"])');
		if (!firstCat || firstCat.tagName !== 'BUTTON') { return; }
		var firstId = firstCat.getAttribute('data-as-showcase-category') || '';
		if (!firstId) { return; }
		var run = function () {
			if (!self.destroyed && self.inView) {
				self.prefetchCategory(firstId);
			}
		};
		if (window.requestIdleCallback) {
			window.requestIdleCallback(run, { timeout: 2200 });
		} else {
			window.setTimeout(run, 1400);
		}
	};

	Showcase.prototype.applyFilteredResult = function (catId, html, count, button) {
		var self = this;
		this.activeCategory = catId;
		this.track.classList.remove('is-revealing');
		this.track.innerHTML = html;
		this.root.querySelectorAll('[data-as-showcase-category]').forEach(function (item) {
			var active = item === button;
			item.classList.toggle('is-active', active);
			item.classList.remove('is-tab-loading');
			item.setAttribute('aria-pressed', active ? 'true' : 'false');
		});
		this.current = 0;
		this.paginationSignature = '';
		this.setPhysicalScroll(0);
		this.setupCards();
		this.updateLayout();
		this.goTo(0, false, false);
		this.restartAutoplay();
		if (!this.reduceMotion) {
			void this.track.offsetWidth;
			this.track.classList.add('is-revealing');
			window.setTimeout(function () {
				if (self.track) { self.track.classList.remove('is-revealing'); }
			}, 420);
		}
		var cfg = getConfig(this.root);
		this.announce(count + ' ' + ((cfg.strings && cfg.strings.products) || 'products'));
		this.root.dispatchEvent(new CustomEvent('aurashop:showcase:updated', { bubbles: true, detail: { count: count, categoryId: catId } }));
		document.dispatchEvent(new CustomEvent('aurashop:content_updated', { bubbles: true }));
		if (window.jQuery) { window.jQuery(document).trigger('aurashop_showcase_updated', [this.root]); }
	};

	Showcase.prototype.filterCategory = function (button) {
		var self = this;
		if (!window.fetch || !window.FormData) { return; }
		if (this.catNav && this.catNav.scrollWidth > this.catNav.clientWidth + 2 && button) {
			var navRect = this.catNav.getBoundingClientRect();
			var btnRect = button.getBoundingClientRect();
			var pad = 28;
			if (btnRect.left < navRect.left + pad && this.catNav.scrollBy) {
				this.catNav.scrollBy({ left: btnRect.left - navRect.left - pad, behavior: this.reduceMotion ? 'auto' : 'smooth' });
			} else if (btnRect.right > navRect.right - pad && this.catNav.scrollBy) {
				this.catNav.scrollBy({ left: btnRect.right - navRect.right + pad, behavior: this.reduceMotion ? 'auto' : 'smooth' });
			}
		}
		var catId = button.getAttribute('data-as-showcase-category') || '0';
		if (catId === this.activeCategory && !this.root.classList.contains('is-loading')) {
			return;
		}
		if (this.categoryCache[catId]) {
			var cached = this.categoryCache[catId];
			this.applyFilteredResult(catId, cached.html, cached.count, button);
			return;
		}
		var cfg = getConfig(this.root);
		var ajaxUrl = cfg.ajaxUrl;
		if (!ajaxUrl) { return; }
		if (this.abortController) { this.abortController.abort(); }
		var requestId = ++this.requestSerial;
		this.abortController = window.AbortController ? new AbortController() : null;
		this.stopAnimation();
		this.ensureSkeletonOverlay();
		this.root.querySelectorAll('[data-as-showcase-category]').forEach(function (item) {
			item.classList.toggle('is-tab-loading', item === button);
		});
		this.root.classList.add('is-loading');
		this.track.setAttribute('aria-busy', 'true');

		var waitPromise;
		if (this.prefetchInFlight[catId]) {
			waitPromise = this.prefetchInFlight[catId].then(function () {
				return self.categoryCache[catId] ? { success: true, data: self.categoryCache[catId] } : null;
			});
		} else {
			var body = new FormData();
			body.append('action', 'aurashop_showcase_filter');
			body.append('nonce', cfg.nonce || '');
			body.append('lang', this.config.lang || cfg.lang || '');
			body.append('category_id', catId);
			body.append('settings', this.settingsRaw);
			body.append('signature', this.signature);
			var options = { method: 'POST', body: body, credentials: 'same-origin' };
			if (this.abortController) { options.signal = this.abortController.signal; }
			waitPromise = fetch(ajaxUrl, options).then(function (response) {
				if (!response.ok) { throw new Error('HTTP ' + response.status); }
				return response.json();
			});
		}

		waitPromise.then(function (response) {
			if (requestId !== self.requestSerial) { return; }
			if (!response || !response.success || !response.data || typeof response.data.html !== 'string') {
				throw new Error('Invalid response');
			}
			self.categoryCache[catId] = { html: response.data.html, count: response.data.count || 0 };
			self.applyFilteredResult(catId, response.data.html, response.data.count || 0, button);
		}).catch(function (error) {
			if (error && error.name === 'AbortError') { return; }
			self.root.querySelectorAll('[data-as-showcase-category]').forEach(function (item) {
				item.classList.remove('is-tab-loading');
			});
			self.announce((cfg.strings && cfg.strings.error) || 'Could not load products. Please try again.');
		}).finally(function () {
			if (requestId === self.requestSerial) {
				self.root.classList.remove('is-loading');
				self.track.removeAttribute('aria-busy');
				self.root.querySelectorAll('[data-as-showcase-category]').forEach(function (item) {
					item.classList.remove('is-tab-loading');
				});
			}
		});
	};

	function init(root) {
		if (!root || root._auraShowcase) { return; }
		root._auraShowcase = new Showcase(root);
	}

	function initAll(scope) {
		(scope || document).querySelectorAll('[data-as-showcase-widget]').forEach(init);
	}

	function boot() { initAll(document); }
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', boot); }
	else { boot(); }

	var hooksRegistered = false;
	function registerElementorHooks() {
		if (hooksRegistered || !window.elementorFrontend || !window.elementorFrontend.hooks) { return; }
		hooksRegistered = true;
		var onReady = function ($scope) {
			initAll($scope && $scope[0] ? $scope[0] : document);
		};
		window.elementorFrontend.hooks.addAction('frontend/element_ready/aurashop_product_showcase.default', onReady);
		window.elementorFrontend.hooks.addAction('frontend/element_ready/aurashop_home_collections.default', onReady);
	}
	if (window.jQuery) { window.jQuery(window).on('elementor/frontend/init', registerElementorHooks); }
	registerElementorHooks();
})();
