/** Register before the archive markup arrives so the first tap opens the filters. */
(function (document) {
	'use strict';

	var narrow = window.matchMedia?.('(max-width: 860px)');

	function setOpen(open, layoutChanged = false) {
		var opener = document.getElementById('product-filter-open');
		var panel = document.getElementById('sidebar-filters');
		var close = document.getElementById('product-filter-close');
		if (!opener || !panel || !close || (open && narrow?.matches === false)) {
			return;
		}

		document.body.classList.toggle('product-filter-open', open);
		opener.setAttribute('aria-expanded', open ? 'true' : 'false');
		panel.classList.toggle('is-mobile-open', open);
		if (!layoutChanged) {
			(open ? close : opener).focus();
		} else if ([document.body, close, document.getElementById('product-filter-apply')].includes(document.activeElement)) {
			// The drawer controls disappear on desktop. Keep an active facet focused.
			panel.querySelector('a[href]')?.focus({preventScroll: true});
		}
	}

	// The two layouts share the same controls. Only the phone owns a drawer.
	narrow?.addEventListener('change', function (screen) {
		if (!screen.matches && document.body?.classList.contains('product-filter-open')) {
			setOpen(false, true);
		} else if (screen.matches && document.getElementById('sidebar-filters')?.contains(document.activeElement)) {
			document.getElementById('product-filter-open')?.focus({preventScroll: true});
		}
	});

	// LanguageLinks renders the translated category paths and validated facets.
	// Reuse those destinations for every switch without adding a history entry per keystroke.
	function syncNavigation(archive, source) {
		var selector = 'a[data-linker-language-choice][href]';
		var links = new Map();
		source.querySelectorAll(selector).forEach(link => {
			links.set(link.dataset.linkerLanguageChoice, new URL(link.getAttribute('href'), archive).href);
		});
		archive.hash = window.location.hash;
		window.history.replaceState(window.history.state, '', archive.href);
		document.querySelectorAll(selector).forEach(link => {
			var href = links.get(link.dataset.linkerLanguageChoice);
			if (href) link.href = href;
		});
	}

	// Use the archive itself so a search includes models on every page and honours active facets.
	var delay;
	var pending;
	document.addEventListener('input', function (event) {
		var input = event.target;
		if (input.id !== 'search-box' || !input.form) return;
		var form = input.form;
		var listing = document.querySelector('[data-catalog-listing]');
		var status = document.querySelector('[data-catalog-search-status]');
		var sidebar = document.getElementById('sidebar-filters');
		if (!listing || !sidebar) return;
		clearTimeout(delay);
		pending?.abort();
		var controller = new AbortController();
		pending = controller;
		if (status) status.textContent = '';
		listing.setAttribute('aria-busy', 'true');
		delay = setTimeout(async function () {
			var url = new URL(form.action, document.baseURI);
			url.search = new URLSearchParams(new FormData(form)).toString();
			if (!input.value.trim()) url.searchParams.delete('q');
			try {
				var response = await fetch(url, {credentials: 'same-origin', signal: controller.signal});
				if (!response.ok) throw new Error(String(response.status));
				var source = document.createElement('template');
				source.innerHTML = await response.text();
				if (controller.signal.aborted) return;
				var result = source.content.querySelector('[data-catalog-listing]');
				var filters = source.content.getElementById('sidebar-filters');
				if (!result || !filters) throw new Error('Missing catalogue results');
				var focused = sidebar.contains(document.activeElement) ? document.activeElement : null;
				// Keep the visitor's range controls while the new forms supply the current query.
				filters.querySelectorAll('.frange input[type="number"][name]').forEach(field => {
					var existing = sidebar.querySelector('.frange input[type="number"][name="' + field.name + '"]');
					if (existing) field.replaceWith(existing);
				});
				// The footer inquiry also carries the current product selection.
				for (const selector of ['.wb-hub-context', '.linker-contact-products']) {
					const next = source.content.querySelector(selector);
					if (next) document.querySelector(selector)?.replaceWith(next);
				}
				document.querySelector('.lk-equipment-index')?.remove();
				var index = source.content.querySelector('.lk-equipment-index');
				listing.replaceWith(result);
				if (index) result.after(index);
				sidebar.replaceChildren(...filters.childNodes);
				syncNavigation(new URL(response.url || url.href), source.content);
				if (focused) {
					var replacement = focused.isConnected ? focused : focused.id && document.getElementById(focused.id);
					if (!replacement && focused.matches('a[href]')) {
						replacement = Array.from(sidebar.querySelectorAll('a[href]')).find(link => link.href === focused.href);
					}
					if (!replacement) {
						replacement = document.body.classList.contains('product-filter-open') ? document.getElementById('product-filter-close') : input;
					}
					replacement?.focus({preventScroll: true});
				}
				window.linkerComparePaint?.();
			} catch (error) {
				if (!controller.signal.aborted) {
					listing.removeAttribute('aria-busy');
					if (status) status.textContent = form.dataset.searchFailed;
				}
			}
		}, 250);
	});

	document.addEventListener('change', function (event) {
		if (event.target.id === 'sort-select') event.target.form.requestSubmit();
	});

	document.addEventListener('click', function (event) {
		var button = event.target.closest?.('button');
		if (!button) {
			return;
		}
		if (button.id === 'product-filter-open') {
			setOpen(true);
		} else if (button.id === 'product-filter-close' || button.id === 'product-filter-apply') {
			setOpen(false);
		}
	});
	document.addEventListener('keydown', function (event) {
		if (event.key === 'Escape' && document.body?.classList.contains('product-filter-open')) {
			setOpen(false);
		}
	});
}(document));
