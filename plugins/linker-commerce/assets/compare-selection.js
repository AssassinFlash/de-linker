/**
 * The comparison selection of this browser tab.
 *
 * Without a functional choice the selection stays on this page. The
 * comparison address carries the normalized IDs to the next page.
 * With consent a tab may keep the selection. The product control gets `data-compare-selected` and `aria-pressed`,
 * the chip gets its visibility, its address, its count and its position below
 * the current header
 * (docs/specs/19-tool-pages.md). The words and the look of both belong to the
 * markup and the stylesheet, so nothing here needs translating.
 *
 * The markup contract, for whatever renders a compare control:
 *
 *   <button type="button" data-compare-product="ID" aria-pressed="false">
 *     <span data-compare-label>…</span>
 *   </button>
 *   <a data-compare-chip data-compare-page="/compare-products/" data-compare-max="4" hidden>…</a>
 */
(function (window, document) {
	'use strict';

	var storageKey = 'linkerCompareIds';
	var aliases = {};
	var compactChip = window.matchMedia ? window.matchMedia('(max-width: 1279px)') : null;
	var alignmentFrame = null;
	var alignmentTracking = false;
	var headerObserver = null;

	function identities() {
		var map = {};
		Array.prototype.forEach.call(document.querySelectorAll('[data-compare-identities]'), function (node) {
			try {
				var rows = JSON.parse(node.getAttribute('data-compare-identities') || '{}');
				if (!rows || typeof rows !== 'object' || Array.isArray(rows)) {
					return;
				}
				Object.keys(rows).forEach(function (id) {
					var source = String(rows[id]);
					if (/^[1-9][0-9]*$/.test(id) && /^[1-9][0-9]*$/.test(source)) {
						map[id] = source;
					}
				});
			} catch (error) {
				// Malformed page data must not destroy the visitor's selection.
			}
		});
		return map;
	}

	function chip() {
		return document.querySelector('[data-compare-chip]');
	}

	function alignChip() {
		var el = chip();
		var header = document.getElementById('lc-header');
		if (!el || el.hidden || !header || (compactChip && !compactChip.matches)) {
			return;
		}
		// The phone admin bar scrolls away with the header. Its actual bottom
		// includes every intermediate position; header height alone cannot.
		el.style.setProperty('--compare-chip-top', Math.max(0, header.getBoundingClientRect().bottom) + 'px');
	}

	function scheduleChipAlignment() {
		var el = chip();
		if (!el || el.hidden || alignmentFrame !== null || (compactChip && !compactChip.matches)) {
			return;
		}
		alignmentFrame = window.requestAnimationFrame(function () {
			alignmentFrame = null;
			alignChip();
		});
	}

	function trackChip(visible) {
		var header = document.getElementById('lc-header');
		if (visible && header) {
			if (!alignmentTracking) {
				window.addEventListener('scroll', scheduleChipAlignment, { passive: true });
				window.addEventListener('resize', scheduleChipAlignment, { passive: true });
				if (window.ResizeObserver) {
					headerObserver = new window.ResizeObserver(scheduleChipAlignment);
					headerObserver.observe(header);
				}
				alignmentTracking = true;
			}
			alignChip();
			return;
		}
		if (!alignmentTracking) {
			return;
		}
		window.removeEventListener('scroll', scheduleChipAlignment);
		window.removeEventListener('resize', scheduleChipAlignment);
		if (headerObserver) {
			headerObserver.disconnect();
			headerObserver = null;
		}
		if (alignmentFrame !== null) {
			window.cancelAnimationFrame(alignmentFrame);
			alignmentFrame = null;
		}
		alignmentTracking = false;
	}

	function max() {
		var el = chip();
		var value = el ? parseInt(el.getAttribute('data-compare-max'), 10) : 0;
		return isNaN(value) || value < 1 ? 4 : value;
	}

	function pageUrl() {
		var el = chip();
		var value = el ? el.getAttribute('data-compare-page') : '';
		return value || '/compare-products/';
	}

	function clean(rows) {
		if (!Array.isArray(rows)) {
			return [];
		}
		var out = [];
		var seen = {};
		rows.forEach(function (id) {
			id = String(id);
			id = aliases[id] || id;
			if (!/^[1-9][0-9]*$/.test(id) || seen[id]) {
				return;
			}
			seen[id] = true;
			out.push(id);
		});
		return out.slice(0, max());
	}

	var selection = [];
	function restore() {
		if (!window.linkerFunctionalConsent?.()) return;
		try {
			selection = clean(JSON.parse(window.sessionStorage.getItem(storageKey) || '[]'));
		} catch {
			// A denied storage API does not prevent an in-page comparison.
		}
	}
	function write(ids) {
		selection = clean(ids);
		if (!window.linkerFunctionalConsent?.()) return;
		try {
			if (selection.length) window.sessionStorage.setItem(storageKey, JSON.stringify(selection));
			else window.sessionStorage.removeItem(storageKey);
		} catch {
			// The chip still carries the selected IDs.
		}
	}

	function address(ids) {
		var base = String(pageUrl());
		if (!ids.length) {
			return base;
		}
		return base + (base.indexOf('?') === -1 ? '?' : '&') + 'ids=' + ids.join(',');
	}

	function paint() {
		aliases = identities();
		var ids = clean(selection);
		var limit = max();
		var full = ids.length >= limit;
		var selected = {};
		ids.forEach(function (id) {
			selected[id] = true;
		});

		Array.prototype.forEach.call(document.querySelectorAll('[data-compare-product]'), function (control) {
			var raw = control.getAttribute('data-compare-product') || '';
			var id = aliases[raw] || raw;
			var on = !!selected[id];
			control.setAttribute('aria-pressed', on ? 'true' : 'false');
			control.setAttribute('data-compare-selected', on ? 'true' : 'false');
			control.disabled = full && !on;
			if (full && !on) {
				control.setAttribute('data-compare-limit', 'reached');
			} else {
				control.removeAttribute('data-compare-limit');
			}
		});

		var el = chip();
		if (!el) {
			trackChip(false);
			return;
		}
		el.hidden = ids.length === 0;
		el.setAttribute('data-compare-count-value', String(ids.length));
		if (ids.length) {
			el.setAttribute('href', address(ids));
		}
		var count = el.querySelector('[data-compare-count]');
		if (count) {
			count.textContent = ids.length + '/' + limit;
		}
		trackChip(!el.hidden);
	}

	function toggle(id) {
		id = String(id || '');
		id = aliases[id] || id;
		if (!/^[1-9][0-9]*$/.test(id)) {
			return;
		}
		var ids = clean(selection);
		var at = ids.indexOf(id);
		if (at >= 0) {
			ids.splice(at, 1);
		} else if (ids.length >= max()) {
			return;
		} else {
			ids.push(id);
		}
		write(ids);
		paint();
	}

	/**
	 * The comparison page writes its own selection back: the address is the
	 * normalized list, so a refresh, a bookmark or a shared link leaves the
	 * tab agreeing with the page it is looking at.
	 */
	function syncFromPage() {
		var page = document.getElementById('linker-compare');
		if (!page) {
			return;
		}
		var raw = page.getAttribute('data-compare-ids') || '';
		var ids = raw === '' ? [] : raw.split(',');
		write(ids);
	}

	document.addEventListener('click', function (event) {
		var control = event.target && event.target.closest ? event.target.closest('[data-compare-product]') : null;
		if (!control) {
			return;
		}
		if (event.preventDefault) {
			event.preventDefault();
		}
		toggle(control.getAttribute('data-compare-product'));
	});

	window.addEventListener('pageshow', function (event) {
		if (event.persisted) {
			restore();
			syncFromPage();
			paint();
		}
	});

	window.linkerComparePaint = paint;
	aliases = identities();
	restore();
	syncFromPage();
	paint();

	var specToggle = document.querySelector('[data-compare-toggle-specs]');
	if (specToggle) {
		var comparison = specToggle.closest('#linker-compare');
		comparison.classList.add('is-specs-ready');
		specToggle.hidden = false;
		specToggle.addEventListener('click', function () {
			var expanded = comparison.classList.toggle('is-all-specs');
			specToggle.setAttribute('aria-expanded', String(expanded));
			specToggle.textContent = expanded ? specToggle.dataset.coreLabel : specToggle.dataset.allLabel;
		});
	}

	var differences = document.querySelector('[data-compare-differences]');
	if (differences) {
		differences.addEventListener('change', function () {
			document.querySelectorAll('#linker-compare [data-compare-different="false"]').forEach(function (row) {
				row.hidden = differences.checked;
			});
		});
	}

	var picker = document.querySelector('[data-compare-picker]');
	if (picker) {
		var input = picker.querySelector('input');
		var matches = picker.querySelector('[data-compare-matches]');
		var feedback = picker.querySelector('[role="status"]');
		var selection = clean(document.getElementById('linker-compare').dataset.compareIds.split(','));
		var lookup;
		var delay;
		input.addEventListener('input', function () {
			window.clearTimeout(delay);
			lookup?.abort();
			matches.replaceChildren();
			feedback.textContent = '';
			var term = input.value.trim();
			if (term.length < Number(picker.dataset.min)) return;
			var controller = new AbortController();
			lookup = controller;
			delay = window.setTimeout(async function () {
				var url = new URL(picker.dataset.searchUrl, document.baseURI);
				url.searchParams.set('q', term);
				url.searchParams.set('lang', picker.dataset.language);
				try {
					var response = await window.fetch(url, { signal: controller.signal });
					if (!response.ok) throw new Error(String(response.status));
					var result = await response.json();
					if (controller.signal.aborted) return;
					result.items.forEach(function (item) {
						var id = aliases[String(item.id)] || String(item.id);
						if (selection.includes(id)) return;
						var li = document.createElement('li');
						var link = document.createElement('a');
						link.href = picker.dataset.pageUrl + '?ids=' + selection.concat(id).join(',');
						link.rel = 'nofollow';
						link.textContent = item.title;
						if (item.sku) {
							var sku = document.createElement('small');
							sku.textContent = item.sku;
							link.append(sku);
						}
						li.append(link);
						matches.append(li);
					});
					if (!matches.children.length) feedback.textContent = picker.dataset.noMatches;
				} catch (error) {
					if (!controller.signal.aborted) feedback.textContent = picker.dataset.failed;
				}
			}, 200);
		});
	}

	var hub = document.querySelector('[data-compare-presets]');
	if (hub) {
		var tabs = Array.from(hub.querySelectorAll('[data-compare-preset-tab]'));
		var showAll = hub.querySelector('[data-compare-show-all]');
		function activateTab(selected) {
			showAll.setAttribute('aria-pressed', 'false');
			tabs.forEach(function (tab) {
				var active = tab === selected;
				tab.setAttribute('aria-selected', String(active));
				tab.tabIndex = active ? 0 : -1;
				document.getElementById(tab.getAttribute('aria-controls')).hidden = !active;
			});
		}
		tabs.forEach(function (tab, index) {
			tab.addEventListener('click', function (event) {
				event.preventDefault();
				activateTab(tab);
			});
			tab.addEventListener('keydown', function (event) {
				var next = {ArrowRight: (index + 1) % tabs.length, ArrowLeft: (index + tabs.length - 1) % tabs.length, Home: 0, End: tabs.length - 1}[event.key];
				if (next === undefined) return;
				event.preventDefault();
				activateTab(tabs[next]);
				tabs[next].focus();
			});
		});
		showAll.addEventListener('click', function () {
			if (showAll.getAttribute('aria-pressed') === 'true') {
				activateTab(tabs.find(function (tab) { return tab.getAttribute('aria-selected') === 'true'; }));
			} else {
				showAll.setAttribute('aria-pressed', 'true');
				hub.querySelectorAll('[data-preset-panel]').forEach(function (panel) { panel.hidden = false; });
			}
		});
		hub.querySelectorAll('[data-preset-differences]').forEach(function (box) {
			box.addEventListener('change', function () {
				var panel = box.closest('[data-preset-panel]');
				var identical = panel.querySelectorAll('[data-compare-different="false"]');
				panel.querySelector('[data-compare-all-differ]').hidden = !box.checked || identical.length > 0;
				identical.forEach(function (row) {
					row.hidden = box.checked;
				});
			});
		});
	}

}(window, document));
