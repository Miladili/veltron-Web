/**
 * Spin to Win — wheel renderer + animation.
 *
 * The server decides the winning index; the browser only animates to it.
 *
 * @package WSP_Elementor_Product
 */
(function () {
	'use strict';

	/**
	 * Bind one wheel.
	 *
	 * Previously this script grabbed the first `.wsp-spin` on the page and
	 * stopped, so a page that carried the shortcode *and* the popup left the
	 * popup's canvas blank (it never got a renderer). It is now a function that
	 * can be called for each wheel, and it is published so the popup trigger
	 * can bind a wheel that it reveals later.
	 *
	 * @param {Element} root Wheel root carrying data-wsp-spin.
	 */
	function initWheel(root) {
	if (!root || root.dataset.wspSpinBound === '1') {
		return;
	}

	var cfg = {};
	try {
		cfg = JSON.parse(root.getAttribute('data-wsp-spin') || '{}') || {};
	} catch (err) {
		return;
	}
	root.dataset.wspSpinBound = '1';

	var canvas = root.querySelector('.wsp-spin-wheel');
	var form = root.querySelector('.wsp-spin-form');
	var emailInput = root.querySelector('input[name="email"]');
	var result = root.querySelector('.wsp-spin-result');
	var button = root.querySelector('.wsp-spin-btn');
	var strings = cfg.strings || {};
	var segments = Array.isArray(cfg.segments) ? cfg.segments : [];
	var spinning = false;
	var rotation = 0;

	if (!canvas || !segments.length) {
		return;
	}

	var ctx = canvas.getContext('2d');
	var colors = ['#1f1d1b', '#ad8348', '#3a342d', '#c9a86e', '#282420', '#8d6a38', '#4a423a'];

	function say(html) {
		if (result) {
			result.innerHTML = html || '';
		}
	}

	function drawWheel() {
		var size = canvas.width;
		var radius = size / 2;
		var step = (Math.PI * 2) / segments.length;

		ctx.clearRect(0, 0, size, size);
		ctx.save();
		ctx.translate(radius, radius);
		ctx.rotate(rotation);

		segments.forEach(function (segment, index) {
			var start = index * step;
			var end = start + step;

			ctx.beginPath();
			ctx.moveTo(0, 0);
			ctx.arc(0, 0, radius - 12, start, end);
			ctx.closePath();
			ctx.fillStyle = colors[index % colors.length];
			ctx.fill();

			ctx.strokeStyle = 'rgba(255,255,255,.14)';
			ctx.lineWidth = 1.5;
			ctx.stroke();

			// Label, rotated to the middle of its slice.
			ctx.save();
			ctx.rotate(start + step / 2);
			ctx.textAlign = 'right';
			ctx.textBaseline = 'middle';
			ctx.fillStyle = index % 2 === 0 ? '#f6ecdc' : '#fffdf9';
			ctx.font = '600 ' + Math.max(15, Math.round(size / 34)) + 'px Helvetica, Arial, sans-serif';
			ctx.fillText(String(segment.label || '').slice(0, 16), radius - 34, 0);
			ctx.restore();
		});

		// Hub ring.
		ctx.beginPath();
		ctx.arc(0, 0, radius * 0.20, 0, Math.PI * 2);
		ctx.fillStyle = '#fffdf9';
		ctx.fill();
		ctx.lineWidth = 4;
		ctx.strokeStyle = cfg.accent || '#ad8348';
		ctx.stroke();

		ctx.restore();

		// Pointer.
		ctx.save();
		ctx.translate(radius, 10);
		ctx.beginPath();
		ctx.moveTo(-11, 0);
		ctx.lineTo(11, 0);
		ctx.lineTo(0, 22);
		ctx.closePath();
		ctx.fillStyle = cfg.accent || '#ad8348';
		ctx.fill();
		ctx.restore();
	}

	/**
	 * Rotate so the given segment ends up under the pointer at 12 o'clock.
	 */
	function targetRotation(index) {
		var step = (Math.PI * 2) / segments.length;
		var sliceCentre = index * step + step / 2;
		// Pointer sits at -90deg (top). Solve rotation + sliceCentre ≡ -PI/2 (mod 2PI).
		var wanted = (-Math.PI / 2) - sliceCentre;
		var turns = Math.PI * 2 * 6;
		var current = rotation % (Math.PI * 2);
		var delta = ((wanted - current) % (Math.PI * 2) + Math.PI * 2) % (Math.PI * 2);
		return rotation + turns + delta;
	}

	function animateTo(index, done) {
		var from = rotation;
		var to = targetRotation(index);
		var duration = 5200;
		var start = null;

		function frame(now) {
			if (start === null) {
				start = now;
			}
			var t = Math.min(1, (now - start) / duration);
			// Strong ease-out so it feels physical, then a tiny settle.
			var eased = 1 - Math.pow(1 - t, 3.2);
			rotation = from + (to - from) * eased;
			drawWheel();
			if (t < 1) {
				window.requestAnimationFrame(frame);
			} else {
				rotation = to % (Math.PI * 2);
				drawWheel();
				done();
			}
		}
		window.requestAnimationFrame(frame);
	}

	function submit() {
		if (spinning) {
			return;
		}
		if (cfg.requireEmail && (!emailInput || !emailInput.value || emailInput.value.indexOf('@') < 1)) {
			say('<span class="is-error">' + (strings.needEmail || 'Enter your e-mail to spin.') + '</span>');
			if (emailInput) {
				emailInput.focus();
			}
			return;
		}

		spinning = true;
		button.disabled = true;
		button.textContent = strings.spinning || 'Spinning…';
		say('');

		var body = new window.URLSearchParams();
		body.append('action', cfg.action);
		body.append('nonce', cfg.nonce);
		body.append('email', emailInput ? emailInput.value : '');

		window.fetch(cfg.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		})
			.then(function (response) { return response.json(); })
			.then(function (response) {
				if (!response || !response.success) {
					throw new Error('failed');
				}
				var data = response.data || {};
				animateTo(parseInt(data.index, 10) || 0, function () {
					spinning = false;
					button.textContent = strings.again || 'Spin again';
					button.disabled = true;
					showResult(data);
				});
			})
			.catch(function () {
				spinning = false;
				button.disabled = false;
				button.textContent = strings.spin || 'Spin the wheel';
				say('<span class="is-error">' + (strings.error || 'Something went wrong.') + '</span>');
			});
	}

	function showResult(data) {
		if (data.repeat) {
			say('<strong>' + (strings.used || 'You already spun.') + '</strong>' + (data.code ? '<span class="wsp-spin-code">' + data.code + '</span>' : ''));
			return;
		}
		if (!data.won) {
			say('<strong>' + (strings.none || 'Not this time.') + '</strong>');
			return;
		}
		var html = '<strong>' + (strings.won || 'You won %s').replace('%s', data.label || '') + '</strong>';
		if (data.code) {
			html += '<span class="wsp-spin-code">' + data.code + '</span>' +
				'<button type="button" class="wsp-spin-copy" data-code="' + data.code + '">' + (strings.copy || 'Copy code') + '</button>';
			html += '<p class="wsp-spin-note">' + (strings.code || 'Your code: %s').replace('%s', data.code) + '</p>';
		}
		say(html);
	}

	form.addEventListener('submit', function (event) {
		event.preventDefault();
		submit();
	});

	result.addEventListener('click', function (event) {
		var copy = event.target.closest('.wsp-spin-copy');
		if (!copy) {
			return;
		}
		var code = copy.getAttribute('data-code') || '';
		var done = function () {
			copy.textContent = strings.copied || 'Copied';
		};
		if (navigator.clipboard && navigator.clipboard.writeText) {
			navigator.clipboard.writeText(code).then(done).catch(done);
		} else {
			var temp = document.createElement('textarea');
			temp.value = code;
			document.body.appendChild(temp);
			temp.select();
			try {
				document.execCommand('copy');
			} catch (err) {
				// Clipboard blocked — the code is visible on screen anyway.
			}
			temp.remove();
			done();
		}
	});

	drawWheel();

	} // end initWheel()

	// Expose for the popup trigger, which reveals a wheel after page load.
	window.wspSpinInit = initWheel;

	Array.prototype.forEach.call(document.querySelectorAll('.wsp-spin'), initWheel);
})();

/* ============================================================================
 * Popup mode
 *
 * Opens the wheel on a delay or a scroll depth — whichever the shop owner set —
 * and only once per visitor when they asked for that. The wheel itself is the
 * same widget the shortcode renders, so there is one renderer, not two.
 * ========================================================================= */
(function () {
	'use strict';

	var shell = document.querySelector('[data-wsp-spin-popup]');
	if (!shell) {
		return;
	}

	var root = shell.querySelector('[data-wsp-spin]');
	if (!root) {
		return;
	}

	var cfg = {};
	try {
		cfg = JSON.parse(root.getAttribute('data-wsp-spin') || '{}') || {};
	} catch (err) {
		cfg = {};
	}

	var rules = cfg.popup || {};
	var storeKey = 'wspSpinPopupSeen';
	var delay = Math.max(0, parseInt(rules.delay, 10) || 0) * 1000;
	var scroll = Math.max(0, Math.min(100, parseInt(rules.scroll, 10) || 0));
	var once = rules.once !== false;
	var open = false;
	var timer = null;

	function seen() {
		if (!once) {
			return false;
		}
		try {
			return window.localStorage.getItem(storeKey) === '1';
		} catch (err) {
			return false;
		}
	}

	function markSeen() {
		if (!once) {
			return;
		}
		try {
			window.localStorage.setItem(storeKey, '1');
		} catch (err) {
			/* private mode — the popup will simply offer itself again */
		}
	}

	function show() {
		if (open || seen()) {
			return;
		}
		open = true;
		shell.hidden = false;
		document.documentElement.style.overflow = 'hidden';
		markSeen();

		// The canvas renders lazily; the modal is the first time it is visible.
		if (typeof window.wspSpinInit === 'function') {
			window.wspSpinInit(root);
		} else {
			root.dispatchEvent(new CustomEvent('wsp:spin-init'));
		}

		var email = shell.querySelector('input[type="email"]');
		if (email) {
			window.setTimeout(function () { email.focus(); }, 260);
		}
	}

	function hide() {
		if (!open) {
			return;
		}
		open = false;
		shell.hidden = true;
		document.documentElement.style.overflow = '';
	}

	// Delay trigger.
	if (delay > 0) {
		timer = window.setTimeout(show, delay);
	}

	// Scroll-depth trigger, whichever comes first.
	if (scroll > 0) {
		var onScroll = function () {
			if (open) {
				return;
			}
			var doc = document.documentElement;
			var max = doc.scrollHeight - window.innerHeight;
			if (max <= 0) {
				return;
			}
			var pct = (window.pageYOffset / max) * 100;
			if (pct >= scroll) {
				window.removeEventListener('scroll', onScroll);
				show();
			}
		};
		window.addEventListener('scroll', onScroll, { passive: true });
	}

	// Neither trigger configured: open on first meaningful interaction.
	if (delay === 0 && scroll === 0) {
		window.setTimeout(show, 2500);
	}

	shell.addEventListener('click', function (event) {
		if (event.target === shell || event.target.closest('.wsp-spin-popup-close')) {
			hide();
		}
	});

	document.addEventListener('keydown', function (event) {
		if (event.key === 'Escape' && open) {
			hide();
		}
	});

	// A visitor who already won should not be interrupted again.
	if (window.localStorage) {
		try {
			if (window.localStorage.getItem('wspSpinWon') === '1') {
				markSeen();
				if (timer) {
					window.clearTimeout(timer);
				}
			}
		} catch (err) {
			/* ignore */
		}
	}
})();
