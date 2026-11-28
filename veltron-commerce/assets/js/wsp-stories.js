/**
 * Shoppable stories — viewer.
 *
 * Renders the rail state (seen rings), a full-screen viewer with segmented
 * progress, auto-advance per slide, keyboard/swipe navigation and per-slide
 * product cards with a one-tap add-to-cart.
 *
 * @package WSP_Elementor_Product
 */
(function () {
	'use strict';

	var root = document.querySelector('.wsp-stories');
	if (!root) {
		return;
	}

	var cfg = {};
	try {
		cfg = JSON.parse(root.getAttribute('data-wsp-stories') || '{}') || {};
	} catch (err) {
		return;
	}

	var sets = Array.isArray(cfg.sets) ? cfg.sets : [];
	var i18n = cfg.i18n || {};
	var viewer = root.querySelector('.wsp-story-viewer');
	var stage = root.querySelector('.wsp-story-stage');
	var progress = root.querySelector('.wsp-story-progress');
	var frame = root.querySelector('.wsp-story-frame');

	if (!viewer || !stage || !sets.length) {
		return;
	}

	var seenKey = 'wsp_stories_seen';
	var seen = {};
	try {
		seen = JSON.parse(window.localStorage.getItem(seenKey) || '{}') || {};
	} catch (err) {
		seen = {};
	}

	var setIndex = 0;
	var slideIndex = 0;
	var timer = null;
	var lastFocus = null;
	var paused = false;

	function esc(value) {
		return String(value == null ? '' : value)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;');
	}

	function price(html) {
		return html ? String(html) : '';
	}

	function markSeen(id) {
		seen[id] = Date.now();
		try {
			window.localStorage.setItem(seenKey, JSON.stringify(seen));
		} catch (err) {
			// Storage may be blocked in private mode — the rail simply stays bright.
		}
	}

	function paintRail() {
		Array.prototype.forEach.call(root.querySelectorAll('.wsp-story-item'), function (button) {
			var index = parseInt(button.getAttribute('data-set'), 10);
			var set = sets[index];
			if (!set) {
				return;
			}
			button.classList.toggle('is-seen', !!seen[set.id]);
		});
	}

	function renderProgress() {
		var set = sets[setIndex];
		if (!set) {
			return;
		}
		progress.innerHTML = '';
		set.slides.forEach(function (slide, index) {
			var seg = document.createElement('span');
			seg.className = 'wsp-story-seg';
			var bar = document.createElement('i');
			if (index < slideIndex) {
				bar.style.width = '100%';
			} else if (index === slideIndex) {
				bar.style.width = '0%';
				bar.classList.add('is-running');
				bar.style.animationDuration = (slide.duration || 5) + 's';
			}
			seg.appendChild(bar);
			progress.appendChild(seg);
		});
	}

	function slideMarkup(slide) {
		var card = '';
		if (slide.product) {
			var p = slide.product;
			card =
				'<div class="wsp-story-product">' +
					(p.image ? '<img src="' + esc(p.image) + '" alt="" loading="lazy" />' : '') +
					'<div class="wsp-story-product-body">' +
						'<strong>' + esc(p.title) + '</strong>' +
						'<span>' + price(p.price_html) + '</span>' +
					'</div>' +
					'<button type="button" class="wsp-story-add" data-product="' + esc(p.id) + '"' + (p.addable ? '' : ' disabled') + '>' +
						esc(slide.cta || i18n.addToCart || 'Add to cart') +
					'</button>' +
				'</div>';
		} else if (slide.link) {
			card = '<a class="wsp-story-link" href="' + esc(slide.link) + '">' + esc(slide.cta || 'Shop now') + ' →</a>';
		}

		return (
			'<div class="wsp-story-slide">' +
				'<img class="wsp-story-image" src="' + esc(slide.image) + '" alt="" />' +
				'<div class="wsp-story-shade"></div>' +
				'<div class="wsp-story-caption">' +
					(slide.caption ? '<p>' + esc(slide.caption) + '</p>' : '') +
					card +
				'</div>' +
			'</div>'
		);
	}

	function showSlide() {
		var set = sets[setIndex];
		if (!set) {
			return close();
		}
		var slide = set.slides[slideIndex];
		if (!slide) {
			return nextSet();
		}

		stage.innerHTML = slideMarkup(slide);
		renderProgress();

		window.clearTimeout(timer);
		if (!paused) {
			timer = window.setTimeout(function () {
				advance(1);
			}, Math.max(2000, (slide.duration || 5) * 1000));
		}
	}

	function advance(direction) {
		var set = sets[setIndex];
		if (!set) {
			return close();
		}
		var next = slideIndex + direction;
		if (next >= set.slides.length) {
			markSeen(set.id);
			paintRail();
			return nextSet();
		}
		if (next < 0) {
			if (setIndex === 0) {
				slideIndex = 0;
				showSlide();
				return;
			}
			setIndex -= 1;
			slideIndex = Math.max(0, sets[setIndex].slides.length - 1);
			showSlide();
			return;
		}
		slideIndex = next;
		showSlide();
	}

	function nextSet() {
		if (setIndex >= sets.length - 1) {
			// Loop back to the rail rather than a dead end.
			return close();
		}
		setIndex += 1;
		slideIndex = 0;
		showSlide();
	}

	function open(index) {
		setIndex = Math.max(0, Math.min(sets.length - 1, index));
		slideIndex = 0;
		paused = false;
		lastFocus = document.activeElement;
		viewer.hidden = false;
		document.body.classList.add('wsp-story-open');
		if (frame) {
			frame.focus();
		}
		showSlide();
	}

	function close() {
		window.clearTimeout(timer);
		var set = sets[setIndex];
		if (set) {
			markSeen(set.id);
		}
		paintRail();
		viewer.hidden = true;
		document.body.classList.remove('wsp-story-open');
		stage.innerHTML = '';
		if (lastFocus && lastFocus.focus) {
			lastFocus.focus();
		}
	}

	/* --------------------------------------------------------------- events */

	root.addEventListener('click', function (event) {
		var trigger = event.target.closest('.wsp-story-item');
		if (trigger) {
			open(parseInt(trigger.getAttribute('data-set'), 10) || 0);
			return;
		}
		if (event.target.closest('[data-wsp-close]')) {
			close();
			return;
		}
		if (event.target.closest('[data-wsp-next]')) {
			advance(1);
			return;
		}
		if (event.target.closest('[data-wsp-prev]')) {
			advance(-1);
			return;
		}

		var add = event.target.closest('.wsp-story-add');
		if (add && !add.disabled) {
			event.preventDefault();
			addStoryProduct(add);
		}
	});

	function addStoryProduct(button) {
		var id = button.getAttribute('data-product');
		var original = button.textContent;
		button.disabled = true;
		button.textContent = '…';

		var body = new window.URLSearchParams();
		body.append('action', 'wsp_story_add_to_cart');
		body.append('nonce', cfg.nonce || '');
		body.append('product_id', id);

		window.fetch(cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		})
			.then(function (res) { return res.json(); })
			.then(function (res) {
				if (res && res.success) {
					if (res.data && res.data.redirect) {
						window.location.href = res.data.redirect;
						return;
					}
					button.textContent = '✓';
					button.classList.add('is-done');
					if (window.jQuery) {
						window.jQuery(document.body).trigger('wc_fragment_refresh');
					}
					var count = document.querySelector('.wsp-hb-count');
					if (count && res.data && typeof res.data.count === 'number') {
						count.textContent = res.data.count;
					}
					window.setTimeout(function () {
						button.textContent = original;
						button.classList.remove('is-done');
						button.disabled = false;
					}, 1800);
				} else {
					button.textContent = original;
					button.disabled = false;
				}
			})
			.catch(function () {
				button.textContent = original;
				button.disabled = false;
			});
	}

	// Keyboard.
	document.addEventListener('keydown', function (event) {
		if (viewer.hidden) {
			return;
		}
		if (event.key === 'Escape') {
			close();
		} else if (event.key === 'ArrowRight') {
			advance(1);
		} else if (event.key === 'ArrowLeft') {
			advance(-1);
		} else if (event.key === ' ') {
			event.preventDefault();
			paused = !paused;
			showSlide();
		}
	});

	// Touch: swipe to navigate, long-press to pause.
	var startX = 0;
	var startY = 0;
	viewer.addEventListener('touchstart', function (event) {
		startX = event.touches[0].clientX;
		startY = event.touches[0].clientY;
		paused = true;
		window.clearTimeout(timer);
	}, { passive: true });

	viewer.addEventListener('touchend', function (event) {
		paused = false;
		var dx = (event.changedTouches[0].clientX || startX) - startX;
		var dy = (event.changedTouches[0].clientY || startY) - startY;
		if (Math.abs(dx) > 46 && Math.abs(dx) > Math.abs(dy)) {
			advance(dx < 0 ? 1 : -1);
		} else {
			showSlide();
		}
	});

	// Pause while the tab is hidden.
	document.addEventListener('visibilitychange', function () {
		paused = document.hidden;
		if (!viewer.hidden) {
			showSlide();
		}
	});

	paintRail();
})();
