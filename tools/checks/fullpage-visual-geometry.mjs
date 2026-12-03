// --scope all (default), archive, pdp, v3, or living-proof selects the screenshot and geometry suite.
// Local: LINKER_E2E_INSTANCE selects a review site with an approved eight-item draft.
// Live: --live https://de-linker.com uses a fresh guest context. --b2b-state explicitly adds a session.
import { mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { homedir } from 'node:os';
import { join } from 'node:path';
import { parseArgs } from 'node:util';
import { hubRoutes, measureHub, verifyHubControls, isTransaction, isLocalPlannerStartup, turnstileOrigin, turnstileDiagnostic } from './hub-visual-geometry.mjs';
import { productPaths, measureProduct, verifyProductMarkdown, verifyTiers } from './product-visual-geometry.mjs';
import { instance } from '../../tests/e2e/lib/instance.ts';
import { measureVerticalRhythm } from '../../tests/e2e/lib/vertical-rhythm.ts';

const { chromium } = createRequire(new URL('../../tests/e2e/package.json', import.meta.url))('playwright');
const { values } = parseArgs({
	options: {
		scope: { type: 'string', default: 'all' },
		live: { type: 'string' },
		base: { type: 'string' },
		'b2b-state': { type: 'string' },
		out: { type: 'string', default: join(homedir(), 'de-linker-data/acceptance/visual-batch-v3') },
	},
});
const live = Boolean(values.live);
const review = !live && !values.base ? instance(process.env.LINKER_E2E_INSTANCE ?? 'visualv3') : null;
const base = new URL(values.live ?? values.base ?? review.url);
if (values.scope === 'living-proof') {
	const { livingProofReadback } = await import('./living-proof-geometry.mjs');
	await livingProofReadback(chromium, base, values.out);
	process.exit(0);
}
const stateFile =
	values['b2b-state'] ??
	(!live && (process.env.LINKER_VISUAL_B2B_STATE || (review && join(review.dir, 'run/visual-partner.json'))));
if (!live && (!['127.0.0.1', 'localhost', '[::1]'].includes(base.hostname) || !stateFile)) {
	throw new Error(
		'Local checks require a loopback review site and --b2b-state with an approved eight-item draft.',
	);
}
const states = stateFile ? ['guest', 'b2b'] : ['guest'];
if (!['all', 'archive', 'pdp', 'v3'].includes(values.scope)) throw new Error('--scope must be all, archive, pdp or v3');
const archivePaths = [
	'/products/',
	'/de/produkte/',
	'/product-category/home-storage/',
	'/de/produkt-kategorie/heimspeicher/',
	'/product-category/commercial-storage/',
	'/de/produkt-kategorie/gewerbespeicher/',
	'/brand/saj/',
	'/brand/goodwe/',
];
const suites = { archive:archivePaths, pdp:productPaths, v3:[...hubRoutes.keys()] };
const routes = values.scope === 'all' ? Object.values(suites).flat() : suites[values.scope];
const viewports = [
	{ width: 1440, height: 900 },
	{ width: 390, height: 844 },
];
const probeCode = readFileSync(new URL('../../tests/visual/layout-probes.js', import.meta.url), 'utf8')
	.trimEnd()
	.replace(/;$/, '');
const layoutProbe = new Function('return (' + probeCode + ');')();
const overlays = [
	'.cky-consent-bar',
	'.cky-consent-container',
	'#cookie-law-info-bar',
	'#linker-genie-mount',
	'.linker-genie',
	'.linker-genie-panel',
	'.linker-genie-peek',
	'.lk-glass-dock',
	'.lk-proactive-advisor',
	'.lk-mobile-cta-bar',
	'.woocommerce-store-notice',
	'[class*="skip-link"]',
];

async function settle(page) {
	await page.evaluate(async () => {
		await document.fonts.ready;
		const frame = () => new Promise((resolve) => requestAnimationFrame(resolve));
		for (let y = 0; y < document.documentElement.scrollHeight; y += innerHeight) {
			scrollTo({ top: y, behavior: 'instant' });
			await frame();
			await frame();
		}
		scrollTo({ top: 0, behavior: 'instant' });
		const images = Array.from(document.images).filter((img) =>
			img.checkVisibility({ visibilityProperty: true, opacityProperty: true }),
		);
		await Promise.allSettled(images.map((img) => img.decode()));
		await frame();
	});
}

function measureHeader({ state, live }) {
	const issues = [];
	const header = document.querySelector('#tv-header-v2');
	const draft = header.querySelector('.tv-desktop-actions .tv-header-cart-link');
	const label = draft.querySelector('.tv-header-utility-label').getBoundingClientRect();
	const badge = draft.querySelector('.tv-b2b-acct-count');
	const compact = header.dataset.tvActionsCompact;
	const count = badge?.textContent.trim() || '0';
	if (document.body.classList.contains('logged-in') !== (state === 'b2b')) issues.push('Wrong login state');
	if ((state === 'guest' && count !== '0') || (state === 'b2b' && !live && count !== '8'))
		issues.push('Unexpected draft count: ' + count);
	if (innerWidth === 1440 && document.documentElement.lang.startsWith('en')) {
		if (compact !== 'false' || label.width <= 1) issues.push('Solution draft label collapsed');
		if (badge) {
			const b = badge.getBoundingClientRect();
			if (b.left < label.right && label.left < b.right && b.top < label.bottom && label.top < b.bottom) {
				issues.push('Draft count overlaps the label');
			}
		}
	}
	return { compact, count, issues };
}

function measureArchive({ live, state }) {
	const root = document.querySelector('#linker-products');
	const section = root.querySelector('.product-results');
	const desktop = innerWidth >= 1024;
	const issues = [];
	const limit = live ? 0 : 1;
	const visible = (el) =>
		el.checkVisibility({ opacityProperty: true, visibilityProperty: true }) &&
		el.getBoundingClientRect().height > 0;
	const children = (parent) => Array.from(parent.children).filter(visible);
	const rect = (el) => el.getBoundingClientRect();
	const edges = (el) => ({ left: rect(el).left, right: rect(el).right });
	const edgeDrift = (items) =>
		Math.max(
			...['left', 'right'].map((side) => {
				const values = items.map((item) => item[side]);
				return Math.max(...values) - Math.min(...values);
			}),
		);
	const viewport = document.documentElement.clientWidth;
	const overflowPx = Math.max(0, document.documentElement.scrollWidth - viewport);
	if (overflowPx) issues.push('Horizontal overflow: ' + overflowPx);
	const net = desktop ? 1328 : 358;
	const expected = { left: (viewport - net) / 2, right: (viewport + net) / 2 };
	const rails = {};
	for (const selector of [
		'#tv-header-v2 .tv-nav-frame',
		'.wb-bar.sf-container',
		'.product-layout.sf-container',
		'#tv-footer-v2 .tv-footer-container',
	]) {
		rails[selector] = edges(document.querySelector(selector));
	}
	const shellDriftPx = edgeDrift([expected, ...Object.values(rails)]);
	if (shellDriftPx > limit) issues.push('Shell edge drift: ' + shellDriftPx);
	const columns = {};
	for (const element of section.querySelectorAll(
		'#product-grid, .lk-series-matrix, .lk-guide-mesh, #archive-faq, .linker-contact-invitation',
	)) {
		columns[element.id || element.classList[0]] = edges(element);
	}
	if (!section.querySelector('.linker-contact-invitation')) issues.push('Missing contact invitation');
	const innerColDriftPx = desktop ? edgeDrift([edges(section), ...Object.values(columns)]) : null;
	if (innerColDriftPx > limit) issues.push('Result column drift: ' + innerColDriftPx);
	const stackGaps = [];
	for (const stack of [section, section.querySelector('[data-catalog-listing]')]) {
		const blocks = children(stack);
		for (let i = 1; i < blocks.length; i++) {
			const gap = rect(blocks[i]).top - rect(blocks[i - 1]).bottom;
			stackGaps.push(gap);
			if (gap < (desktop ? 40 : 32))
				issues.push('Stack gap before ' + (blocks[i].id || blocks[i].className) + ': ' + gap);
		}
	}
	const pillGaps = [];
	const groups =
		'.lk-hub-actions, .lk-hub-chips, .wb-scope, .wb-search-cluster, .sf-card-actions, .product-mobile-actions, .lk-series-model-chips, .linker-contact-invitation-actions, .wb-pages nav';
	for (const group of root.querySelectorAll(groups)) {
		const controls = [...group.querySelectorAll('a,button,span[aria-current="page"]')].filter(visible);
		for (let i = 0; i < controls.length; i++) {
			for (const peer of controls.slice(i + 1)) {
				const a = rect(controls[i]),
					b = rect(peer);
				if (Math.min(a.bottom, b.bottom) <= Math.max(a.top, b.top)) continue;
				const gap = Math.max(b.left - a.right, a.left - b.right);
				pillGaps.push(gap);
				if (gap < 6) issues.push('Control gap in ' + group.className + ': ' + gap);
			}
		}
	}
	for (const grid of root.querySelectorAll('.lk-guide-cards, .lk-archive-faq-list')) {
		const cards = children(grid).map(rect);
		const last = cards.at(-1);
		if (
			desktop &&
			last &&
			last.width < rect(grid).width - 1 &&
			cards.filter((card) => Math.abs(card.top - last.top) <= 1).length === 1
		) {
			issues.push('Single narrow final card: ' + grid.className);
		}
	}
	for (const button of root.querySelectorAll('.wb-search button, .wb-acts button, .product-mobile-actions button')) {
		if (!visible(button)) continue;
		const box = rect(button);
		const hit = document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2);
		if (hit?.closest('.linker-genie, .linker-genie-peek')) {
			issues.push('Floating Genie covers ' + button.textContent.trim());
		}
	}
	const actions = root.querySelectorAll('.sf-card-actions > *');
	for (const action of [...actions].filter(visible)) {
		if (rect(action).height !== 44)
			issues.push('Card action height: ' + rect(action).height + ' (' + action.className + ')');
	}
	const images = [...document.images].filter(visible);
	const brokenImages = images
		.filter((img) => !img.complete || img.naturalWidth === 0)
		.map((img) => img.currentSrc || img.src);
	if (brokenImages.length) issues.push('Broken images: ' + brokenImages.length);
	const cardLinks = [...root.querySelectorAll('#product-grid [data-card-title]')].filter(visible);
	const visiblePrices = [...root.querySelectorAll('#product-grid .sf-card-price-net')].filter(visible).length;
	const guestGates = [...root.querySelectorAll('#product-grid [data-card-gate]')].filter(visible).length;
	if (state === 'b2b' ? !visiblePrices || guestGates : !guestGates)
		issues.push('Catalogue pricing does not match ' + state);
	const graph = JSON.parse(document.querySelector('head #linker-schema-graph').textContent)['@graph'];
	const collection = graph.find((node) => node['@type'] === 'CollectionPage');
	const faq = graph.find((node) => node['@type'] === 'FAQPage');
	const questions = [...root.querySelectorAll('#archive-faq details')].map((item) => ({
		name: item.querySelector('.lk-faq-q').textContent,
		answer: item.querySelector('.lk-faq-answer p').textContent,
	}));
	const hub = !['/products/', '/de/produkte/'].includes(location.pathname);
	if (
		!cardLinks.length ||
		collection?.mainEntity?.numberOfItems !== cardLinks.length ||
		collection?.mainEntity?.itemListElement?.length !== cardLinks.length ||
		!cardLinks.every((el, i) => {
			const row = collection.mainEntity.itemListElement[i];
			return row.position === i + 1 && row.url === el.href && row.name === el.textContent.trim();
		})
	)
		issues.push('CollectionPage differs from visible catalogue');
	if (
		hub
			? !questions.length ||
				questions.length !== faq?.mainEntity?.length ||
				!questions.every(
					(q, i) => q.name === faq.mainEntity[i].name && q.answer === faq.mainEntity[i].acceptedAnswer.text,
				)
			: faq || questions.length
	)
		issues.push('FAQPage differs from archive questions');
	return {
		overflowPx,
		rails,
		shellDriftPx,
		columns,
		innerColDriftPx,
		stackGaps,
		minSiblingGapPx: pillGaps.length ? Math.min(...pillGaps) : null,
		brokenImages,
		visiblePrices,
		guestGates,
		cardCount: cardLinks.length,
		faqCount: questions.length,
		issues,
	};
}

const scope = live ? 'live' : 'local';
const screenshots = join(values.out, 'screenshots', scope);
mkdirSync(screenshots, { recursive: true });
const results = [];
async function check(browser, path, viewport, state) {
	const context = await browser.newContext({
		viewport,
		deviceScaleFactor: 1,
		reducedMotion: 'reduce',
		serviceWorkers: 'block',
		storageState: state === 'b2b' ? stateFile : undefined,
	});
	const result = { path, viewport, state, issues: [], consoleErrors: [], blocked: [], interceptedRum: 0, turnstileRequests: 0 };
	const audit = { raw: 0, firstParty: 0, unrecognized: 0, devToolsProbe: 0, emptyDataCsp: 0 };
	result.consoleAudit = audit;
	const url = new URL(path, base).href;
	const kind = hubRoutes.get(path);
	try {
		await context.route('**/*', (route) => {
			const request = route.request(),
				target = new URL(request.url());
			if (!live && kind === 'planner' && state === 'b2b' && target.origin === base.origin && request.method() === 'POST' && isLocalPlannerStartup(target.pathname)) return route.continue();
			if (
				isTransaction(kind) &&
				request.method() === 'POST' &&
				target.origin === turnstileOrigin &&
				target.pathname.startsWith('/cdn-cgi/challenge-platform/') &&
				request.frame().parentFrame() &&
				request.frame().url().startsWith(turnstileOrigin + '/')
			) {
				result.turnstileRequests++;
				return route.continue();
			}
			// The edge beacon normally posts visit timing. Keep the readback out of site analytics.
			if (request.method() === 'POST' && target.origin === 'https://cloudflareinsights.com' && target.pathname === '/cdn-cgi/rum') {
				result.interceptedRum++;
				return route.fulfill({ status: 204, headers: { 'Access-Control-Allow-Origin': base.origin } });
			}
			if (
				/(^|\.)linkedin\.com$/i.test(target.hostname) ||
				!['GET', 'HEAD'].includes(request.method()) ||
				['add-to-cart', 'remove_item', 'undo_item'].some((key) => target.searchParams.has(key)) ||
				(request.isNavigationRequest() && !request.frame().parentFrame() && target.href !== url)
			) {
				const path = target.origin === turnstileOrigin ? '/[Turnstile]' : target.pathname;
				result.blocked.push(request.method() + ' ' + target.origin + path);
				return route.abort('blockedbyclient');
			}
			return route.continue();
		});
		if (!live && !(kind && state === 'guest')) {
			await context.addCookies([
				{
					name: 'cookieyes-consent',
					value: 'consentid:e2e,consent:no,action:yes,necessary:yes,analytics:no,advertisement:no',
					url: base.origin,
				},
			]);
		}
		const page = await context.newPage();
		function recordError(type, source, message, line) {
			audit.raw++;
			const diagnostic = live && isTransaction(kind) && type === 'console'
				? turnstileDiagnostic(source, page.frames(), message)
				: null;
			if (diagnostic) {
				audit[diagnostic]++;
				return;
			}
			const origin = URL.parse(source)?.origin;
			if (origin === base.origin) audit.firstParty++;
			else audit.unrecognized++;
			// Source addresses and console arguments from the challenge may contain private identifiers.
			result.consoleErrors.push({ type, origin: origin ?? null, line });
		}
		page.on('console', (msg) => {
			if (msg.type() !== 'error') return;
			const location = msg.location();
			recordError('console', location.url, msg.text(), location.lineNumber + 1);
		});
		page.on('pageerror', (error) => {
			const stackFrame = /\n\s*at [^\n]*?(https?:\/\/[^\s)]+)/.exec(error.stack ?? '');
			recordError('pageerror', stackFrame?.[1] ?? '', '', null);
		});

		const response = await page.goto(url, { waitUntil: 'load', timeout: 90000 });
		result.status = response.status();
		if (result.status !== 200 || page.url() !== url)
			result.issues.push('Unexpected response: ' + result.status + ' ' + page.url());
		await page.evaluate(async () => {
			await document.fonts.ready;
			await new Promise((resolve) => requestAnimationFrame(() => requestAnimationFrame(resolve)));
		});
		await page.waitForFunction(
			() =>
				document.querySelector('#tv-header-v2')?.hasAttribute('data-tv-actions-compact') || innerWidth < 1280,
		);
		if (path !== '/') {
			if (kind === 'planner') {
				await page.locator('[data-linker-planner] .sc-tool-identity').waitFor({ state: 'visible', timeout: 90000 });
				if (state === 'b2b') {
					await page.locator('[data-linker-planner] .sc-direction-action button:enabled').first().waitFor({ state: 'visible', timeout: 90000 });
					if (await page.locator('[data-linker-planner] .sc-notice[data-error]:visible').count()) {
						result.issues.push('Signed-in planner displays an opening error');
					}
				}
			}
			await settle(page);
			if (kind && state === 'guest') await page.locator('.cky-consent-container').waitFor({state:'visible',timeout:10000});
			const filename = state + '-' + viewport.width + '-' + path.slice(1).replace(/\/$/, '').replace(/[^a-z0-9-]+/gi, '-') + '.png';
			await page.screenshot({
				path: join(screenshots, filename),
				fullPage: true,
				animations: 'disabled',
				timeout: 90000,
			});
			result.screenshot = 'screenshots/' + scope + '/' + filename;
			result.rhythm = await page.evaluate(measureVerticalRhythm);
			if (result.rhythm.orphans) result.issues.push('Orphan inquiry rows: ' + result.rhythm.orphans);
			for (const gap of result.rhythm.gaps) {
				if (gap.px < gap.minimum) result.issues.push(`${gap.from} → ${gap.to}: ${gap.px}px (requires ${gap.minimum}px)`);
			}
			const isProduct = productPaths.includes(path);
			result.geometry = await page.evaluate(kind ? measureHub : isProduct ? measureProduct : measureArchive, { live, state, kind });
			if (!kind) result.layoutIssues = (await page.evaluate(layoutProbe, { overlaySelectors: overlays })).issues;
			result.issues.push(...result.geometry.issues);
			if (result.layoutIssues?.length) result.issues.push('Layout issues: ' + result.layoutIssues.length);
			if (!live && kind) result.issues.push(...await verifyHubControls(page, kind));
			if (isProduct) result.issues.push(...await verifyTiers(page, { live, path }));
			if (isTransaction(kind)) {
				const robots = (await page.locator('meta[name=robots]').evaluateAll(nodes => nodes.map(el => el.content).join(' '))) + ' ' + (response.headers()['x-robots-tag'] ?? '');
				if (!robots.includes('noindex')) result.issues.push('Transaction page must be noindex');
			} else if ((live || isProduct || kind) && state === 'guest' && viewport.width === 1440) {
				const markdown = await context.request.get(url, {
					headers: { Accept: 'text/markdown' },
					maxRedirects: 0,
				});
				const body = await markdown.text();
				result.markdown = {
					status: markdown.status(),
					contentType: markdown.headers()['content-type'],
					heading: /^# (.+)$/m.exec(body)?.[1],
				};
				if (
					markdown.status() !== 200 ||
					!/^text\/markdown\b/.test(result.markdown.contentType) ||
					!result.markdown.heading ||
					(isProduct && !verifyProductMarkdown(body, result.geometry, url))
				)
					result.issues.push('Invalid Markdown representation');
			}
		}
		result.header = await page.evaluate(measureHeader, { state, live });
		result.issues.push(...result.header.issues);
		const names = (await context.cookies()).map((cookie) => cookie.name);
		result.wooSessionCookies = names.filter(name => /^(?:wp_woocommerce_session_|woocommerce_(?:items_in_cart|cart_hash)$)/.test(name));
		if (state === 'guest' && result.wooSessionCookies.length) result.issues.push('Unexpected guest Woo session');
		result.trackingCookies = names.filter((name) =>
			/^(_ga(?:_|$)|sbjs_|lk_ft$|lk_attr_consent$|_clck$|_clsk$|_fbp$)/.test(name),
		);
		if (state === 'guest' && result.trackingCookies.length)
			result.issues.push('Guest tracking cookies: ' + result.trackingCookies.join(', '));
		if (result.consoleErrors.length) result.issues.push('Console errors: ' + result.consoleErrors.length);
		if (result.blocked.length) result.issues.push('Read-only network violations: ' + result.blocked.length);
	} catch (error) {
		result.issues.push(error.message);
	} finally {
		await context.close();
	}
	console.log(scope, state, viewport.width, path, result.issues.length ? result.issues.join(' | ') : 'OK');
	return result;
}
// Software rasterization preserves the footer beyond Chromium’s 16,384px GPU tile.
const browser = await chromium.launch({ channel: 'chromium', args: ['--disable-gpu'] });
try {
	for (const state of states) {
		for (const viewport of viewports) {
			for (const path of viewport.width === 1440 ? ['/', ...routes] : routes) {
				results.push(await check(browser, path, viewport, state));
			}
		}
	}
} finally {
	await browser.close();
	writeFileSync(
		join(values.out, scope + (values.scope === 'all' ? '' : '-' + values.scope) + '-geometry.json'),
		JSON.stringify({ base: base.origin, results }, null, 2) + '\n',
	);
}
if (results.some((result) => result.issues.length)) process.exitCode = 1;
