// Canonical language pairs for the catalogue's seven hardware roles and its two inverter fixtures.
export const productPaths = [
	['saj-bc2-hv1'],
	['saj-bu2-5-0-hv1'],
	['saj-chs2-50k-t6-x'],
	[
		'goodwe-esa-gw29-999k-eta-g20-29-999-kw-three-phase-power-module',
		'goodwe-esa-gw29-999k-eta-g20-29-999-kw-dreiphasiges-leistungsmodul',
	],
	['saj-h2-10k-t3'],
	['saj-ats1-t63-a'],
	['goodwe-sec3000c-smart-energy-controller', 'goodwe-sec3000c-intelligente-energiesteuerung'],
	['chint-dtsu666'],
].flatMap(([en, de = en]) => ['/product/' + en + '/', '/de/produkt/' + de + '/']);

export function measureProduct({ state, live }) {
	const issues = [];
	const root = document.querySelector('#tv-storefront-pdp');
	const width = document.documentElement.clientWidth;
	const desktop = width >= 1024;
	const visible = (el) =>
		el.checkVisibility({ opacityProperty: true, visibilityProperty: true }) &&
		el.getBoundingClientRect().height > 0;
	const box = (el) => el.getBoundingClientRect();
	const overflowPx = Math.max(0, document.documentElement.scrollWidth - width);
	if (overflowPx) issues.push('Page overflow: ' + overflowPx);
	const expectedLeft = (width - (desktop ? 1328 : 358)) / 2;
	const rails = {};
	function rail(label, el, padded = true) {
		const rect = box(el),
			css = getComputedStyle(el);
		rails[label] = {
			left: rect.left + (padded ? parseFloat(css.paddingLeft) + parseFloat(css.borderLeftWidth) : 0),
			right: rect.right - (padded ? parseFloat(css.paddingRight) + parseFloat(css.borderRightWidth) : 0),
		};
	}
	rail('header', document.querySelector('#tv-header-v2 .tv-nav-frame'), false);
	rail('footer', document.querySelector('#tv-footer-v2 .tv-footer-container'), false);
	rail('crumbs', root.querySelector('.pdp-crumbs.sf-container'));
	rail('layout', root.querySelector('.pdp-layout.sf-container'));
	for (const [i, block] of [
		...root.querySelectorAll(
			'.pdp-content > .sf-container, .lk-grid-threshold.sf-container, .lk-guide-cards',
		),
	]
		.filter(visible)
		.entries()) {
		rail(block.id || block.className + ':' + i, block);
	}
	const edges = [{ left: expectedLeft, right: width - expectedLeft }, ...Object.values(rails)];
	const shellDriftPx = Math.max(
		...['left', 'right'].map(
			(side) => Math.max(...edges.map((r) => r[side])) - Math.min(...edges.map((r) => r[side])),
		),
	);
	if (shellDriftPx > (live ? 0 : 1)) issues.push('PDP rail drift: ' + shellDriftPx);
	const rawDimensions = root.innerText.match(/(?:M?\d+(?:[.,]\d+)?)(?:\s*\*\s*\d+(?:[.,]\d+)?)+/g) || [];
	if (rawDimensions.length) issues.push('Unformatted dimensions: ' + [...new Set(rawDimensions)].join(', '));
	if (
		location.pathname.endsWith('/saj-bc2-hv1/') &&
		root.querySelectorAll('.pdp-matrix-links a.pdp-matrix-link').length !== 2
	)
		issues.push('Missing BC2 matrix link pair');
	for (const card of root.querySelectorAll('.pdp-related li.product')) {
		const register = card.querySelector('.linker-create-account');
		if (register && !register.closest('.price')?.querySelector('.linker-price-login'))
			issues.push('Related product account links are outside its price row');
	}
	const launcher = document.querySelector('.linker-genie-open');
	if (launcher && visible(launcher)) {
		const bubble = box(launcher);
		for (const action of [...root.querySelectorAll('.pdp-buy-inner .pdp-btn, .pdp-mobile-action a')].filter(visible)) {
			const a = box(action);
			if (a.left < bubble.right && bubble.left < a.right && a.top < bubble.bottom && bubble.top < a.bottom)
				issues.push('Genie launcher covers ' + action.textContent.trim());
		}
	}
	const gaps = [];
	for (const group of root.querySelectorAll('.pdp-price, .pdp-matrix-links, .pdp-related .price')) {
		const links = [...group.querySelectorAll('a')].filter(visible);
		for (let i = 1; i < links.length; ++i) {
			const a = box(links[i - 1]),
				b = box(links[i]);
			if (Math.min(a.bottom, b.bottom) <= Math.max(a.top, b.top)) continue;
			const gap = Math.max(b.left - a.right, a.left - b.right);
			gaps.push(gap);
			if (gap < 8) issues.push('Link gap in ' + group.className + ': ' + gap);
		}
	}
	const matrices = [];
	for (const table of root.querySelectorAll('.lk-series-matrix-table')) {
		const cells = [...table.querySelectorAll('tbody td')];
		const empty = cells.filter((cell) => cell.textContent.trim() === '—').length;
		matrices.push({ cells: cells.length, empty });
		if (!cells.length || empty / cells.length >= 0.25)
			issues.push('Series matrix dash cells: ' + empty + '/' + cells.length);
	}
	for (const guide of root.querySelectorAll('.lk-guide-cards')) {
		const cards = [...guide.children].filter(visible).map(box);
		if (cards.length === 4 && new Set(cards.map((r) => r.top)).size !== (desktop ? 2 : 4))
			issues.push('Guide grid is not balanced');
	}
	for (const side of [...root.querySelectorAll('.pdp-faq-side')].filter(visible)) {
		const main = root.querySelector('.pdp-faq-main');
		if (box(side).height > 320 || (desktop && box(side).width >= box(main).width))
			issues.push('FAQ image exceeds its side column');
	}
	for (const passport of root.querySelectorAll('.pdp-customs-card')) {
		const blocks = [...passport.children].filter(visible).map(box);
		if (blocks.slice(1).some((el, i) => el.top - blocks[i].bottom < 14))
			issues.push('Customs passport spacing is below 14px');
	}
	const facts = [...root.querySelectorAll('.pdp-intro-facts > .pdp-intro-fact')];
	if (location.pathname.includes('gw29-999k-eta-g20') && facts.length !== 5)
		issues.push('Missing five overview facts');
	if (facts.length === 5) {
		const last = box(facts.at(-1)),
			frame = box(facts[0].parentElement);
		if (Math.abs(last.right - frame.right) > 1 || (!desktop && Math.abs(frame.width - last.width) > 1))
			issues.push('Fifth overview fact is misaligned');
	}
	const brokenImages = [...document.images]
		.filter((img) => visible(img) && (!img.complete || !img.naturalWidth))
		.map((img) => img.currentSrc || img.src);
	if (brokenImages.length) issues.push('Broken images: ' + brokenImages.length);
	const purchase = root.querySelector(desktop ? '.pdp-purchase .pdp-price' : '.pdp-mobile-action .pdp-price');
	const hasGate = [...purchase.querySelectorAll('.pdp-price-login')].some(visible);
	const hasPrice = [...purchase.querySelectorAll('.pdp-price-net')].some(visible);
	if (!visible(purchase) || hasGate !== (state === 'guest') || hasPrice !== (state === 'b2b'))
		issues.push('Purchase panel does not match ' + state);
	if (state === 'guest' && root.querySelector('.woocommerce-Price-amount, .pdp-price-net'))
		issues.push('Guest product exposes a price');
	if (document.querySelectorAll('script[type="application/ld+json"]').length !== 1)
		issues.push('Expected one unified JSON-LD graph');
	const graph = JSON.parse(document.querySelector('head #linker-schema-graph').textContent)['@graph'];
	const types = (node) => (Array.isArray(node['@type']) ? node['@type'] : [node['@type']]);
	if (graph.some((node) => types(node).some((type) => type === 'Product' || type === 'ProductGroup')))
		issues.push('Retail Product or ProductGroup leaked into public JSON-LD');
	const url = location.href;
	const webpage = graph.find((node) => types(node).includes('ItemPage'));
	const entity = graph.find((node) => node['@type'] === 'Thing' && node['@id'] === url + '#product');
	const sku = entity?.identifier?.find((p) => p.propertyID === 'sku')?.value;
	const productName = entity?.name;
	if (
		!webpage ||
		!entity ||
		webpage.mainEntity?.['@id'] !== entity['@id'] ||
		entity.mainEntityOfPage !== url ||
		!sku ||
		!productName ||
		entity.url !== url ||
		!root.querySelector('.pdp-sku').textContent.trim().endsWith(sku)
	)
		issues.push('Equipment ItemPage and Thing identity mismatch');
	if (
		/"(?:offers|price|priceCurrency|lowPrice|highPrice|priceSpecification)"\s*:/i.test(JSON.stringify(graph))
	)
		issues.push('Commercial fields in public JSON-LD');
	return {
		rails,
		shellDriftPx,
		overflowPx,
		minLinkGapPx: gaps.length ? Math.min(...gaps) : null,
		matrices,
		rawDimensions,
		brokenImages,
		sku,
		productName,
		issues,
	};
}

export function verifyProductMarkdown(body, geometry, url) {
	const lines = body.split(/\r?\n/);
	return (
		lines[0] === '# ' + geometry.productName &&
		lines.includes('> URL: ' + url) &&
		lines.includes('- **SKU**: ' + geometry.sku) &&
		!/(?:M?\d)\s*\*\s*\d|[€$£]\s*\d|\d[.,\d\s]*\s*(?:€|EUR\b|USD\b|GBP\b)/i.test(body)
	);
}

// Only local review exercises tier buttons. Production readback inspects the default selection.
export async function verifyTiers(page, { live, path }) {
	const bars = page.locator('.pdp-tier-bar');
	const issues = [];
	const count = await bars.count();
	if (!count && path.endsWith('/saj-bc2-hv1/')) issues.push('Missing BC2 voltage tier selector');
	for (const bar of await bars.all()) {
		const buttons = bar.locator('button[data-pdp-tier-btn]');
		const chips = page.locator('.pdp-intro-facts .lk-volt-chip[data-tier-index]');
		const size = await buttons.count();
		if (size < 3 || (await chips.count()) !== size) {
			issues.push('Tier controls and voltage bands differ');
			continue;
		}
		async function selection(index) {
			const selected = await buttons.evaluateAll((items) =>
				items.filter((b) => b.matches('.is-active[aria-pressed="true"]')).map((b) => b.dataset.pdpTierBtn),
			);
			const highlighted = await chips.evaluateAll((items) =>
				items.filter((c) => c.classList.contains('is-active')).map((c) => c.dataset.tierIndex),
			);
			if (
				selected.length !== 1 ||
				highlighted.length !== 1 ||
				selected[0] !== String(index) ||
				highlighted[0] !== selected[0]
			)
				issues.push('Incorrect active voltage tier: ' + index);
		}
		await selection(0);
		if (!live) {
			for (let i = 1; i < size; ++i) {
				await buttons.nth(i).click({ timeout: 5000 });
				await selection(i);
			}
			await buttons.first().click({ timeout: 5000 });
			await selection(0);
		}
	}
	return issues;
}
