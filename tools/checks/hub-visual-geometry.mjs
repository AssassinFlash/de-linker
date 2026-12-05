// Both canonical languages are explicit because the journal and Woo endpoints have different route translations.
const selections = '?ids=6321,1961,1959';
const pairs = [
	['matrix', '/inverter-battery-compatibility/', '/de/wechselrichter-speicher-kompatibilitaet/'],
	['brand', '/inverter-battery-compatibility/saj/', '/de/wechselrichter-speicher-kompatibilitaet/saj/'],
	['compare', '/compare-products/' + selections, '/de/produkte-vergleichen/' + selections],
	['library', '/faq-download/', '/de/faq-dokumente/'],
	['compliance', '/eu-grid-compliance/zerez-id-nelev/', '/de/eu-netzkonformitaet/zerez-id-nelev/'],
	['planner', '/solution-configurator/', '/de/loesungskonfigurator/'],
	['solution', '/solution/', '/de/loesung/'],
	['commercial', '/solution/commercial-storage/', '/de/loesung/gewerbespeicher/'],
	['utility', '/solution/utility-storage/', '/de/loesung/grossspeicher/'],
	['services', '/services-support/', '/de/kundendienst/'],
	['expert', '/about/chester-john/', '/de/ueber-uns/chester-john/'],
	[
		'article',
		'/solar-plus-storage-commissioning-checklist/',
		'/de/solar-speicher-inbetriebnahme-checkliste/',
	],
	['account', '/my-account/', '/de/mein-konto/'],
	['cart', '/cart/', '/de/loesungsentwurf/'],
	['inquiry', '/proforma-request/', '/de/proforma-anfrage/'],
];
export const hubRoutes = new Map(
	pairs.flatMap(([kind, en, de]) => [
		[en, kind],
		[de, kind],
	]),
);
export const isTransaction = (kind) => ['account', 'cart', 'inquiry'].includes(kind);

export const turnstileOrigin = 'https://challenges.cloudflare.com';

export function turnstileDiagnostic(source, frames, message) {
	if (
		!source.startsWith(turnstileOrigin + '/cdn-cgi/challenge-platform/') ||
		!frames.some((frame) => frame.parentFrame() && frame.url() === source)
	) return null;

	if (
		message === '%c%d font-size:0;color:transparent NaN' ||
		message === '%c%o font-size:0;color:transparent {}'
	) return 'devToolsProbe';

	if (
		message === "Fetch API cannot load data:,. Refused to connect because it violates the document's Content Security Policy." ||
		/^Connecting to 'data:,' violates the following Content Security Policy directive: "connect-src 'self'(?: https:\/\/[^\s"]+)+"\. The action has been blocked\.$/.test(message)
	) return 'emptyDataCsp';

	return null;
}

// The public-intake configurator starts without a session; a signed-in local review opens its isolated workspace.
export const isLocalPlannerStartup = (path) =>
	/^\/wp-json\/linker\/v1\/planner\/(?:bootstrap|scope|rpc\/(?:projects\/list|recovery\/scopes))$/.test(path);

export function measureHub({ kind, live, state }) {
	const root = document.documentElement;
	const width = root.clientWidth;
	const desktop = width >= 1024;
	const issues = [];
	const rails = {};
	const minLeft = Math.max(16, (width - 1328) / 2);
	const rect = (e) => e.getBoundingClientRect();
	const visible = (e) =>
		e &&
		e.checkVisibility({ visibilityProperty: true, opacityProperty: true }) &&
		rect(e).height > 0 &&
		rect(e).width > 0;
	function collect(selector, contentBox = false) {
		const nodes = [...document.querySelectorAll(selector)].filter(visible);
		if (!nodes.length) issues.push('Missing rail: ' + selector);
		for (const [i, e] of nodes.entries()) {
			const css = getComputedStyle(e);
			const r = rect(e);
			rails[selector + (nodes.length > 1 ? ' #' + (i + 1) : '')] = {
				left: r.left + (contentBox ? parseFloat(css.paddingLeft) + parseFloat(css.borderLeftWidth) : 0),
				right: r.right - (contentBox ? parseFloat(css.paddingRight) + parseFloat(css.borderRightWidth) : 0),
			};
		}
	}
	collect('#tv-header-v2 .tv-nav-frame');
	collect('#tv-footer-v2 .tv-footer-container');
	const topbar = '.lk-topbar > .lk-container';
	const shells = {
		matrix: '#linker-compatibility-matrix',
		brand: '#linker-compatibility-matrix',
		compare: '#container-content-compare',
		library: '.linker-library-wrap',
		compliance: '.lk-ch-page',
		planner: '.sc-static-guide',
		solution: '#tv-solution-v1 ' + topbar,
		commercial: '#tv-cs-page-v1 ' + topbar,
		utility: '#tv-utility-page-v1 ' + topbar,
		services: '#service-redesign ' + topbar,
		expert: '.lk-ep-page',
		article: '.reader-layout',
		account: '#container-content-account',
		cart: '#container-content-cart',
		inquiry: '#container-content-checkout',
	};
	collect(shells[kind], ['compare', 'account', 'cart', 'inquiry'].includes(kind));
	if (kind === 'planner') collect('[data-linker-planner] .sc-tool-identity', true);
	if (kind === 'article') collect('.reader-topbar', true);
	if (kind === 'commercial') {
		collect('#services .lk-project-journey');
		collect('#utility-scale-routing .lk-container');
	}
	if (['solution', 'commercial', 'utility'].includes(kind)) {
		for (const selector of ['#engineering-matrices.lk-sol-matrices', '.lk-solution-products']) {
			if (document.querySelector(selector)) collect(selector);
		}
	}
	if (kind === 'account') {
		const layout = state === 'guest' ? '.linker-auth-unit' : '.linker-account-layout';
		const panels = [...document.querySelectorAll(layout + ' > *')].filter(visible).map(rect);
		if (panels.length)
			rails['Account panels'] = {
				left: Math.min(...panels.map((p) => p.left)),
				right: Math.max(...panels.map((p) => p.right)),
			};
		else issues.push('Missing account panels');
		if (state === 'guest' && visible(document.querySelector('.linker-auth-recovery')))
			issues.push('Password recovery starts expanded');
	}
	if (kind === 'cart') collect('#tv-storefront-cart');
	if (kind === 'inquiry') collect('#tv-woo-b2b-checkout');
	const railValues = [{ left: minLeft, right: width - minLeft }, ...Object.values(rails)];
	const shellDriftPx = Math.max(
		...['left', 'right'].map(
			(side) => Math.max(...railValues.map((r) => r[side])) - Math.min(...railValues.map((r) => r[side])),
		),
	);
	if (shellDriftPx > (live ? 0 : 1)) issues.push('Shell drift: ' + shellDriftPx);
	const overflowPx = Math.max(0, root.scrollWidth - width);
	if (overflowPx) issues.push('Page overflow: ' + overflowPx);
	const brokenImages = [...document.images]
		.filter((e) => visible(e) && (!e.complete || !e.naturalWidth))
		.map((e) => e.currentSrc || e.src);
	if (brokenImages.length) issues.push('Broken images: ' + brokenImages.length);
	const pillGaps = [];
	const groups = '.lk-matrix-brand-strip, .lk-matrix-filters, .linker-library-tablist, .lk-sol-toolkit-bar, .lk-matrix-toolkit-strip > div';
	for (const group of document.querySelectorAll(groups)) {
		const controls = [...group.querySelectorAll('a,button')].filter(visible);
		for (let i = 1; i < controls.length; i++) {
			const a = rect(controls[i - 1]);
			const b = rect(controls[i]);
			if (Math.min(a.bottom, b.bottom) <= Math.max(a.top, b.top)) continue;
			const gap = Math.max(a.left - b.right, b.left - a.right);
			pillGaps.push(gap);
			if (gap < 8) issues.push('Pill gap: ' + group.className + ' ' + gap);
		}
	}
	for (const tab of [...document.querySelectorAll('.ss-stage-tab, [id^="us-stage-tab-"]')].filter(visible)) {
		const badge = tab.querySelector('.num,span');
		if (!visible(badge)) continue;
		const title = [...tab.childNodes]
			.slice([...tab.childNodes].indexOf(badge) + 1)
			.find((node) => node.textContent.trim() && (node.nodeType === Node.TEXT_NODE || visible(node)));
		if (!title) continue;
		const range = document.createRange();
		range.selectNodeContents(title);
		const a = rect(badge);
		const b = [...range.getClientRects()].find((r) => r.width > 0 && r.height > 0);
		if (!b) continue;
		if (Math.min(a.bottom, b.bottom) > Math.max(a.top, b.top) && b.left - a.right < 8)
			issues.push('Stage number touches title: ' + tab.id);
	}
	let gridRows = [];
	const gridSelector = {
		article: '.lk-blog-equipment .lk-model-links',
		expert: '.lk-ep-guides ul',
		compliance: '.lk-ch-models',
	}[kind];
	if (gridSelector) {
		const grid = document.querySelector(gridSelector);
		const cells = grid ? [...grid.children].filter(visible) : [];
		const tops = [];
		for (const cell of cells) {
			const r = rect(cell);
			let i = tops.findIndex((y) => Math.abs(y - r.top) <= 1);
			if (i < 0) {
				i = tops.length;
				tops.push(r.top);
				gridRows.push(0);
			}
			gridRows[i]++;
		}
		if (!cells.length) issues.push('Missing cards in ' + gridSelector);
		if (
			kind === 'article' &&
			(cells.length !== 5 || (desktop ? gridRows.join(',') !== '2,3' : gridRows.some((n) => n !== 1)))
		)
			issues.push('Equipment card rows: ' + gridRows);
		if (kind === 'expert' && desktop && cells.length % 2 && gridRows[0] !== 1)
			issues.push('Expert guide lead does not span both columns');
		if (desktop && gridRows.length && gridRows.at(-1) === 1 && cells.length > 1)
			issues.push('Orphan final card in ' + gridSelector);
		if (kind === 'compliance' && desktop && gridRows.some((n) => n !== 4))
			issues.push('ZEREZ model rows: ' + gridRows);
	}
	const library =
		kind === 'library'
			? [...document.querySelectorAll('[data-library-panel]')]
					.filter(visible)
					.map((el) => el.dataset.libraryPanel)
			: [];
	if (kind === 'library' && library.join(',') !== 'documents')
		issues.push('Library opened panels: ' + library);
	if (kind === 'compare') {
		const columns = document.querySelectorAll('.linker-compare-column');
		if (columns.length !== 3) issues.push('Expected 3 selected comparison products, found ' + columns.length);
		if (
			!document.querySelector('[data-compare-toggle-specs]') ||
			[...document.querySelectorAll('tr[data-compare-tier="extended"]')].some(visible)
		)
			issues.push('Extended comparison specs are not collapsed');
	}
	const heroContrast = {};
	if (kind === 'compliance') {
		const luminance = (color) => {
			const rgb = color.match(/[\d.]+/g).slice(0, 3).map(Number);
			return rgb.reduce((sum, channel, i) => {
				const value = channel / 255;
				const linear = value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
				return sum + linear * [0.2126, 0.7152, 0.0722][i];
			}, 0);
		};
		const hero = document.querySelector('.lk-ch-hero');
		const background = luminance(getComputedStyle(hero).backgroundColor);
		for (const [selector, minimum] of [['h1', 3], ['.lk-ch-lead p', 4.5]]) {
			const elements = [...hero.querySelectorAll(selector)].filter(visible);
			if (!elements.length) issues.push('Missing compliance hero text: ' + selector);
			for (const [index, element] of elements.entries()) {
				const foreground = luminance(getComputedStyle(element).color);
				const ratio = (Math.max(background, foreground) + 0.05) / (Math.min(background, foreground) + 0.05);
				heroContrast[selector + ' #' + (index + 1)] = ratio;
				if (ratio < minimum) issues.push('Compliance hero contrast: ' + selector + ' ' + ratio.toFixed(2));
			}
		}
	}
	if (kind === 'commercial' && document.querySelectorAll('#services .lk-journey-steps > li').length !== 5)
		issues.push('Missing commercial project stages');
	if (kind === 'matrix' && !document.querySelector('#linker-compatibility-matrix details.lk-matrix-cond'))
		issues.push('Missing native pairing disclosures');
	let cookie = null;
	if (state === 'guest') {
		const banner = document.querySelector('.cky-consent-container');
		if (!visible(banner)) issues.push('No first-visit consent bar');
		else {
			const r = rect(banner);
			const headerLink = document.querySelector('#tv-header-v2 .tv-brand');
			const linkBox = rect(headerLink);
			const headerHit = document.elementFromPoint(
				(linkBox.left + linkBox.right) / 2,
				(linkBox.top + linkBox.bottom) / 2,
			);
			const bodyHit = document.elementFromPoint(width / 2, Math.min(innerHeight / 2, r.top - 6));
			const backgroundHit =
				!!bodyHit &&
				!bodyHit.closest('.cky-consent-container,.cky-overlay,[inert]') &&
				headerLink.contains(headerHit);
			cookie = { top: r.top, bottomGap: innerHeight - r.bottom, left: r.left, right: r.right, backgroundHit };
			if (
				r.top <= innerHeight / 2 ||
				Math.abs(cookie.bottomGap - 16) > 1 ||
				Math.abs(r.left - minLeft) > 1 ||
				Math.abs(r.right - width + minLeft) > 1 ||
				!backgroundHit
			)
				issues.push('First-visit consent bar blocks the page or misses its bottom rail');
		}
	}
	return {
		issues,
		rails,
		shellDriftPx,
		overflowPx,
		brokenImages,
		gridRows,
		heroContrast,
		cookie,
		minPillGapPx: pillGaps.length ? Math.min(...pillGaps) : null,
		documentHeight: root.scrollHeight,
	};
}

// On the disposable review site, exercise controls whose compact initial view hides additional content.
export async function verifyHubControls(page, kind) {
	const issues = [];
	async function clickInView(control) {
		await control.evaluate((el) => el.scrollIntoView({ block: 'center', behavior: 'instant' }));
		await control.click({ timeout: 5000 });
	}
	if (kind === 'library') {
		await clickInView(page.locator('#linker-library-tab-faq'));
		if (
			!(await page.locator('[data-library-panel="faq"]').isVisible()) ||
			(await page.locator('[data-library-panel="documents"]').isVisible())
		) {
			issues.push('FAQ tab does not switch exclusively to questions');
		}
		await clickInView(page.locator('#linker-library-tab-documents'));
	}
	if (kind === 'compare') {
		const toggle = page.locator('[data-compare-toggle-specs]');
		await clickInView(toggle);
		if (!(await page.locator('tr[data-compare-tier="extended"]').first().isVisible()))
			issues.push('Full comparison does not reveal additional specifications');
		await clickInView(toggle);
	}
	if (kind === 'matrix') {
		const disclosure = page.locator('#featured-pairings details.lk-matrix-cond').first();
		await clickInView(disclosure.locator(':scope > summary'));
		if (!(await disclosure.locator('.lk-cond-full').isVisible()))
			issues.push('Featured pairing conditions remain hidden');
		await clickInView(disclosure.locator(':scope > summary'));
	}
	if (kind === 'brand') {
		const filters = page.locator('.lk-matrix-filters').first();
		const choice = filters.locator('button[data-series-filter]').nth(1);
		await clickInView(choice);
		const selected = await choice.getAttribute('data-series-filter');
		const open = filters.locator('..').locator('details[data-matrix-series][open]');
		if ((await open.count()) !== 1 || (await open.getAttribute('data-matrix-series')) !== selected) {
			issues.push('Series filter did not open the selected group');
		} else {
			const disclosure = open.locator('details.lk-matrix-cond').first();
			if (await disclosure.count()) {
				await clickInView(disclosure.locator(':scope > summary'));
				if (!(await disclosure.locator('.lk-cond-full').isVisible()))
					issues.push('Selected pairing conditions remain hidden');
			}
		}
		await clickInView(filters.locator('button[data-series-filter=""]'));
	}
	return issues;
}
