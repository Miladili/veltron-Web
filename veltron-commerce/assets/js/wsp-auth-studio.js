/**
 * Veltron Commerce — Auth & Login/Register Studio Frontend Runtime
 */
(function () {
	'use strict';

	if (window.__wspAuthInitDone) {
		return;
	}
	window.__wspAuthInitDone = true;

	var cfg = window.WSPAuthConfig || {};

	function normalizeDigits(str) {
		if (!str) return '';
		var persian = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
		var arabic  = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];
		var out = String(str);
		for (var i = 0; i < 10; i++) {
			out = out.split(persian[i]).join(String(i)).split(arabic[i]).join(String(i));
		}
		return out;
	}

	function msg(key, fallback) {
		return (cfg.i18n && cfg.i18n[key]) ? cfg.i18n[key] : fallback;
	}

	function setAlert(root, text, type) {
		var box = root.querySelector('[data-wsp-auth-alert]');
		if (!box) return;
		if (!text) {
			box.hidden = true;
			box.className = 'wsp-auth-alert';
			box.innerHTML = '';
			return;
		}
		box.hidden = false;
		box.className = 'wsp-auth-alert is-' + (type || 'info');
		box.innerHTML = '<span></span>';
		box.querySelector('span').textContent = text;
	}

	function setLoading(btn, loading) {
		if (!btn) return;
		if (loading) {
			if (!btn.dataset.origHtml) {
				btn.dataset.origHtml = btn.innerHTML;
			}
			btn.disabled = true;
			btn.innerHTML = '<span class="wsp-auth-spinner" aria-hidden="true"></span><span>' + (btn.dataset.loadingText || msg('working', 'Please wait...')) + '</span>';
		} else {
			btn.disabled = false;
			if (btn.dataset.origHtml) {
				btn.innerHTML = btn.dataset.origHtml;
			}
		}
	}

	function switchPanel(root, targetPanel) {
		if (!root) return;
		setAlert(root, '');
		root.querySelectorAll('[data-wsp-auth-tab]').forEach(function (btn) {
			var on = btn.getAttribute('data-wsp-auth-tab') === targetPanel;
			btn.classList.toggle('is-active', on);
			btn.setAttribute('aria-selected', on ? 'true' : 'false');
		});
		root.querySelectorAll('[data-wsp-auth-panel]').forEach(function (panel) {
			var on = panel.getAttribute('data-wsp-auth-panel') === targetPanel;
			panel.hidden = !on;
		});
	}

	function postAjax(action, data) {
		var fd = new FormData();
		fd.append('action', action);
		fd.append('nonce', cfg.nonce || '');
		Object.keys(data || {}).forEach(function (k) {
			if (data[k] !== undefined && data[k] !== null) {
				fd.append(k, String(data[k]));
			}
		});
		return fetch(cfg.ajaxUrl || '/wp-admin/admin-ajax.php', {
			method: 'POST',
			body: fd,
			credentials: 'same-origin'
		}).then(function (r) {
			return r.json();
		});
	}

	function handleAuthSuccess(root, resData) {
		var text = (resData && resData.message) ? resData.message : msg('success_redirect', 'Signed in successfully! Redirecting...');
		setAlert(root, text, 'success');
		var redirectTo = (resData && resData.redirect) ? resData.redirect : (cfg.defaultRedirect || window.location.href);
		window.setTimeout(function () {
			if (redirectTo && redirectTo !== window.location.href) {
				window.location.assign(redirectTo);
			} else {
				window.location.reload();
			}
		}, 550);
	}

	function syncOtpHidden(stepEl) {
		if (!stepEl) return '';
		var val = '';
		stepEl.querySelectorAll('.wsp-auth-otp-digit').forEach(function (inp) {
			val += normalizeDigits(inp.value).replace(/\D/g, '');
		});
		var hid = stepEl.querySelector('[data-wsp-otp-code]');
		if (hid) hid.value = val;
		return val;
	}

	function startCooldown(btn, seconds) {
		if (!btn) return;
		var left = parseInt(seconds || 60, 10);
		if (btn._wspTimer) {
			clearInterval(btn._wspTimer);
		}
		var baseLabel = btn.dataset.baseText || btn.textContent;
		btn.dataset.baseText = baseLabel;
		btn.disabled = true;
		var tick = function () {
			if (left <= 0) {
				clearInterval(btn._wspTimer);
				btn.disabled = false;
				btn.textContent = baseLabel;
				return;
			}
			btn.textContent = baseLabel + ' (' + left + 's)';
			left--;
		};
		tick();
		btn._wspTimer = window.setInterval(tick, 1000);
	}

	function updatePasswordStrength(input) {
		var wrap = input.closest('.wsp-auth-field');
		if (!wrap) return;
		var bar = wrap.querySelector('.wsp-auth-pw-meter-bar');
		if (!bar) return;
		var v = input.value || '';
		var score = 0;
		if (v.length >= 6) score += 25;
		if (v.length >= 10) score += 25;
		if (/[A-Z]/.test(v) && /[a-z]/.test(v)) score += 25;
		if (/[0-9]/.test(v) || /[^A-Za-z0-9]/.test(v)) score += 25;
		bar.style.width = (v.length ? Math.max(15, score) : 0) + '%';
		bar.style.backgroundColor = score >= 75 ? '#059669' : (score >= 50 ? '#d97706' : '#dc2626');
	}

	function initWidget(root) {
		if (!root || root._wspAuthBound) return;
		root._wspAuthBound = true;

		// Tabs
		root.addEventListener('click', function (ev) {
			var tabBtn = ev.target.closest('[data-wsp-auth-tab]');
			if (tabBtn && root.contains(tabBtn)) {
				ev.preventDefault();
				switchPanel(root, tabBtn.getAttribute('data-wsp-auth-tab'));
				return;
			}

			var jumpBtn = ev.target.closest('[data-wsp-auth-jump]');
			if (jumpBtn && root.contains(jumpBtn)) {
				ev.preventDefault();
				switchPanel(root, jumpBtn.getAttribute('data-wsp-auth-jump'));
				return;
			}

			var pwToggle = ev.target.closest('[data-wsp-pw-toggle]');
			if (pwToggle && root.contains(pwToggle)) {
				ev.preventDefault();
				var inp = pwToggle.parentNode ? pwToggle.parentNode.querySelector('input') : null;
				if (inp) {
					inp.type = inp.type === 'password' ? 'text' : 'password';
				}
				return;
			}

			var backBtn = ev.target.closest('[data-wsp-otp-back]');
			if (backBtn && root.contains(backBtn)) {
				ev.preventDefault();
				var panel = backBtn.closest('[data-wsp-auth-panel]');
				if (panel) {
					var s1 = panel.querySelector('[data-wsp-otp-step="1"]');
					var s2 = panel.querySelector('[data-wsp-otp-step="2"]');
					if (s1) s1.hidden = false;
					if (s2) s2.hidden = true;
				}
				return;
			}

			var resendBtn = ev.target.closest('[data-wsp-otp-resend]');
			if (resendBtn && root.contains(resendBtn)) {
				ev.preventDefault();
				var p = resendBtn.closest('[data-wsp-auth-panel]');
				var sendForm = p ? p.querySelector('[data-wsp-auth-form="send_otp"]') : null;
				if (sendForm) {
					sendForm.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
				}
			}
		});

		// Input normalization + password strength + OTP grid UX
		root.addEventListener('input', function (ev) {
			var t = ev.target;
			if (!t) return;
			if (t.matches('[data-wsp-normalize-digits]')) {
				var norm = normalizeDigits(t.value);
				if (norm !== t.value) {
					t.value = norm;
				}
			}
			if (t.matches('[data-wsp-pw-strength]')) {
				updatePasswordStrength(t);
			}
			if (t.classList.contains('wsp-auth-otp-digit')) {
				var clean = normalizeDigits(t.value).replace(/\D/g, '');
				t.value = clean.slice(-1);
				var stepEl = t.closest('[data-wsp-otp-step="2"]');
				var digits = stepEl ? Array.prototype.slice.call(stepEl.querySelectorAll('.wsp-auth-otp-digit')) : [];
				var idx = digits.indexOf(t);
				if (clean && idx >= 0 && idx < digits.length - 1) {
					digits[idx + 1].focus();
				}
				var code = syncOtpHidden(stepEl);
				if (stepEl && digits.length && code.length === digits.length) {
					var vf = stepEl.querySelector('[data-wsp-auth-form="verify_otp"]');
					if (vf && !vf.dataset.submitting) {
						vf.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
					}
				}
			}
		});

		root.addEventListener('keydown', function (ev) {
			var t = ev.target;
			if (!t || !t.classList.contains('wsp-auth-otp-digit')) return;
			var stepEl = t.closest('[data-wsp-otp-step="2"]');
			if (!stepEl) return;
			var digits = Array.prototype.slice.call(stepEl.querySelectorAll('.wsp-auth-otp-digit'));
			var idx = digits.indexOf(t);
			if (ev.key === 'Backspace' && !t.value && idx > 0) {
				digits[idx - 1].focus();
			} else if (ev.key === 'ArrowLeft' && idx > 0) {
				digits[idx - 1].focus();
			} else if (ev.key === 'ArrowRight' && idx < digits.length - 1) {
				digits[idx + 1].focus();
			}
		});

		root.addEventListener('paste', function (ev) {
			var t = ev.target;
			if (!t || !t.classList.contains('wsp-auth-otp-digit')) return;
			var pasted = (ev.clipboardData || window.clipboardData).getData('text');
			pasted = normalizeDigits(pasted).replace(/\D/g, '');
			if (!pasted) return;
			ev.preventDefault();
			var stepEl = t.closest('[data-wsp-otp-step="2"]');
			if (!stepEl) return;
			var digits = Array.prototype.slice.call(stepEl.querySelectorAll('.wsp-auth-otp-digit'));
			for (var i = 0; i < digits.length; i++) {
				digits[i].value = pasted[i] ? pasted[i] : '';
			}
			var code = syncOtpHidden(stepEl);
			if (digits.length && code.length === digits.length) {
				var vf = stepEl.querySelector('[data-wsp-auth-form="verify_otp"]');
				if (vf) {
					vf.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
				}
			}
		});

		// Form submissions
		root.addEventListener('submit', function (ev) {
			var form = ev.target;
			if (!form || !form.getAttribute) return;
			var kind = form.getAttribute('data-wsp-auth-form');
			if (!kind) return;
			ev.preventDefault();

			var submitBtn = form.querySelector('[type="submit"]');
			// Ensure browser password managers / autofill never trigger a false honeypot hit for real users.
			form.querySelectorAll('.wsp-auth-hp input').forEach(function (hp) {
				if (hp && hp.hasAttribute('readonly')) {
					hp.value = '';
				}
			});
			var payload = {};
			new FormData(form).forEach(function (v, k) {
				payload[k] = v;
			});

			if (kind === 'password_login') {
				setAlert(root, '');
				setLoading(submitBtn, true);
				postAjax('wsp_auth_password_login', payload).then(function (res) {
					setLoading(submitBtn, false);
					if (res && res.success) {
						handleAuthSuccess(root, res.data);
					} else if (res && res.data && res.data.needs_verification) {
						switchPanel(root, 'verify_email');
						var vPanel = root.querySelector('[data-wsp-auth-panel="verify_email"]');
						if (vPanel) {
							var emInp = vPanel.querySelector('[name="email"]');
							if (emInp && res.data.email) emInp.value = res.data.email;
							var tgt = vPanel.querySelector('[data-wsp-otp-target]');
							if (tgt && res.data.email) tgt.textContent = res.data.email;
						}
						setAlert(root, (res.data && res.data.message) || msg('verify_required', 'Please verify your email address.'), 'info');
					} else {
						setAlert(root, (res && res.data && res.data.message) || msg('error_generic', 'Something went wrong.'), 'error');
					}
				}).catch(function () {
					setLoading(submitBtn, false);
					setAlert(root, msg('network_error', 'Network error. Please try again.'), 'error');
				});
			} else if (kind === 'password_register') {
				setAlert(root, '');
				setLoading(submitBtn, true);
				postAjax('wsp_auth_password_register', payload).then(function (res) {
					setLoading(submitBtn, false);
					if (res && res.success) {
						if (res.data && res.data.needs_verification) {
							switchPanel(root, 'verify_email');
							var vPanel = root.querySelector('[data-wsp-auth-panel="verify_email"]');
							if (vPanel) {
								var emInp = vPanel.querySelector('[name="email"]');
								if (emInp && res.data.email) emInp.value = res.data.email;
								var tgt = vPanel.querySelector('[data-wsp-otp-target]');
								if (tgt && res.data.email) tgt.textContent = res.data.email;
							}
							setAlert(root, res.data.message, 'success');
						} else {
							handleAuthSuccess(root, res.data);
						}
					} else {
						setAlert(root, (res && res.data && res.data.message) || msg('error_generic', 'Registration failed.'), 'error');
					}
				}).catch(function () {
					setLoading(submitBtn, false);
					setAlert(root, msg('network_error', 'Network error. Please try again.'), 'error');
				});
			} else if (kind === 'send_otp') {
				setAlert(root, '');
				setLoading(submitBtn, true);
				var panel = form.closest('[data-wsp-auth-panel]');
				postAjax('wsp_auth_send_otp', payload).then(function (res) {
					setLoading(submitBtn, false);
					if (res && res.success) {
						if (panel) {
							var s1 = panel.querySelector('[data-wsp-otp-step="1"]');
							var s2 = panel.querySelector('[data-wsp-otp-step="2"]');
							if (s1) s1.hidden = true;
							if (s2) {
								s2.hidden = false;
								var tgtInp = s2.querySelector('[name="target"]');
								if (tgtInp && res.data.normalized_target) {
									tgtInp.value = res.data.normalized_target;
								}
								var lbl = s2.querySelector('[data-wsp-otp-target]');
								if (lbl) {
									lbl.textContent = res.data.masked_target || res.data.normalized_target || '';
								}
								var regWrap = s2.querySelector('[data-wsp-otp-reg-fields]');
								if (regWrap) {
									regWrap.hidden = !(res.data && res.data.needs_profile);
								}
								var firstDigit = s2.querySelector('.wsp-auth-otp-digit');
								if (firstDigit) {
									s2.querySelectorAll('.wsp-auth-otp-digit').forEach(function (d) { d.value = ''; });
									firstDigit.focus();
								}
								var resendBtn = s2.querySelector('[data-wsp-otp-resend]');
								if (resendBtn) {
									startCooldown(resendBtn, res.data.cooldown || cfg.cooldown || 60);
								}
							}
						}
						setAlert(root, (res.data && res.data.message) || msg('otp_sent', 'Verification code sent.'), 'success');
					} else {
						setAlert(root, (res && res.data && res.data.message) || msg('error_generic', 'Could not send code.'), 'error');
					}
				}).catch(function () {
					setLoading(submitBtn, false);
					setAlert(root, msg('network_error', 'Network error. Please try again.'), 'error');
				});
			} else if (kind === 'verify_otp') {
				var stepEl = form.closest('[data-wsp-otp-step="2"]') || form;
				syncOtpHidden(stepEl);
				payload = {};
				new FormData(form).forEach(function (v, k) { payload[k] = v; });
				if (form.dataset.submitting === '1') return;
				form.dataset.submitting = '1';
				setAlert(root, '');
				setLoading(submitBtn, true);
				postAjax('wsp_auth_verify_otp', payload).then(function (res) {
					form.dataset.submitting = '';
					setLoading(submitBtn, false);
					if (res && res.success) {
						handleAuthSuccess(root, res.data);
					} else {
						setAlert(root, (res && res.data && res.data.message) || msg('invalid_code', 'Invalid verification code.'), 'error');
					}
				}).catch(function () {
					form.dataset.submitting = '';
					setLoading(submitBtn, false);
					setAlert(root, msg('network_error', 'Network error. Please try again.'), 'error');
				});
			} else if (kind === 'forgot_password') {
				setAlert(root, '');
				setLoading(submitBtn, true);
				postAjax('wsp_auth_forgot_password', payload).then(function (res) {
					setLoading(submitBtn, false);
					if (res && res.success) {
						setAlert(root, (res.data && res.data.message) || msg('reset_sent', 'Password reset email sent.'), 'success');
					} else {
						setAlert(root, (res && res.data && res.data.message) || msg('error_generic', 'Could not send reset email.'), 'error');
					}
				}).catch(function () {
					setLoading(submitBtn, false);
					setAlert(root, msg('network_error', 'Network error. Please try again.'), 'error');
				});
			} else if (kind === 'resend_verification') {
				setAlert(root, '');
				setLoading(submitBtn, true);
				postAjax('wsp_auth_resend_verification', payload).then(function (res) {
					setLoading(submitBtn, false);
					if (res && res.success) {
						setAlert(root, (res.data && res.data.message) || msg('otp_sent', 'Verification email sent.'), 'success');
					} else {
						setAlert(root, (res && res.data && res.data.message) || msg('error_generic', 'Could not resend email.'), 'error');
					}
				}).catch(function () {
					setLoading(submitBtn, false);
					setAlert(root, msg('network_error', 'Network error. Please try again.'), 'error');
				});
			}
		});
	}

	function openModal(initialTab) {
		var modal = document.getElementById('wsp-auth-modal');
		if (!modal) return false;
		modal.hidden = false;
		window.requestAnimationFrame(function () {
			modal.classList.add('is-open');
		});
		var root = modal.querySelector('.wsp-auth-wrap');
		if (root) {
			initWidget(root);
			if (initialTab) {
				switchPanel(root, initialTab);
			}
		}
		document.documentElement.style.overflow = 'hidden';
		return true;
	}

	function closeModal() {
		var modal = document.getElementById('wsp-auth-modal');
		if (!modal) return;
		modal.classList.remove('is-open');
		document.documentElement.style.overflow = '';
		window.setTimeout(function () {
			if (!modal.classList.contains('is-open')) {
				modal.hidden = true;
			}
		}, 220);
	}

	function bootAll() {
		document.querySelectorAll('.wsp-auth-wrap').forEach(initWidget);

		var modal = document.getElementById('wsp-auth-modal');
		if (modal && !modal._wspModalBound) {
			modal._wspModalBound = true;
			modal.addEventListener('click', function (ev) {
				if (ev.target === modal || ev.target.closest('[data-wsp-auth-close]')) {
					ev.preventDefault();
					closeModal();
				}
			});
			document.addEventListener('keydown', function (ev) {
				if (ev.key === 'Escape' && modal.classList.contains('is-open')) {
					closeModal();
				}
			});
		}

		// Explicit Veltron Auth Modal triggers + optional smart header integration for theme header drawers
		document.addEventListener('click', function (ev) {
			var trigger = ev.target.closest('[data-wsp-auth-open], .wsp-open-auth-modal, a[href="#wsp-login"], a[href="#wsp-register"]');
			if (trigger) {
				if (cfg.isLoggedIn) return;
				var tab = trigger.getAttribute('data-wsp-auth-open') || '';
				if (!tab && trigger.getAttribute('href') === '#wsp-register') tab = 'register';
				if (openModal(tab || null)) {
					ev.preventDefault();
					ev.stopPropagation();
				}
				return;
			}

			// Smart theme header drawer hijack (only when guest AND headerMode === 'smart_modal')
			if (!cfg.isLoggedIn && cfg.headerMode === 'smart_modal') {
				var themeOpener = ev.target.closest('.login-side-opener, .wd-header-my-account > a[href="#"], .wd-header-my-account .wd-tools-element > a.login-side-opener');
				if (themeOpener && !themeOpener.closest('.logged-in')) {
					if (openModal(null)) {
						ev.preventDefault();
						ev.stopImmediatePropagation();
						var wmSide = document.querySelector('.login-form-side');
						if (wmSide) {
							wmSide.classList.remove('wd-opened');
						}
						document.body.classList.remove('wd-close-side-opened');
					}
				}
			}
		}, true);

		if (!cfg.isLoggedIn && (window.location.hash === '#wsp-login' || window.location.hash === '#wsp-register')) {
			openModal(window.location.hash === '#wsp-register' ? 'register' : 'login');
		}
	}

	window.WSPAuthStudio = {
		openModal: openModal,
		closeModal: closeModal,
		initAll: bootAll
	};

	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', bootAll);
	} else {
		bootAll();
	}
})();
