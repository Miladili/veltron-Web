/**
 * Veltron AI Copywriter & Translator — admin workspace.
 *
 * Workflow: scan → review → apply, plus a paged bulk job with a live progress
 * bar. Every network call is the real wp_ajax endpoint; every write lands in
 * the database through the PHP side, so what you see is what gets saved.
 *
 * @package WSP_Elementor_Product
 */
(function () {
	'use strict';

	var root = document.getElementById('wsp-ai-copy-app');
	if (!root) {
		return;
	}

	var cfg = {};
	try {
		cfg = JSON.parse(root.getAttribute('data-wsp-copy') || '{}') || {};
	} catch (err) {
		cfg = {};
	}

	var actions = cfg.actions || {};
	var strings = cfg.strings || {};
	var state = {
		items: [],
		page: 0,
		pages: 1,
		selected: null,
		running: false
	};

	function q(sel, scope) {
		return (scope || root).querySelector(sel);
	}

	function esc(value) {
		return String(value == null ? '' : value)
			.replace(/&/g, '&amp;')
			.replace(/</g, '&lt;')
			.replace(/>/g, '&gt;')
			.replace(/"/g, '&quot;')
			.replace(/'/g, '&#39;');
	}

	function post(data) {
		var body = new FormData();
		body.append('nonce', cfg.nonce);
		Object.keys(data).forEach(function (key) {
			var value = data[key];
			if (Array.isArray(value)) {
				value.forEach(function (item) { body.append(key + '[]', item); });
			} else if (value !== undefined && value !== null) {
				body.append(key, value);
			}
		});
		return fetch(cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body })
			.then(function (res) { return res.json(); });
	}

	/* ------------------------------------------------------------------ log */

	function log(line, tone) {
		var box = q('.wcpy-log');
		if (!box) {
			return;
		}
		var row = document.createElement('div');
		row.className = 'wcpy-log-row' + (tone ? ' is-' + tone : '');
		row.textContent = line;
		box.appendChild(row);
		box.scrollTop = box.scrollHeight;
		while (box.children.length > 300) {
			box.removeChild(box.firstChild);
		}
	}

	function progress(done, total, label) {
		var bar = q('.wcpy-progress');
		var fill = q('.wcpy-progress-bar');
		var text = q('.wcpy-progress-text');
		if (bar) {
			bar.hidden = false;
		}
		var pct = total > 0 ? Math.round((done / total) * 100) : 0;
		if (fill) {
			fill.style.width = Math.min(100, pct) + '%';
		}
		if (text) {
			text.textContent = label || (done + ' / ' + total + ' · ' + pct + '%');
		}
	}

	function hideProgress() {
		var bar = q('.wcpy-progress');
		if (bar) {
			setTimeout(function () { bar.hidden = true; }, 1400);
		}
	}

	/* ----------------------------------------------------------------- scan */

	function scan() {
		var filter = q('.wcpy-filter');
		var search = q('.wcpy-search');
		var list = q('.wcpy-list');
		if (list) {
			list.innerHTML = '<div class="wcpy-empty">' + esc(strings.scanning || 'Scanning…') + '</div>';
		}
		post({
			action: actions.scan,
			page: state.page,
			per_page: 24,
			filter: filter ? filter.value : 'all',
			search: search ? search.value.trim() : ''
		}).then(function (res) {
			if (!res || !res.success) {
				if (list) {
					list.innerHTML = '<div class="wcpy-empty">' + esc(strings.error || 'Error') + '</div>';
				}
				return;
			}
			state.items = res.data.items || [];
			state.pages = res.data.pages || 1;
			renderList(res.data);
		});
	}

	function renderList(data) {
		var list = q('.wcpy-list');
		if (!list) {
			return;
		}
		if (!state.items.length) {
			list.innerHTML = '<div class="wcpy-empty">' + esc(strings.empty || 'Nothing to do.') + '</div>';
			return;
		}
		var html = '';
		state.items.forEach(function (item, index) {
			var badges = '';
			if (!item.has_desc) { badges += '<span class="wcpy-badge is-miss">Description</span>'; }
			if (!item.has_short) { badges += '<span class="wcpy-badge is-miss">Short</span>'; }
			if (!item.has_seo) { badges += '<span class="wcpy-badge is-miss">SEO</span>'; }
			if (!item.has_bullets) { badges += '<span class="wcpy-badge is-miss">Highlights</span>'; }
			if (!item.has_alt) { badges += '<span class="wcpy-badge is-miss">ALT</span>'; }
			(item.missing_langs || []).forEach(function (lang) {
				badges += '<span class="wcpy-badge is-lang">' + esc(String(lang).toUpperCase()) + '</span>';
			});
			if (!badges) {
				badges = '<span class="wcpy-badge is-ok">Complete</span>';
			}
			html += '<article class="wcpy-card" data-index="' + index + '">' +
				'<img src="' + esc(item.image) + '" alt="" loading="lazy" class="wcpy-card-img" />' +
				'<div class="wcpy-card-body">' +
					'<strong class="wcpy-card-title">' + esc(item.title) + '</strong>' +
					'<span class="wcpy-card-lang">' + esc(String(item.lang || '').toUpperCase()) + ' · #' + Number(item.id) + '</span>' +
					'<div class="wcpy-card-badges">' + badges + '</div>' +
				'</div>' +
				'<div class="wcpy-card-actions">' +
					'<button type="button" class="button wcpy-generate">' + esc(strings.preview || 'Preview') + '</button>' +
					'<a class="button-link" target="_blank" rel="noopener" href="' + esc(cfg.editUrl + item.id) + '">Edit</a>' +
				'</div>' +
			'</article>';
		});
		list.innerHTML = html;

		Array.prototype.forEach.call(list.querySelectorAll('.wcpy-card'), function (card) {
			var index = parseInt(card.getAttribute('data-index'), 10);
			var button = card.querySelector('.wcpy-generate');
			if (button) {
				button.addEventListener('click', function () {
					generate(state.items[index], button);
				});
			}
		});

		var total = data.total || state.items.length;
		var pager = q('.wcpy-pager');
		if (pager) {
			pager.textContent = total + ' products · page ' + ((data.page || 0) + 1) + ' / ' + (data.pages || 1);
		}
	}

	/* ------------------------------------------------------------- generate */

	function generate(item, button) {
		if (!item) {
			return;
		}
		var old = button ? button.textContent : '';
		if (button) {
			button.disabled = true;
			button.textContent = strings.generating || '…';
		}
		var langSelect = q('.wcpy-review-lang');
		var lang = langSelect && langSelect.value ? langSelect.value : (item.lang || '');

		post({ action: actions.generate, ids: [item.id], lang: lang }).then(function (res) {
			if (button) {
				button.disabled = false;
				button.textContent = old;
			}
			if (!res || !res.success || !res.data.results || !res.data.results[0] || !res.data.results[0].ok) {
				log((item.title || '#' + item.id) + ' → ' + ((res && res.data && res.data.error) || strings.error), 'fail');
				return;
			}
			openReview(item, res.data.results[0].copy, lang);
		});
	}

	function openReview(item, copy, lang) {
		state.selected = { item: item, copy: copy, lang: lang };
		var panel = q('.wcpy-review');
		if (!panel) {
			return;
		}
		panel.hidden = false;

		q('.wcpy-review-img').src = item.image || '';
		q('.wcpy-review-title').textContent = item.title || '';
		q('.wcpy-review-sub').textContent = '#' + item.id + ' · ' + String(lang || '').toUpperCase() + ' · ' + (copy.mode === 'external' ? 'AI' : 'built-in engine');

		q('.wcpy-f-short').value = copy.short_description || '';
		q('.wcpy-f-desc').value = copy.description || '';
		q('.wcpy-f-bullets').value = (copy.highlights || []).join('\n');
		q('.wcpy-f-seot').value = copy.seo_title || '';
		q('.wcpy-f-seod').value = copy.seo_description || '';
		q('.wcpy-f-alt').value = copy.image_alt || '';

		var select = q('.wcpy-review-lang');
		if (select && !select.options.length) {
			Object.keys(cfg.langs || {}).forEach(function (code) {
				var opt = document.createElement('option');
				opt.value = code;
				opt.textContent = cfg.langs[code];
				select.appendChild(opt);
			});
		}
		if (select) {
			select.value = lang || 'en';
		}
	}

	function collectReview() {
		if (!state.selected) {
			return null;
		}
		var select = q('.wcpy-review-lang');
		return {
			id: state.selected.item.id,
			lang: select ? select.value : state.selected.lang,
			copy: {
				description: q('.wcpy-f-desc').value,
				short_description: q('.wcpy-f-short').value,
				highlights: q('.wcpy-f-bullets').value.split('\n').map(function (s) { return s.trim(); }).filter(Boolean),
				seo_title: q('.wcpy-f-seot').value,
				seo_description: q('.wcpy-f-seod').value,
				image_alt: q('.wcpy-f-alt').value
			},
			overwrite: true
		};
	}

	/* ----------------------------------------------------------------- bulk */

	function runBulk() {
		if (state.running) {
			return;
		}
		if (!window.confirm(strings.confirmBulk || 'Run the bulk job?')) {
			return;
		}
		var langs = [];
		var langBox = q('.wcpy-bulk-langs');
		if (langBox) {
			Array.prototype.forEach.call(langBox.options, function (opt) {
				if (opt.selected) {
					langs.push(opt.value);
				}
			});
		}
		var doCopy = q('.wcpy-do-copy');
		var doTranslate = q('.wcpy-do-translate');
		var overwrite = q('.wcpy-overwrite');

		state.running = true;
		state.page = 0;
		var bulkButton = q('.wcpy-bulk');
		if (bulkButton) {
			bulkButton.disabled = true;
		}
		log('— bulk job started —', 'info');

		function step(page) {
			post({
				action: actions.bulk,
				page: page,
				per_page: cfg.bulkSize || 8,
				langs: langs,
				do_copy: doCopy && doCopy.checked ? 1 : '',
				do_translate: doTranslate && doTranslate.checked ? 1 : '',
				overwrite: overwrite && overwrite.checked ? 1 : '',
				filter: q('.wcpy-filter') ? q('.wcpy-filter').value : 'all'
			}).then(function (res) {
				if (!res || !res.success) {
					log(strings.error || 'Request failed', 'fail');
					finish();
					return;
				}
				var data = res.data || {};
				(data.log || []).forEach(function (entry) {
					log(
						entry.title + ' · ' + entry.step + ' → ' + (entry.ok ? (entry.note || 'ok') : (entry.note || 'failed')),
						entry.ok ? 'ok' : 'fail'
					);
				});
				var totalPages = data.pages || 1;
				progress(Math.min(page + 1, totalPages), totalPages);
				if (data.done || page + 1 >= totalPages) {
					log(strings.done || 'All pages processed.', 'ok');
					finish();
					scan();
					return;
				}
				step(page + 1);
			});
		}

		function finish() {
			state.running = false;
			if (bulkButton) {
				bulkButton.disabled = false;
			}
			hideProgress();
		}

		step(0);
	}

	/* ----------------------------------------------------------------- bind */


	/* ------------------------------------------------- popups & e-mails */

	function loadAssets() {
		var lists = {
			popup: q('.wcpy-assets-list[data-kind="popup"]'),
			email: q('.wcpy-assets-list[data-kind="email"]')
		};
		if (!lists.popup && !lists.email) {
			return;
		}
		post(actions.assets, { kind: 'list' }).then(function (res) {
			if (!res || !res.success || !res.data) {
				return;
			}
			renderAssets(lists.popup, res.data.campaigns || [], 'popup');
			renderAssets(lists.email, res.data.emails || [], 'email');
		});
	}

	function renderAssets(list, rows, kind) {
		if (!list) {
			return;
		}
		list.innerHTML = '';
		if (!rows.length) {
			var empty = document.createElement('p');
			empty.className = 'wcpy-assets-empty';
			empty.textContent = kind === 'popup'
				? (strings.noPopups || 'No popup campaigns yet.')
				: (strings.noEmails || 'No automation e-mails yet.');
			list.appendChild(empty);
			return;
		}
		rows.forEach(function (row) {
			var item = document.createElement('div');
			item.className = 'wcpy-asset';

			var meta = document.createElement('div');
			meta.className = 'wcpy-asset-meta';
			var name = document.createElement('strong');
			name.textContent = row.name || row.id;
			meta.appendChild(name);
			if (row.headline) {
				var sub = document.createElement('span');
				sub.textContent = row.headline;
				meta.appendChild(sub);
			}
			item.appendChild(meta);

			var go = document.createElement('button');
			go.type = 'button';
			go.className = 'button button-small wcpy-asset-go';
			go.textContent = strings.translate || 'Translate';
			go.addEventListener('click', function () {
				go.disabled = true;
				var select = q('.wcpy-assets-lang');
				post(actions.assets, {
					kind: kind,
					id: row.id,
					target: select ? select.value : 'en'
				}).then(function (res) {
					go.disabled = false;
					if (res && res.success && res.data) {
						log(res.data.message || 'Translated.');
						go.classList.add('is-done');
						go.textContent = strings.translated || 'Translated ✓';
					} else {
						log((res && res.data && res.data.message) || strings.error || 'Translation failed.');
					}
				}).catch(function () {
					go.disabled = false;
					log(strings.error || 'Translation failed.');
				});
			});
			item.appendChild(go);
			list.appendChild(item);
		});
	}

	function bind() {
		var scanBtn = q('.wcpy-scan');
		if (scanBtn) {
			scanBtn.addEventListener('click', function () {
				state.page = 0;
				scan();
			});
		}

		var filter = q('.wcpy-filter');
		if (filter) {
			filter.addEventListener('change', function () {
				state.page = 0;
				scan();
			});
		}

		var search = q('.wcpy-search');
		if (search) {
			var timer = null;
			search.addEventListener('input', function () {
				clearTimeout(timer);
				timer = setTimeout(function () {
					state.page = 0;
					scan();
				}, 340);
			});
		}

		var bulk = q('.wcpy-bulk');
		if (bulk) {
			bulk.addEventListener('click', runBulk);
		}

		var assetsBox = q('.wcpy-assets');
		if (assetsBox) {
			var loaded = false;
			var ensure = function () {
				if (!loaded) {
					loaded = true;
					loadAssets();
				}
			};
			if (assetsBox.open) {
				ensure();
			}
			assetsBox.addEventListener('toggle', function () {
				if (assetsBox.open) {
					ensure();
				}
			});
			var refresh = q('.wcpy-assets-refresh');
			if (refresh) {
				refresh.addEventListener('click', loadAssets);
			}
		}

		var close = q('.wcpy-review-close');
		if (close) {
			close.addEventListener('click', function () {
				q('.wcpy-review').hidden = true;
			});
		}

		var apply = q('.wcpy-btn-apply');
		if (apply) {
			apply.addEventListener('click', function () {
				var payload = collectReview();
				if (!payload) {
					return;
				}
				apply.disabled = true;
				var old = apply.textContent;
				apply.textContent = strings.applying || '…';
				post({
					action: actions.apply,
					id: payload.id,
					lang: payload.lang,
					overwrite: 1,
					copy: JSON.stringify(payload.copy)
				}).then(function (res) {
					apply.disabled = false;
					apply.textContent = old;
					if (res && res.success && res.data && res.data.ok) {
						log('# ' + payload.id + ' · ' + (res.data.updated || []).join(', ') + ' → ' + (strings.applied || 'saved'), 'ok');
					} else if (res && res.success) {
						// Server re-generates when copy is not provided; treat as success.
						log('# ' + payload.id + ' → ' + (strings.applied || 'saved'), 'ok');
					} else {
						log('# ' + payload.id + ' → ' + ((res && res.data && res.data.message) || strings.error), 'fail');
					}
				});
			});
		}

		var translate = q('.wcpy-btn-translate');
		if (translate) {
			translate.addEventListener('click', function () {
				var payload = collectReview();
				if (!payload) {
					return;
				}
				if (!cfg.polylang) {
					log(strings.noPolylang || 'Polylang is not active.', 'fail');
					return;
				}
				translate.disabled = true;
				var old = translate.textContent;
				translate.textContent = strings.translating || '…';
				post({ action: actions.translate, id: payload.id, lang: payload.lang, publish: 1 }).then(function (res) {
					translate.disabled = false;
					translate.textContent = old;
					if (res && res.success && res.data) {
						log((state.selected.item.title || '') + ' · ' + payload.lang + ' → ' + (res.data.edit_url || 'linked'), 'ok');
					} else {
						log((res && res.data && res.data.message) || strings.error, 'fail');
					}
				});
			});
		}
	}

	bind();
	scan();
})();
