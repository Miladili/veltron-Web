/**
 * Visual Flow Builder — canvas controller.
 *
 * Renders each node as a card on a vertical rail with connector lines, lets the
 * user add / reorder / delete / edit steps inline, and serialises the result to
 * the hidden `nodes` input that the PHP sanitiser consumes.
 *
 * @package WSP_Elementor_Product
 */
(function () {
	'use strict';

	var root = document.getElementById('wsp-flow-canvas');
	if (!root) {
		return;
	}

	var flow = {};
	var types = {};
	var i18n = {};
	try {
		flow = JSON.parse(root.getAttribute('data-wsp-flow') || '{}') || {};
		types = JSON.parse(root.getAttribute('data-wsp-types') || '{}') || {};
		i18n = JSON.parse(root.getAttribute('data-wsp-i18n') || '{}') || {};
	} catch (err) {
		return;
	}

	var canvas = document.getElementById('wfb-canvas');
	var palette = document.getElementById('wfb-palette');
	var saveForm = document.getElementById('wfb-save-form');
	var nodesInput = document.getElementById('wfb-nodes');
	var nameInput = root.querySelector('.wfb-name');

	if (!canvas || !nodesInput) {
		return;
	}

	var nodes = Array.isArray(flow.nodes) ? flow.nodes.slice() : [];
	if (!nodes.length) {
		nodes = [{ type: 'trigger', event: 'order_created' }, { type: 'end' }];
	}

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

	function labelFor(type) {
		return (types[type] && types[type].label) || type;
	}

	function colorFor(type) {
		return (types[type] && types[type].color) || 'muted';
	}

	function iconFor(type) {
		return (types[type] && types[type].icon) || 'dashicons-marker';
	}

	/* ----------------------------------------------------------------- render */

	function summary(node) {
		if (node.type === 'trigger') {
			var events = (types.trigger && types.trigger.fields && types.trigger.fields.event.options) || {};
			return events[node.event] || node.event || '';
		}
		if (node.type === 'wait') {
			return (node.amount || 1) + ' ' + (node.unit || 'hours');
		}
		if (node.type === 'condition') {
			var subs = (types.condition && types.condition.fields && types.condition.fields.subject.options) || {};
			var ops = (types.condition && types.condition.fields && types.condition.fields.operator.options) || {};
			return (subs[node.subject] || node.subject || '') + ' ' + (ops[node.operator] || node.operator || '') + ' ' + (node.value || '');
		}
		if (node.type === 'action') {
			var acts = (types.action && types.action.fields && types.action.fields.type.options) || {};
			var base = acts[node.type_key || 'send_email'] || (node.type_key || 'send_email');
			if (node.type_key === 'add_tag' && node.tag) {
				base += ': ' + node.tag;
			}
			if ((node.type_key === 'create_coupon' || node.type_key === 'add_credit' || node.type_key === 'add_points') && node.amount) {
				base += ' · ' + node.amount;
			}
			return base + (node.subject ? ' — ' + node.subject : '');
		}
		return '';
	}

	function render() {
		canvas.innerHTML = '';
		if (!nodes.length) {
			canvas.appendChild(el('div', 'wfb-empty', esc(i18n.noSteps || 'Add your first step below.')));
			return;
		}

		nodes.forEach(function (node, index) {
			if (index > 0) {
				var connector = el('div', 'wfb-connector');
				connector.innerHTML = '<span></span>';
				canvas.appendChild(connector);
			}

			var card = el('article', 'wfb-node is-' + colorFor(node.type));
			card.setAttribute('data-index', index);

			var head = el('header', 'wfb-node-head');
			head.innerHTML =
				'<span class="wfb-node-icon dashicons ' + iconFor(node.type) + '"></span>' +
				'<span class="wfb-node-title"><b>' + esc(labelFor(node.type)) + '</b><em>' + esc(summary(node)) + '</em></span>' +
				'<span class="wfb-node-tools">' +
					'<button type="button" class="wfb-tool wfb-up" title="' + esc(i18n.moveUp || 'Up') + '" ' + (index === 0 ? 'disabled' : '') + '>↑</button>' +
					'<button type="button" class="wfb-tool wfb-down" title="' + esc(i18n.moveDown || 'Down') + '" ' + (index === nodes.length - 1 ? 'disabled' : '') + '>↓</button>' +
					'<button type="button" class="wfb-tool wfb-remove" title="' + esc(i18n.remove || 'Remove') + '" ' + (node.type === 'trigger' ? 'disabled' : '') + '>×</button>' +
				'</span>';
			card.appendChild(head);

			if (node.type !== 'end') {
				var body = el('div', 'wfb-node-body');
				var fields = (types[node.type] && types[node.type].fields) || {};
				Object.keys(fields).forEach(function (key) {
					var config = fields[key];
					body.appendChild(buildField(node, key, config));
				});
				card.appendChild(body);
			}

			canvas.appendChild(card);
		});
	}

	function buildField(node, key, config) {
		var wrapper = el('label', 'wfb-field');
		var value = node[key] !== undefined ? node[key] : (config.default !== undefined ? config.default : '');

		if (config.type === 'select') {
			var html = '<span>' + esc(config.label) + '</span><select data-key="' + esc(key) + '">';
			Object.keys(config.options || {}).forEach(function (opt) {
				html += '<option value="' + esc(opt) + '"' + (String(value) === String(opt) ? ' selected' : '') + '>' + esc(config.options[opt]) + '</option>';
			});
			html += '</select>';
			wrapper.innerHTML = html;
		} else if (config.type === 'textarea') {
			wrapper.innerHTML = '<span>' + esc(config.label) + '</span><textarea rows="4" data-key="' + esc(key) + '">' + esc(value) + '</textarea>';
		} else {
			var attrs = '';
			if (config.min !== undefined) { attrs += ' min="' + esc(config.min) + '"'; }
			if (config.max !== undefined) { attrs += ' max="' + esc(config.max) + '"'; }
			if (config.step !== undefined) { attrs += ' step="' + esc(config.step) + '"'; }
			wrapper.innerHTML = '<span>' + esc(config.label) + '</span><input type="' + esc(config.type || 'text') + '" data-key="' + esc(key) + '" value="' + esc(value) + '"' + attrs + ' />';
		}

		var input = wrapper.querySelector('[data-key]');
		if (input) {
			input.addEventListener('input', function () {
				node[key] = input.value;
				refreshSummary(node, wrapper.closest('.wfb-node'));
			});
			input.addEventListener('change', function () {
				node[key] = input.value;
				refreshSummary(node, wrapper.closest('.wfb-node'));
			});
		}
		return wrapper;
	}

	function refreshSummary(node, card) {
		if (!card) {
			return;
		}
		var em = card.querySelector('.wfb-node-title em');
		if (em) {
			em.textContent = summary(node);
		}
	}

	/* ------------------------------------------------------------- palette */

	function renderPalette() {
		if (!palette) {
			return;
		}
		palette.innerHTML = '';

		Object.keys(types).forEach(function (type) {
			if (type === 'trigger') {
				return;
			}
			var button = el('button', 'wfb-add is-' + colorFor(type));
			button.type = 'button';
			button.innerHTML = '<span class="dashicons ' + iconFor(type) + '"></span><span>' + esc(labelFor(type)) + '</span>';
			button.addEventListener('click', function () {
				addNode(type);
			});
			palette.appendChild(button);
		});
	}

	function addNode(type) {
		var node = { type: type };
		var fields = (types[type] && types[type].fields) || {};
		Object.keys(fields).forEach(function (key) {
			var config = fields[key];
			if (type === 'action' && key === 'type') {
				node.type_key = 'send_email';
				return;
			}
			if (config.default !== undefined) {
				node[key] = config.default;
			}
		});
		// Always keep `end` last.
		var endIndex = nodes.findIndex(function (n) { return n.type === 'end'; });
		if (endIndex === -1) {
			nodes.push(node);
		} else {
			nodes.splice(endIndex, 0, node);
		}
		render();
	}

	/* ---------------------------------------------------------------- events */

	canvas.addEventListener('click', function (event) {
		var button = event.target.closest('.wfb-tool');
		if (!button) {
			return;
		}
		var card = event.target.closest('.wfb-node');
		var index = card ? parseInt(card.getAttribute('data-index'), 10) : -1;
		if (index < 0) {
			return;
		}

		if (button.classList.contains('wfb-remove')) {
			nodes.splice(index, 1);
		} else if (button.classList.contains('wfb-up') && index > 0) {
			var tmp = nodes[index - 1];
			nodes[index - 1] = nodes[index];
			nodes[index] = tmp;
		} else if (button.classList.contains('wfb-down') && index < nodes.length - 1) {
			var tmp2 = nodes[index + 1];
			nodes[index + 1] = nodes[index];
			nodes[index] = tmp2;
		}
		render();
	});

	/* ------------------------------------------------------------------ save */

	function save() {
		if (!nodes.length) {
			window.alert(i18n.needSteps || 'A flow needs at least one step.');
			return;
		}
		// Make sure the last node is always `end`.
		if (nodes[nodes.length - 1].type !== 'end') {
			nodes.push({ type: 'end' });
		}

		nodesInput.value = JSON.stringify(nodes);

		var hiddenName = saveForm.querySelector('input[name="name"]');
		if (!hiddenName) {
			hiddenName = document.createElement('input');
			hiddenName.type = 'hidden';
			hiddenName.name = 'name';
			saveForm.appendChild(hiddenName);
		}
		hiddenName.value = nameInput ? nameInput.value : (flow.name || '');

		var hiddenDesc = saveForm.querySelector('input[name="desc"]');
		if (!hiddenDesc) {
			hiddenDesc = document.createElement('input');
			hiddenDesc.type = 'hidden';
			hiddenDesc.name = 'desc';
			saveForm.appendChild(hiddenDesc);
		}
		hiddenDesc.value = flow.desc || '';

		if (saveForm.requestSubmit) {
			saveForm.requestSubmit();
		} else {
			saveForm.submit();
		}
	}

	root.addEventListener('click', function (event) {
		if (event.target.closest('.wfb-save')) {
			event.preventDefault();
			save();
		}
	});

	// Autosave guard: warn when leaving with unsaved edits.
	var dirty = false;
	canvas.addEventListener('input', function () { dirty = true; });
	canvas.addEventListener('click', function () { dirty = true; });
	window.addEventListener('beforeunload', function (event) {
		if (!dirty) {
			return undefined;
		}
		event.preventDefault();
		event.returnValue = '';
		return '';
	});

	render();
	renderPalette();
})();
