/* Preserve the PDF href for copying and for clients without JavaScript. */
(() => {
	const paths = new Set(window.linkerPreviewPaths);
	const lang = document.documentElement.lang.startsWith('de') ? 'de' : 'en';

	// The hint just keeps small PDFs on their normal cacheable URLs.
	// DocumentAccess checks the entire URL, SHA, page and Woo permission.
	window.linkerDocumentPreviewURL = link => {
		if (!link.href || link.origin !== location.origin || link.search || link.hasAttribute('download')) {
			return link.href;
		}
		const url = new URL(link.href);
		const match = /^#page=([1-9]\d{0,2})$/.exec(url.hash);
		if (!url.pathname.endsWith('.pdf') || (url.hash && !match)) {
			return link.href;
		}
		let hint = 0;
		for (const char of url.pathname) {
			hint = (31 * hint + char.charCodeAt(0)) >>> 0;
		}
		if (!paths.has(hint)) {
			return link.href;
		}
		const page = match?.[1] || '1';
		url.searchParams.set('linker_preview', lang + '-' + page);
		url.hash = 'page=' + page;
		return url.href;
	};

	document.addEventListener('click', event => {
		if (event.defaultPrevented || event.button || event.altKey) {
			return;
		}
		// Genie links live in a shadow root. Keep native targets and modifier clicks.
		const link = event.composedPath().find(element => element instanceof HTMLAnchorElement);
		if (!link) {
			return;
		}
		const destination = window.linkerDocumentPreviewURL(link);
		if (destination === link.href) {
			return;
		}
		const original = link.getAttribute('href');
		link.href = destination;
		setTimeout(() => {
			if (link.href === destination) {
				link.setAttribute('href', original);
			}
		}, 0);
	});
})();
